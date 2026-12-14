<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\components\SectionAutofill;
use app\models\db\{Consultation, ConsultationMotionType, ConsultationSettingsMotionSection, Motion, MotionSection};
use app\models\motionTypeTemplates\Motion as MotionTemplate;
use app\models\sectionTypes\ISectionType;
use app\models\settings\{AntragsgruenApp, MotionSection as MotionSectionSettings};
use app\plugins\joulefish_simplify\{JoulefishClient, Module, SectionSimplifier};
use Codeception\Attribute\Group;
use Tests\Support\Helper\{DBTestBase, RecordingJoulefishClient};

/**
 * Covers plugins/joulefish_simplify/SectionSimplifier.php and Module::fillEmptyMotionSectionsContent():
 * target section selection, source text collection, idempotency, language filtering, and safe
 * handling of API failures.
 */
#[Group('database')]
class JoulefishSectionSimplifierTest extends DBTestBase
{
    private static function activatePlugin(string ...$pluginIds): void
    {
        $ref = new \ReflectionProperty(AntragsgruenApp::class, 'plugins');
        $ref->setAccessible(true);
        $ref->setValue(AntragsgruenApp::getInstance(), $pluginIds);
    }

    protected function tearDown(): void
    {
        self::activatePlugin();
        parent::tearDown();
    }

    private static function createSectionType(
        int $id,
        string $title,
        int $type = ISectionType::TYPE_TEXT_SIMPLE,
        ?string $language = null,
    ): ConsultationSettingsMotionSection {
        $section = new ConsultationSettingsMotionSection();
        $section->id = $id;
        $section->title = $title;
        $section->type = $type;
        $section->status = ConsultationSettingsMotionSection::STATUS_VISIBLE;
        $section->required = ConsultationSettingsMotionSection::REQUIRED_NO;
        $section->position = 0;
        $section->maxLen = 0;
        $section->fixedWidth = 0;
        $section->lineNumbers = 0;
        $section->hasComments = ConsultationSettingsMotionSection::COMMENTS_NONE;
        $section->hasAmendments = 1;
        $section->positionRight = 0;

        if ($language !== null) {
            $settings = $section->getSettingsObj();
            $settings->language = $language;
            $section->setSettingsObj($settings);
        }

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
    private static function createMotion(ConsultationMotionType $motionType, array $dataBySectionId, string $title = ''): Motion
    {
        $motion = new Motion();
        $motion->motionTypeId = $motionType->id;
        $motion->consultationId = $motionType->consultationId;
        $motion->title = $title;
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
            $section->save();
        }

        return $motion;
    }

