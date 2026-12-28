<?php

namespace app\models\db;

use app\components\{EmailNotifications, RequestContext};
use app\models\api\imotion\SupportRequest;
use app\models\events\AmendmentSupporterEvent;
use app\models\exceptions\{Access, FormError};
use app\models\settings\AntragsgruenApp;
use yii\base\Event;
use yii\db\ActiveQuery;

/**
 * @property int|null $id
 * @property int $amendmentId
 * @property int $position
 * @property int|null $userId
 * @property string $role
 * @property string $comment
 * @property int $personType
 * @property string $name
 * @property string $organization
 * @property string $resolutionDate
 * @property string $contactName
 * @property string $contactEmail
 * @property string $contextPhone
 * @property string $dateCreation
 * @property string $extraData
 *
 * @property User|null $user
 * @property Amendment|null $amendment
 */
class AmendmentSupporter extends ISupporter
{
    public const EVENT_SUPPORTED = 'supported_official'; // Called if a new support (like, dislike, official) was created; no initiators
    private static bool $handlersAttached = false;

    public function init(): void
    {
        parent::init();

        $this->on(self::EVENT_AFTER_UPDATE, [$this, 'onSaved'], null, false);
        $this->on(self::EVENT_AFTER_INSERT, [$this, 'onSaved'], null, false);
        $this->on(self::EVENT_AFTER_DELETE, [$this, 'onSaved'], null, false);

        // This handler should be called at the end of the event chain
        if (!self::$handlersAttached) {
            self::$handlersAttached = true;
            Event::on(AmendmentSupporter::class, AmendmentSupporter::EVENT_SUPPORTED, [$this, 'checkOfficialSupportNumberReached'], null, true);
        }
    }

    public static function tableName(): string
    {
        return AntragsgruenApp::getInstance()->tablePrefix . 'amendmentSupporter';
    }

    /**
     * @return ActiveQuery<Amendment>
     */
    public function getAmendment(): ActiveQuery
    {
        return $this->hasOne(Amendment::class, ['id' => 'amendmentId']);
    }

    /**
     * @return int[]
     */
    public static function getMyLoginlessSupportIds(): array
    {
        return RequestContext::getSession()->get('loginless_amendment_supports', []);
    }

    public static function addLoginlessSupportedAmendment(AmendmentSupporter $support): void
    {
        $pre   = self::getMyLoginlessSupportIds();
        $pre[] = intval($support->id);
        RequestContext::getSession()->set('loginless_amendment_supports', $pre);
    }

    public static function getCurrUserSupportStatus(Amendment $amendment): string
    {
        if (User::getCurrentUser()) {
            foreach ($amendment->amendmentSupporters as $supp) {
                if ($supp->userId === User::getCurrentUser()->id) {
                    return $supp->role;
                }
            }
        } else {
            $supportedIds = self::getMyLoginlessSupportIds();
            foreach ($amendment->amendmentSupporters as $supp) {
                if (in_array($supp->id, $supportedIds)) {
                    return $supp->role;
                }
            }
        }
        return '';
    }

    public static function createSupport(Amendment $amendment, ?User $user, string $name, string $orga, string $role, string $gender = '', bool $nonPublic = false, int $personType = ISupporter::PERSON_NATURAL): void
    {
        $event = self::runWithLockedIMotion(
            $amendment,
            fn () => self::createSupportWithinLock($amendment, $user, $name, $orga, $role, $gender, nonPublic: $nonPublic, personType: $personType)
        );

        // Triggered after commit, as it may send e-mails
        $event->supporter->trigger(AmendmentSupporter::EVENT_SUPPORTED, $event);
    }

    /**
     * Must only be called within runWithLockedIMotion() for this amendment.
     * Returns the event that is to be triggered after the transaction has been committed.
     */
    private static function createSupportWithinLock(Amendment $amendment, ?User $user, string $name, string $orga, string $role, string $gender, bool $nonPublic, int $personType): AmendmentSupporterEvent
    {
        $hadEnoughSupportersBefore = $amendment->hasEnoughSupporters($amendment->getMyMotionType()->getAmendmentSupportTypeClass());

        $maxPos = 0;
        if ($user) {
            foreach ($amendment->amendmentSupporters as $supp) {
                if ($supp->userId === $user->id) {
                    $amendment->unlink('amendmentSupporters', $supp, true);
                } elseif ($supp->position > $maxPos) {
                    $maxPos = $supp->position;
                }
            }
        } else {
            $alreadySupported = self::getMyLoginlessSupportIds();
            foreach ($amendment->amendmentSupporters as $supp) {
                if (in_array($supp->id, $alreadySupported)) {
                    $amendment->unlink('amendmentSupporters', $supp, true);
                } elseif ($supp->position > $maxPos) {
                    $maxPos = $supp->position;
                }
            }
        }

        $support               = new AmendmentSupporter();
        $support->amendmentId  = $amendment->id;
        $support->userId       = ($user ? $user->id : null);
        $support->name         = $name;
        $support->organization = $orga;
        $support->position     = $maxPos + 1;
        $support->role         = $role;
        $support->personType   = $personType;
        $support->dateCreation = date('Y-m-d H:i:s');
        if ($personType === ISupporter::PERSON_ORGANIZATION) {
            // The organization is the supporter, the name refers to the person acting on its behalf
            $support->contactName = $name;
        }
        $support->setExtraDataEntry(self::EXTRA_DATA_FIELD_GENDER, ($gender !== '' ? $gender : null));
        $support->setExtraDataEntry(self::EXTRA_DATA_FIELD_NON_PUBLIC, $nonPublic);
        $support->save();

        if (!$user) {
            self::addLoginlessSupportedAmendment($support);
        }

        $amendment->refresh();
        $amendment->flushCacheWithChildren(null);

        return new AmendmentSupporterEvent($support, $amendment, $hadEnoughSupportersBefore);
    }

