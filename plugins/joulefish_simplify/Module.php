<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify;

use app\models\db\{Consultation, Motion, MotionSection};
use app\models\settings\Layout;
use app\plugins\ModuleBase;
use Yii;

class Module extends ModuleBase
{
    private const DEFAULT_API_URL = 'https://simplify-joulefish.fn.deploybase.eu';

    public function init(): void
    {
        parent::init();
    }

    /**
     * Populates designated empty simplified-language motion sections during SectionAutofill.
     *
     * @param MotionSection[] $sections
     * @return array<int, string>
     */
    public static function fillEmptyMotionSectionsContent(Motion $motion, array $sections): array
    {
        $client = static::createClient();
        if ($client === null) {
            return [];
        }

        return (new SectionSimplifier($client, static::getSectionTitleConfig()))
            ->simplifyMotionSections($motion, $sections);
    }

    public static function getForcedLayoutHooks(Layout $layoutSettings, ?Consultation $consultation): array
    {
        return [
            new LayoutHooks($layoutSettings, $consultation),
        ];
    }

    public static function getAllUrlRoutes(array $urls, string $dom, string $dommotion, string $dommotionOld, string $domamend, string $domamendOld): array
    {
        return array_merge(
            [
                $dom . 'joulefish_simplify/review/handle' => 'joulefish_simplify/review/handle',
            ],
            parent::getAllUrlRoutes($urls, $dom, $dommotion, $dommotionOld, $domamend, $domamendOld)
        );
    }

    /**
     * Get configured API endpoint URL.
     */
    public static function getApiUrl(): string
    {
        $env = getenv('JOULEFISH_API_URL') ?: ($_ENV['JOULEFISH_API_URL'] ?? null);
        if (is_string($env)) {
            $trimmed = trim($env);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        $config = self::loadConfig();
        if (isset($config['apiUrl']) && is_string($config['apiUrl'])) {
            return trim($config['apiUrl']);
        }

        return self::DEFAULT_API_URL;
    }

    /**
     * Get configured API Key.
     */
    public static function getApiKey(): string
    {
        $env = getenv('JOULEFISH_API_KEY') ?: ($_ENV['JOULEFISH_API_KEY'] ?? null);
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }

        $config = self::loadConfig();
        if (isset($config['apiKey']) && is_string($config['apiKey'])) {
            return trim($config['apiKey']);
        }

        return '';
    }

    /**
     * Optional custom section title mappings from config.json:
     * {"sectionTitles": {"plain": ["..."], "easy": ["..."]}}
     *
     * @return array{plain?: string[], easy?: string[]}|null
     */
    public static function getSectionTitleConfig(): ?array
    {
        $config = self::loadConfig();
        if (!isset($config['sectionTitles']) || !is_array($config['sectionTitles'])) {
            return null;
        }

        $result = [];
        foreach (['plain', 'easy'] as $mode) {
            if (isset($config['sectionTitles'][$mode]) && is_array($config['sectionTitles'][$mode])) {
                $result[$mode] = array_values(array_filter(
                    $config['sectionTitles'][$mode],
                    'is_string'
                ));
            }
        }

        return $result !== [] ? $result : null;
    }

    /**
     * Renders the submitter review panel on the motion confirmation (draft) screen when
     * designated simplified-language sections exist.
     */
    public static function renderReviewPanel(Motion $motion): string
    {
        $client = static::createClient() ?? new JoulefishClient('');
        $service = new SectionReviewService(new SectionSimplifier($client, static::getSectionTitleConfig()));
        $items = $service->getReviewableSections($motion);

        if (count($items) === 0) {
            return '';
        }

        return Yii::$app->view->render('@app/plugins/joulefish_simplify/views/review_panel', [
            'motion' => $motion,
            'items' => $items,
        ]);
    }

    /**
     * Indirection so tests can override this in a subclass to inject a test double or disable
     * autofill deterministically without touching local config.json or environment variables.
     */
    protected static function createClient(): ?JoulefishClient
    {
        $endpoint = static::getApiUrl();
        if ($endpoint === '') {
            return null;
        }

        return new JoulefishClient($endpoint, static::getApiKey());
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadConfig(): array
    {
        $configFile = __DIR__ . '/config.json';
        if (!is_file($configFile)) {
            return [];
        }

        $data = json_decode((string)file_get_contents($configFile), true);
        return is_array($data) ? $data : [];
    }
}