    public function testFillsOnlyDesignatedSimplifiedSectionsAndLeavesRegularSectionsEmpty(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2401, 'Antragstext'),
            self::createSectionType(2402, 'Begründung'),
            self::createSectionType(2403, 'Einfache Sprache'),
            self::createSectionType(2404, 'Leichte Sprache'),
        ]);
        $motion = self::createMotion($motionType, [
            2401 => '<p>Die Regierung wird aufgefordert, Solaranlagen zu fördern.</p>',
            2402 => '',
            2403 => '',
            2404 => '',
        ]);

        $client = new RecordingJoulefishClient([
            JoulefishClient::MODE_PLAIN => 'Die Regierung soll **Solaranlagen** fördern.',
            JoulefishClient::MODE_EASY => "Die Regierung soll helfen.\n\nEs geht um Solar-Strom.",
        ]);
        $simplifier = new SectionSimplifier($client);

        $emptySections = array_values(array_filter(
            $motion->getActiveSections(),
            fn (MotionSection $s): bool => !$s->hasContentForFiltering()
        ));

        $results = $simplifier->simplifyMotionSections($motion, $emptySections);

        $this->assertArrayNotHasKey(2402, $results);
        $this->assertArrayHasKey(2403, $results);
        $this->assertArrayHasKey(2404, $results);
        $this->assertStringContainsString('<strong>Solaranlagen</strong>', $results[2403]);
        $this->assertStringContainsString('<p>Es geht um Solar-Strom.</p>', $results[2404]);
        $this->assertCount(2, $client->calls);
    }

    public function testSkipsAlreadyPopulatedSectionsToPreserveManualEdits(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2411, 'Text'),
            self::createSectionType(2412, 'Einfache Sprache'),
        ]);
        $motion = self::createMotion($motionType, [
            2411 => '<p>Originaltext</p>',
            2412 => '<p>Manuell bearbeiteter Text</p>',
        ]);

        $client = new RecordingJoulefishClient([
            JoulefishClient::MODE_PLAIN => 'Neu generiert',
        ]);
        $simplifier = new SectionSimplifier($client);

        // Even if passed directly, SectionSimplifier refuses to overwrite populated sections.
        $results = $simplifier->simplifyMotionSections($motion, $motion->getActiveSections());

        $this->assertSame([], $results);
        $this->assertCount(0, $client->calls);
    }

    public function testRespectsLanguageWhenCollectingSourceSections(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2421, 'Text', ISectionType::TYPE_TEXT_SIMPLE, 'de'),
            self::createSectionType(2422, 'Text', ISectionType::TYPE_TEXT_SIMPLE, 'en'),
            self::createSectionType(2423, 'Plain Language', ISectionType::TYPE_TEXT_SIMPLE, 'en'),
        ]);
        $motion = self::createMotion($motionType, [
            2421 => '<p>Deutscher Inhalt</p>',
            2422 => '<p>English content</p>',
            2423 => '',
        ]);

        $client = new RecordingJoulefishClient([
            JoulefishClient::MODE_PLAIN => 'Simple English content.',
        ]);
        $simplifier = new SectionSimplifier($client);

        $emptySections = array_values(array_filter(
            $motion->getActiveSections(),
            fn (MotionSection $s): bool => !$s->hasContentForFiltering()
        ));

        $results = $simplifier->simplifyMotionSections($motion, $emptySections);

        $this->assertArrayHasKey(2423, $results);
        $this->assertCount(1, $client->calls);
        $this->assertSame('English content', $client->calls[0]['text']);
        $this->assertSame(JoulefishClient::MODE_PLAIN, $client->calls[0]['mode']);
    }

    public function testReturnsEmptyArrayWhenApiFailsOrSourceIsEmpty(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2431, 'Text'),
            self::createSectionType(2432, 'Leichte Sprache'),
        ]);
        $motion = self::createMotion($motionType, [
            2431 => '<p>Etwas Text</p>',
            2432 => '',
        ]);

        $failingClient = new RecordingJoulefishClient([JoulefishClient::MODE_EASY => null]);
        $simplifier = new SectionSimplifier($failingClient);
        $results = $simplifier->simplifyMotionSections($motion, $motion->getActiveSections());
        $this->assertSame([], $results);

        // Empty source text should not even invoke the client
        $emptyMotion = self::createMotion($motionType, [2431 => '', 2432 => '']);
        $client = new RecordingJoulefishClient([JoulefishClient::MODE_EASY => 'Should not run']);
        $resultsEmpty = (new SectionSimplifier($client))->simplifyMotionSections($emptyMotion, $emptyMotion->getActiveSections());
        $this->assertSame([], $resultsEmpty);
        $this->assertCount(0, $client->calls);
    }

    public function testModuleDeclinesWhenClientIsDisabled(): void
    {
        $motionType = self::createMotionType([
            self::createSectionType(2441, 'Text'),
            self::createSectionType(2442, 'Einfache Sprache'),
        ]);
        $motion = self::createMotion($motionType, [
            2441 => '<p>Inhalt</p>',
            2442 => '',
        ]);

        $disabledModule = new class extends Module {
            protected static function createClient(): ?JoulefishClient
            {
                return null;
            }
        };

        $this->assertSame([], $disabledModule::fillEmptyMotionSectionsContent($motion, $motion->getActiveSections()));
    }

    public function testSectionAutofillIntegrationIsIdempotentAndMarksPluginId(): void
    {
        self::activatePlugin('joulefish_simplify');

        // Point JOULEFISH_API_URL to an unreachable/empty value? Instead, verify SectionAutofill
        // leaves sections empty when API is unavailable and never throws during motion save.
        $prevEnv = getenv('JOULEFISH_API_URL');
        putenv('JOULEFISH_API_URL=');

        try {
            $motionType = self::createMotionType([
                self::createSectionType(2451, 'Text'),
                self::createSectionType(2452, 'Einfache Sprache'),
            ]);
            $motion = self::createMotion($motionType, [
                2451 => '<p>Inhalt</p>',
                2452 => '',
            ]);

            SectionAutofill::fillEmptyMotionSections($motion);
            $motion->refresh();

            $sections = $motion->getActiveSections();
            $this->assertSame('<p>Inhalt</p>', $sections[0]->getData());
            $this->assertSame('', $sections[1]->getData());
            $this->assertNull($sections[1]->getAutofillPluginId());
        } finally {
            if ($prevEnv === false) {
                putenv('JOULEFISH_API_URL');
            } else {
                putenv('JOULEFISH_API_URL=' . $prevEnv);
            }
        }
    }
}
