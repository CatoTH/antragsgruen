<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\components\Tools;
use app\models\api\speech\{SpeechQueueSettings, SpeechQueueSettingsRequest};
use app\models\settings\SpeechQueue;
use Tests\Support\Helper\TestBase;

class SpeechQueueAlternationSettingsTest extends TestBase
{
    public function testExistingQueuesDefaultToCountBasedSuggestions(): void
    {
        $settings = new SpeechQueue('{"isOpen":true,"preferNonspeaker":true}');
        $this->assertFalse($settings->alternateSubqueues);

        $settings->alternateSubqueues = true;
        $reloaded = new SpeechQueue(json_encode($settings, JSON_THROW_ON_ERROR));
        $this->assertTrue($reloaded->alternateSubqueues);
        $this->assertTrue($reloaded->getAdminApiObject()['alternate_subqueues']);
    }

    public function testSettingIsExposedInTheApiSettings(): void
    {
        $settings = new SpeechQueue(null);
        $settings->alternateSubqueues = true;

        $json = Tools::getSerializer()->serialize(SpeechQueueSettings::fromSettings($settings), 'json');
        $this->assertTrue(json_decode($json, true, 512, JSON_THROW_ON_ERROR)['alternate_subqueues']);
    }

    /**
     * Clients that do not know the setting yet omit it - which must not reset it (see SpeechController).
     */
    public function testSettingsRequestWithoutTheFieldLeavesItUnset(): void
    {
        $body = '{"is_active":true,"is_open":true,"is_open_poo":false,"prefer_nonspeaker":false,"allow_custom_names":true,"show_names":true,"speaking_time":null}';
        /** @var SpeechQueueSettingsRequest $request */
        $request = Tools::getSerializer()->deserialize($body, SpeechQueueSettingsRequest::class, 'json');
        $this->assertNull($request->alternateSubqueues);

        $body = str_replace('"show_names":true', '"show_names":true,"alternate_subqueues":true', $body);
        /** @var SpeechQueueSettingsRequest $request */
        $request = Tools::getSerializer()->deserialize($body, SpeechQueueSettingsRequest::class, 'json');
        $this->assertTrue($request->alternateSubqueues);
    }
}
