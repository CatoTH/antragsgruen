<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\models\db\{Consultation, ConsultationMotionType, ConsultationSettingsMotionSection, Motion, MotionSection};
use app\models\motionTypeTemplates\Motion as MotionTemplate;
use app\models\sectionTypes\ISectionType;
use app\models\settings\MotionSection as MotionSectionSettings;
use app\plugins\joulefish_simplify\{JoulefishClient, SectionReviewService, SectionSimplifier};
use Codeception\Attribute\Group;
use Tests\Support\Helper\{DBTestBase, RecordingJoulefishClient};

/**
 * Covers plugins/joulefish_simplify/SectionReviewService.php: submitter inspection, accept,
 * edit/save, regenerate, discard, required/maxLen validation, and permission enforcement.
 */
#[Group('database')]
class JoulefishSectionReviewTest extends DBTestBase
{
    private static function createSectionType(
        int $id,
        string $title,
        int $required = ConsultationSettingsMotionSection::REQUIRED_NO,
        int $maxLen = 0,
    ): ConsultationSettingsMotionSection {
        $section = new ConsultationSettingsMotionSection();
        $section->id = $id;
        $section->title = $title;
        $section->type = ISectionType::TYPE_TEXT_SIMPLE;
        $section->status = ConsultationSettingsMotionSection::STATUS_VISIBLE;
        $section->required = $required;
        $section->position = 0;
        $section->maxLen = $maxLen;
        $section->fixedWidth = 0;
        $section->lineNumbers = 0;
        $section->hasComments = ConsultationSettingsMotionSection::COMMENTS_NONE;
        $section->hasAmendments = 1;
        $section->positionRight = 0;

        return $section;
    }

    /**
     * @param ConsultationSettingsMotionSection[] $sectionTypes
     */
    private static function createMotionType(array $sectionTypes): ConsultationMotionType
    {
        /** @var Consultation $consultation */
        $consultation = Consultation::findOne(1);
        $motionType = MotionTemplate::doCreateMotionType($consultation);
        foreach ($sectionTypes as $sectionType) {
            $motionType->link('motionSections', $sectionType);
        }

        return $motionType;
    }

    /**
     * @param array<int, string> $dataBySectionId
     */
    private static function createDraftMotion(ConsultationMotionType $motionType, array $dataBySectionId, bool $markTargetAutofilled = true): Motion
    {
        $motion = new Motion();
        $motion->motionTypeId = $motionType->id;
        $motion->consultationId = $motionType->consultationId;
        $motion->title = 'Test Motion';
        $motion->titlePrefix = '';
        $motion->version = Motion::VERSION_DEFAULT;
        $motion->status = Motion::STATUS_DRAFT;
        $motion->dateCreation = date('Y-m-d H:i:s');
        $motion->dateContentModification = date('Y-m-d H:i:s');
        $motion->cache = '';
        $motion->save();

        foreach ($dataBySectionId as $sectionId => $data) {
            $section = MotionSection::createEmpty($sectionId, MotionSectionSettings::PUBLIC_YES, $motion->id);
            $section->setData($data);
            if ($markTargetAutofilled && $sectionId === 2502 && $data !== '') {
                $section->markAsAutofilled('joulefish_simplify');
            }
            $section->save();
        }

        return $motion;
    }

    private static function makeEditableMotionMock(Motion $motion): Motion
    {
        return new class ($motion) extends Motion {
            public function __construct(private readonly Motion $inner)
            {
                parent::__construct();
                $this->setAttributes($inner->getAttributes(), false);
                $this->setIsNewRecord(false);
            }

            public function canEditText(): bool
            {
                return true;
            }
        };
    }

