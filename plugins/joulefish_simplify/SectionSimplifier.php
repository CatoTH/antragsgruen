<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify;

use app\components\HTMLTools;
use app\models\db\{ConsultationSettingsMotionSection, Motion, MotionSection};
use app\models\sectionTypes\ISectionType;

/**
 * Generates simplified-language content for designated empty motion sections during
 * SectionAutofill. Split out from Module's static hooks so it can be unit-tested with an injected
 * JoulefishClient test double without making real API calls.
 */
class SectionSimplifier
{
    private const DEFAULT_PLAIN_TITLES = [
        'einfache sprache',
        'vereinfachte sprache',
        'plain language',
        'simplified language',
        'eenvoudige taal',
        'vereenvoudigde taal',
        'langage clair',
        'langage simplifié',
        'lenguaje claro',
        'lenguaje simplificado',
        'llenguatge planer',
        'llenguatge simplificat',
        'lättläst språk',
        'förenklat språk',
    ];

    private const DEFAULT_EASY_TITLES = [
        'leichte sprache',
        'easy read',
        'easy-to-read',
        'easy to read',
        'makkelijk lezen',
        'facile à lire',
        'lectura fácil',
        'lectura fàcil',
        'mycket lättläst',
    ];

    private const TEXT_SECTION_TYPES = [
        ISectionType::TYPE_TEXT_SIMPLE,
        ISectionType::TYPE_TEXT_HTML,
        ISectionType::TYPE_TEXT_EDITORIAL,
    ];

    private const SOURCE_SECTION_TYPES = [
        ISectionType::TYPE_TITLE,
        ISectionType::TYPE_TEXT_SIMPLE,
        ISectionType::TYPE_TEXT_HTML,
        ISectionType::TYPE_TEXT_EDITORIAL,
    ];

    /** @var string[] */
    private readonly array $plainTitles;
    /** @var string[] */
    private readonly array $easyTitles;

    /**
     * @param array{plain?: string[], easy?: string[]}|null $customSectionTitles
     */
    public function __construct(
        private readonly JoulefishClient $client,
        ?array $customSectionTitles = null,
    ) {
        $this->plainTitles = self::normalizeTitleList($customSectionTitles['plain'] ?? self::DEFAULT_PLAIN_TITLES);
        $this->easyTitles = self::normalizeTitleList($customSectionTitles['easy'] ?? self::DEFAULT_EASY_TITLES);
    }

    /**
     * Populates designated simplified-language motion sections that are currently empty.
     *
     * @param MotionSection[] $sections empty sections offered by SectionAutofill
     * @return array<int, string> sectionId => sanitized HTML content; sections that are not
     *         simplified-language targets, already have content, have no source text, or fail API
     *         generation are omitted so SectionAutofill leaves them untouched.
     */
    public function simplifyMotionSections(Motion $motion, array $sections): array
    {
        if (count($sections) === 0) {
            return [];
        }

        $results = [];
        /** @var array<string, string|null> $cacheBySourceAndMode */
        $cacheBySourceAndMode = [];

        foreach ($sections as $section) {
            // Defensive guard: never overwrite a section that already has content.
            if ($section->hasContentForFiltering()) {
                continue;
            }

            $html = $this->generateSectionContent($motion, $section, $cacheBySourceAndMode);
            if ($html !== null && trim($html) !== '') {
                $results[$section->sectionId] = $html;
            }
        }

        return $results;
    }

    /**
     * Generates sanitized HTML for a single designated simplified-language section of $motion.
     * Shared by both SectionAutofill (fillEmptyMotionSectionsContent) and submitter regeneration.
     *
     * @param array<string, string|null> $memoCache optional per-call memoization map
     */
    public function generateSectionContent(Motion $motion, MotionSection $section, array &$memoCache = []): ?string
    {
        $settings = $section->getSettings();
        if ($settings === null || !in_array($settings->type, self::TEXT_SECTION_TYPES, true)) {
            return null;
        }

        $mode = $this->resolveTargetMode($settings);
        if ($mode === null) {
            return null;
        }

        $sourceText = $this->collectSourceText($motion, $settings->getLanguage());
        if ($sourceText === '') {
            return null;
        }

        $memoKey = sha1($sourceText) . ':' . $mode;
        if (!array_key_exists($memoKey, $memoCache)) {
            $response = $this->client->simplify($sourceText, $mode);
            $memoCache[$memoKey] = $response !== null
                ? JoulefishClient::renderMarkdownToHtml($response['simplifiedText'])
                : null;
        }

        $html = $memoCache[$memoKey];
        return ($html !== null && trim($html) !== '') ? $html : null;
    }

    /**
     * Determines whether a section is a target for Plain Language or Easy-to-Read simplification
     * based on its configured title. Returns null for regular motion sections.
     */
    public function resolveTargetMode(ConsultationSettingsMotionSection $settings): ?string
    {
        $title = mb_strtolower(trim($settings->title), 'UTF-8');
        if ($title === '') {
            return null;
        }

        foreach ($this->easyTitles as $pattern) {
            if ($title === $pattern || str_contains($title, $pattern)) {
                return JoulefishClient::MODE_EASY;
            }
        }

        foreach ($this->plainTitles as $pattern) {
            if ($title === $pattern || str_contains($title, $pattern)) {
                return JoulefishClient::MODE_PLAIN;
            }
        }

        return null;
    }

    /**
     * Collects plain text from populated non-target sections of $motion.
     *
     * When $targetLanguage is set, sections explicitly bound to a different language are excluded so
     * multi-language motions simplify from the matching language (plus language-neutral sections).
     */
    public function collectSourceText(Motion $motion, ?string $targetLanguage = null): string
    {
        $chunks = [];
        foreach ($motion->getActiveSections() as $section) {
            if (!$section->hasContentForFiltering()) {
                continue;
            }

            $settings = $section->getSettings();
            if ($settings === null || !in_array($settings->type, self::SOURCE_SECTION_TYPES, true)) {
                continue;
            }

            // Do not feed a simplified-language section back into another simplification pass.
            if ($this->resolveTargetMode($settings) !== null) {
                continue;
            }

            $sectionLang = $settings->getLanguage();
            if ($targetLanguage !== null && $sectionLang !== null && $sectionLang !== $targetLanguage) {
                continue;
            }

            $plain = trim(HTMLTools::toPlainText($section->getData()));
            if ($plain !== '') {
                $chunks[] = $plain;
            }
        }

        if (count($chunks) > 0) {
            return implode("\n\n", $chunks);
        }

        return trim((string)$motion->title);
    }

    /**
     * @param string[] $titles
     * @return string[]
     */
    private static function normalizeTitleList(array $titles): array
    {
        $normalized = [];
        foreach ($titles as $title) {
            $trimmed = mb_strtolower(trim($title), 'UTF-8');
            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return array_values(array_unique($normalized));
    }
}