    /**
     * Shared by the regular web supporting flow and the REST API. Validates the request, checks the
     * amendment's status/policy and creates the support entry.
     * @return bool true if a new support entry was created, false if the user already supported this amendment (no-op)
     * @throws Access
     * @throws FormError
     */
    public static function createSupportFromRequest(Amendment $amendment, ?User $user, SupportRequest $request): bool
    {
        $event = self::runWithLockedIMotion($amendment, function () use ($amendment, $user, $request): ?AmendmentSupporterEvent {
            if (!$amendment->isSupportingPossibleAtThisStatus()) {
                throw new Access('Not possible given the current amendment status', 403);
            }
            if ($user) {
                foreach ($amendment->getInitiators() as $initiator) {
                    if ($initiator->userId === $user->id) {
                        throw new Access('Initiators cannot support their own amendment', 403);
                    }
                }
                foreach ($amendment->getSupporters(true) as $supporter) {
                    if ($supporter->userId === $user->id) {
                        return null;
                    }
                }
            }
            if (!$amendment->getMyMotion()->motionType->getAmendmentSupportPolicy()->checkCurrUser(allowAdmins: false)) {
                throw new Access('Supporting this amendment is not possible', 403);
            }

            $supportType = $amendment->getMyMotion()->motionType->getAmendmentSupportTypeClass();
            $request->validate($supportType);

            $event = self::createSupportWithinLock($amendment, $user, $request->name, $request->organization ?? '', self::ROLE_SUPPORTER, $request->gender ?? '', nonPublic: (bool)$request->nonPublic, personType: $request->getPersonTypeDb());

            ConsultationLog::logCurrUser($amendment->getMyConsultation(), ConsultationLog::AMENDMENT_SUPPORT, $amendment->id);

            return $event;
        });

        if (!$event) {
            return false;
        }

        // Triggered after commit, as it may send e-mails
        $event->supporter->trigger(AmendmentSupporter::EVENT_SUPPORTED, $event);

        return true;
    }

    /**
     * Shared by the regular web supporting flow and the REST API. Revokes all supports/likes/dislikes
     * of the given (logged-in or loginless) user on this amendment.
     * @param int[] $loginlessSupportedIds ids of supports tracked in the session for the current loginless user (web only)
     * @throws Access
     */
    public static function revokeSupportFromRequest(Amendment $amendment, ?User $user, array $loginlessSupportedIds = []): void
    {
        self::runWithLockedIMotion($amendment, function () use ($amendment, $user, $loginlessSupportedIds): void {
            foreach ($amendment->amendmentSupporters as $supp) {
                if (($user && $supp->userId === $user->id) || in_array($supp->id, $loginlessSupportedIds)) {
                    if ($supp->role === self::ROLE_SUPPORTER && !$amendment->isSupportingPossibleAtThisStatus()) {
                        throw new Access('Not possible given the current amendment status', 403);
                    }
                    $amendment->unlink('amendmentSupporters', $supp, true);
                }
            }
            $amendment->flushCacheWithChildren(null);

            ConsultationLog::logCurrUser($amendment->getMyConsultation(), ConsultationLog::AMENDMENT_UNLIKE, $amendment->id);
        });
    }

    public static function checkOfficialSupportNumberReached(AmendmentSupporterEvent $event): void
    {
        $support = $event->supporter;
        if ($support->role !== self::ROLE_SUPPORTER) {
            return;
        }
        $amendment = $event->amendment;
        $supportType = $amendment->getMyMotionType()->getAmendmentSupportTypeClass();

        if (!$event->hadEnoughSupportersBefore && $amendment->hasEnoughSupporters($supportType)) {
            if ($amendment->shouldAutoSubmitAfterSupportCollection()) {
                $amendment->finishSupportCollection(null);
                EmailNotifications::sendAmendmentSupporterMinimumReached($amendment, autoSubmitted: true);
            } else {
                EmailNotifications::sendAmendmentSupporterMinimumReached($amendment, autoSubmitted: false);
            }
        }
    }

    public function rules(): array
    {
        return [
            [['amendmentId', 'position', 'role'], 'required'],
            [['id', 'amendmentId', 'position', 'userId', 'personType'], 'number'],
            [['resolutionDate', 'contactName', 'contactEmail', 'contactPhone'], 'safe'],
            [['position', 'comment', 'personType', 'name', 'organization'], 'safe'],
        ];
    }

    public function getIMotion(): IMotion
    {
        $amendment = Consultation::getCurrent()->getAmendment($this->amendmentId);
        if ($amendment) {
            return $amendment;
        } else {
            return $this->amendment;
        }
    }

    public function onSaved(): void
    {
        $this->getIMotion()->onSupportersChanged();
    }
}