    public function testAcceptMarksAutofilledSectionAsReviewedWithoutChangingContent(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2501, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache'),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2501 => '<p>Langer Antragstext</p>',
            2502 => '<p>Kurzer Text</p>',
        ]);

        $service = new SectionReviewService(new SectionSimplifier(new RecordingJoulefishClient([])));
        $itemsBefore = $service->getReviewableSections($motion);

        $this->assertCount(1, $itemsBefore);
        $this->assertTrue($itemsBefore[0]['needsReview']);
        $this->assertFalse($itemsBefore[0]['isAccepted']);

        $editableMotion = self::makeEditableMotionMock($motion);
        $res = $service->acceptSection($editableMotion, 2502);
        $this->assertTrue($res['success']);
        $this->assertSame('accepted', $res['status']);

        $itemsAfter = $service->getReviewableSections($editableMotion);
        $this->assertFalse($itemsAfter[0]['needsReview']);
        $this->assertTrue($itemsAfter[0]['isAccepted']);
        $this->assertSame('<p>Kurzer Text</p>', $itemsAfter[0]['content']);
    }

    public function testUpdateSanitizesClearsAutofillMarkerAndMarksReviewed(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2511, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache'),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2511 => '<p>Original</p>',
            2502 => '<p>Automatisch erstellt</p>',
        ]);
        $editableMotion = self::makeEditableMotionMock($motion);

        $service = new SectionReviewService(new SectionSimplifier(new RecordingJoulefishClient([])));
        $res = $service->updateSection($editableMotion, 2502, '<p>Vom Menschen bearbeitet</p><script>alert(1)</script>');

        $this->assertTrue($res['success']);
        $this->assertSame('edited', $res['status']);
        $this->assertStringNotContainsString('<script>', (string)$res['content']);
        $this->assertStringContainsString('Vom Menschen bearbeitet', (string)$res['content']);

        $editableMotion->refresh();
        $items = $service->getReviewableSections($editableMotion);
        $this->assertFalse($items[0]['isAutofilled']);
        $this->assertTrue($items[0]['isAccepted']);
    }

    public function testDiscardRejectsRequiredSectionAndClearsOptionalSection(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2521, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache', ConsultationSettingsMotionSection::REQUIRED_YES),
            self::createSectionType(2523, 'Leichte Sprache', ConsultationSettingsMotionSection::REQUIRED_NO),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2521 => '<p>Original</p>',
            2502 => '<p>Pflichtfeld Inhalt</p>',
            2523 => '<p>Optionaler Inhalt</p>',
        ]);
        $editableMotion = self::makeEditableMotionMock($motion);

        $service = new SectionReviewService(new SectionSimplifier(new RecordingJoulefishClient([])));

        $failRes = $service->discardSection($editableMotion, 2502);
        $this->assertFalse($failRes['success']);
        $this->assertNotEmpty($failRes['error']);

        $okRes = $service->discardSection($editableMotion, 2523);
        $this->assertTrue($okRes['success']);
        $this->assertSame('discarded', $okRes['status']);
        $this->assertSame('', $okRes['content']);
    }

    public function testUpdateEnforcesMaxLengthValidation(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2531, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache', ConsultationSettingsMotionSection::REQUIRED_NO, 10),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2531 => '<p>Original</p>',
            2502 => '<p>Kurz</p>',
        ]);
        $editableMotion = self::makeEditableMotionMock($motion);

        $service = new SectionReviewService(new SectionSimplifier(new RecordingJoulefishClient([])));
        $res = $service->updateSection($editableMotion, 2502, '<p>Dieser Text ist deutlich länger als zehn Zeichen.</p>');

        $this->assertFalse($res['success']);
        $this->assertNotEmpty($res['error']);
    }

    public function testRegenerateReplacesContentAndMarksAsPendingReview(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2541, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache'),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2541 => '<p>Die Regierung soll Solaranlagen fördern.</p>',
            2502 => '<p>Alter Text</p>',
        ], false);
        $editableMotion = self::makeEditableMotionMock($motion);

        $client = new RecordingJoulefishClient([
            JoulefishClient::MODE_PLAIN => 'Neuer **vereinfachter** Text.',
        ]);
        $service = new SectionReviewService(new SectionSimplifier($client));

        $res = $service->regenerateSection($editableMotion, 2502);
        $this->assertTrue($res['success']);
        $this->assertSame('regenerated', $res['status']);
        $this->assertStringContainsString('<strong>vereinfachter</strong>', (string)$res['content']);

        $editableMotion->refresh();
        $items = $service->getReviewableSections($editableMotion);
        $this->assertTrue($items[0]['isAutofilled']);
        $this->assertTrue($items[0]['needsReview']);
    }

    public function testMutatingActionsFailWithoutEditPermission(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2551, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache'),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2551 => '<p>Original</p>',
            2502 => '<p>Inhalt</p>',
        ]);
        $readOnlyMotion = new class ($motion) extends Motion {
            public function __construct(private readonly Motion $inner)
            {
                parent::__construct();
                $this->setAttributes($inner->getAttributes(), false);
                $this->setIsNewRecord(false);
            }

            public function canEditText(): bool
            {
                return false;
            }
        };

        $service = new SectionReviewService(new SectionSimplifier(new RecordingJoulefishClient([])));
        $this->assertFalse($service->acceptSection($readOnlyMotion, 2502)['success']);
        $this->assertFalse($service->updateSection($readOnlyMotion, 2502, '<p>Neu</p>')['success']);
        $this->assertFalse($service->discardSection($readOnlyMotion, 2502)['success']);
        $this->assertFalse($service->regenerateSection($readOnlyMotion, 2502)['success']);
    }

    public function testReviewedExtraDataTracksHashAndInvalidatesOnRegenerateOrDiscard(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2561, 'Text'),
            self::createSectionType(2502, 'Einfache Sprache'),
        ]);
        $motion = self::createDraftMotion($motionType, [
            2561 => '<p>Langer Antragstext</p>',
            2502 => '<p>Erste Version</p>',
        ]);
        $editableMotion = self::makeEditableMotionMock($motion);

        $client = new RecordingJoulefishClient([
            JoulefishClient::MODE_PLAIN => 'Zweite Version.',
        ]);
        $service = new SectionReviewService(new SectionSimplifier($client));

        // 1. Accept stores the content hash in joulefish_reviewed
        $this->assertTrue($service->acceptSection($editableMotion, 2502)['success']);
        $reviewed = $editableMotion->getExtraDataKey('joulefish_reviewed');
        $this->assertIsArray($reviewed);
        $this->assertSame(sha1('<p>Erste Version</p>'), $reviewed[2502] ?? null);

        // 2. Regenerate clears the old reviewed hash and marks section as needing review
        $this->assertTrue($service->regenerateSection($editableMotion, 2502)['success']);
        $reviewedAfterRegen = $editableMotion->getExtraDataKey('joulefish_reviewed');
        $this->assertArrayNotHasKey(2502, is_array($reviewedAfterRegen) ? $reviewedAfterRegen : []);

        // 3. Discard also leaves no stale hash in joulefish_reviewed
        $this->assertTrue($service->discardSection($editableMotion, 2502)['success']);
        $reviewedAfterDiscard = $editableMotion->getExtraDataKey('joulefish_reviewed');
        $this->assertArrayNotHasKey(2502, is_array($reviewedAfterDiscard) ? $reviewedAfterDiscard : []);
    }
}
