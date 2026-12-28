<?php

namespace app\models\db;

use app\components\EmailNotifications;
use app\components\RequestContext;
use app\models\api\imotion\SupportRequest;
use app\models\events\MotionSupporterEvent;
use app\models\exceptions\{Access, FormError};
use app\models\settings\AntragsgruenApp;
use yii\base\Event;
use yii\db\ActiveQuery;

/**
 * @property int|null $id
 * @property int $motionId
 * @property int $position
 * @property int|null $userId
 * @property string $role
 * @property string|null $comment
 * @property int $personType
 * @property string $name
 * @property string $organization
 * @property string $resolutionDate
 * @property string $contactName
 * @property string $contactEmail
 * @property string $contactPhone
 * @property string $dateCreation
 * @property string $extraData
 *
 * @property User|null $user
 * @property Motion|null $motion
 */
class MotionSupporter extends ISupporter
{
    public const EVENT_SUPPORTED = 'supported_official'; // Called if a new support (like, dislike, official) was created; no initiators
    private static bool $handlersAttached = false;

    public function init(): void
    {
        parent::init();

        $this->on(static::EVENT_AFTER_UPDATE, [$this, 'onSaved'], null, false);
        $this->on(static::EVENT_AFTER_INSERT, [$this, 'onSaved'], null, false);
        $this->on(static::EVENT_AFTER_DELETE, [$this, 'onSaved'], null, false);

        if (!self::$handlersAttached) {
            self::$handlersAttached = true;
            // This handler should be called at the end of the event chain
            Event::on(MotionSupporter::class, MotionSupporter::EVENT_SUPPORTED, [$this, 'checkOfficialSupportNumberReached'], null, true);
        }
    }

    public static function tableName(): string
    {
        return AntragsgruenApp::getInstance()->tablePrefix . 'motionSupporter';
    }

    /**
     * @return ActiveQuery<Motion>
     */
    public function getMotion(): ActiveQuery
    {
        return $this->hasOne(Motion::class, ['id' => 'motionId']);
    }

    /**
     * @return int[]
     */
    public static function getMyLoginlessSupportIds(): array
    {
        return RequestContext::getSession()->get('loginless_motion_supports', []);
    }

    public static function addLoginlessSupportedMotion(MotionSupporter $support): void
    {
        $pre   = static::getMyLoginlessSupportIds();
        $pre[] = intval($support->id);
        RequestContext::getSession()->set('loginless_motion_supports', $pre);
    }

    public static function getCurrUserSupportStatus(Motion $motion): string
    {
        if (User::getCurrentUser()) {
            foreach ($motion->motionSupporters as $supp) {
                if ($supp->userId === User::getCurrentUser()->id) {
                    return $supp->role;
                }
            }
        } else {
            $supportedIds = self::getMyLoginlessSupportIds();
            foreach ($motion->motionSupporters as $supp) {
                if (in_array($supp->id, $supportedIds)) {
                    return $supp->role;
                }
            }
        }
        return '';
    }

    public static function createSupport(Motion $motion, ?User $user, string $name, string $orga, string $role, string $gender = '', bool $nonPublic = false, int $personType = ISupporter::PERSON_NATURAL): void
    {
        $event = static::runWithLockedIMotion(
            $motion,
            fn () => self::createSupportWithinLock($motion, $user, $name, $orga, $role, $gender, nonPublic: $nonPublic, personType: $personType)
        );

        // Triggered after commit, as it may send e-mails
        $event->supporter->trigger(MotionSupporter::EVENT_SUPPORTED, $event);
    }

    /**
     * Must only be called within runWithLockedIMotion() for this motion.
     * Returns the event that is to be triggered after the transaction has been committed.
     */
    private static function createSupportWithinLock(Motion $motion, ?User $user, string $name, string $orga, string $role, string $gender, bool $nonPublic, int $personType): MotionSupporterEvent
    {
        $hadEnoughSupportersBefore = $motion->hasEnoughSupporters($motion->getMyMotionType()->getMotionSupportTypeClass());

        $maxPos = 0;
        if ($user) {
            foreach ($motion->motionSupporters as $supp) {
                if ($supp->userId === $user->id) {
                    $motion->unlink('motionSupporters', $supp, true);
                } elseif ($supp->position > $maxPos) {
                    $maxPos = $supp->position;
                }
            }
        } else {
            $alreadySupported = static::getMyLoginlessSupportIds();
            foreach ($motion->motionSupporters as $supp) {
                if (in_array($supp->id, $alreadySupported)) {
                    $motion->unlink('motionSupporters', $supp, true);
                } elseif ($supp->position > $maxPos) {
                    $maxPos = $supp->position;
                }
            }
        }

        $support               = new MotionSupporter();
        $support->motionId     = intval($motion->id);
        $support->userId       = ($user ? intval($user->id) : null);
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
        $support->setExtraDataEntry(static::EXTRA_DATA_FIELD_GENDER, ($gender !== '' ? $gender : null));
        $support->setExtraDataEntry(static::EXTRA_DATA_FIELD_NON_PUBLIC, $nonPublic);
        $support->save();

        if (!$user) {
            static::addLoginlessSupportedMotion($support);
        }

        $motion->refresh();

        return new MotionSupporterEvent($support, $motion, $hadEnoughSupportersBefore);
    }

    /**
     * Shared by the regular web supporting flow and the REST API. Validates the request, checks the
     * motion's status/policy and creates the support entry.
     * @return bool true if a new support entry was created, false if the user already supported this motion (no-op)
     * @throws Access
     * @throws FormError
     */
    public static function createSupportFromRequest(Motion $motion, ?User $user, SupportRequest $request): bool
    {
        $event = static::runWithLockedIMotion($motion, function () use ($motion, $user, $request): ?MotionSupporterEvent {
            if (!$motion->isSupportingPossibleAtThisStatus()) {
                throw new Access('Not possible given the current motion status', 403);
            }
            if ($user) {
                foreach ($motion->getInitiators() as $initiator) {
                    if ($initiator->userId === $user->id) {
                        throw new Access('Initiators cannot support their own motion', 403);
                    }
                }
                foreach ($motion->getSupporters(true) as $supporter) {
                    if ($supporter->userId === $user->id) {
                        return null;
                    }
                }
            }
            if (!$motion->getMyMotionType()->getMotionSupportPolicy()->checkCurrUser(allowAdmins: false)) {
                throw new Access('Supporting this motion is not possible', 403);
            }

            $supportType = $motion->getMyMotionType()->getMotionSupportTypeClass();
            $request->validate($supportType);

            $event = self::createSupportWithinLock($motion, $user, $request->name, $request->organization ?? '', static::ROLE_SUPPORTER, $request->gender ?? '', nonPublic: (bool)$request->nonPublic, personType: $request->getPersonTypeDb());

            ConsultationLog::logCurrUser($motion->getMyConsultation(), ConsultationLog::MOTION_SUPPORT, $motion->id);

            return $event;
        });

        if (!$event) {
            return false;
        }

        // Triggered after commit, as it may send e-mails
        $event->supporter->trigger(MotionSupporter::EVENT_SUPPORTED, $event);

        return true;
    }

    /**
     * Shared by the regular web supporting flow and the REST API. Revokes all supports/likes/dislikes
     * of the given (logged-in or loginless) user on this motion.
     * @param int[] $loginlessSupportedIds ids of supports tracked in the session for the current loginless user (web only)
     * @throws Access
     */
    public static function revokeSupportFromRequest(Motion $motion, ?User $user, array $loginlessSupportedIds = []): void
    {
        static::runWithLockedIMotion($motion, function () use ($motion, $user, $loginlessSupportedIds): void {
            foreach ($motion->motionSupporters as $supp) {
                if (($user && $supp->userId === $user->id) || in_array($supp->id, $loginlessSupportedIds)) {
                    if ($supp->role === static::ROLE_SUPPORTER && !$motion->isSupportingPossibleAtThisStatus()) {
                        throw new Access('Not possible given the current motion status', 403);
                    }
                    $motion->unlink('motionSupporters', $supp, true);
                }
            }

            ConsultationLog::logCurrUser($motion->getMyConsultation(), ConsultationLog::MOTION_UNLIKE, $motion->id);
        });
    }

    public static function checkOfficialSupportNumberReached(MotionSupporterEvent $event): void
    {
        $support = $event->supporter;
        if ($support->role !== static::ROLE_SUPPORTER) {
            return;
        }
        $motion = $event->motion;
        $supportType = $motion->getMyMotionType()->getMotionSupportTypeClass();

        if (!$event->hadEnoughSupportersBefore && $motion->hasEnoughSupporters($supportType)) {
            if ($motion->shouldAutoSubmitAfterSupportCollection()) {
                $motion->finishSupportCollection(null);
                EmailNotifications::sendMotionSupporterMinimumReached($motion, autoSubmitted: true);
            } else {
                EmailNotifications::sendMotionSupporterMinimumReached($motion, autoSubmitted: false);
            }
        }
    }

    public function rules(): array
    {
        return [
            [['motionId', 'position', 'role'], 'required'],
            [['id', 'motionId', 'position', 'userId', 'personType'], 'number'],
            [['resolutionDate', 'contactName', 'contactEmail', 'contactPhone'], 'safe'],
            [['position', 'comment', 'personType', 'name', 'organization'], 'safe'],
        ];
    }

    public function getIMotion(): IMotion
    {
        if (Consultation::getCurrent()) {
            $motion = Consultation::getCurrent()->getMotion($this->motionId);
        } else {
            $motion = null;
        }
        if ($motion) {
            return $motion;
        } else {
            return $this->motion;
        }
    }

    public function onSaved(): void
    {
        $this->getIMotion()->onSupportersChanged();
    }
}
