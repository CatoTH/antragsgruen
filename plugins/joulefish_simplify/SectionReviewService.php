<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify;

use app\components\HTMLTools;
use app\models\db\{ConsultationSettingsMotionSection, Motion, MotionSection};
use Yii;

/**
 * Handles submitter review actions (inspect, edit, accept, regenerate, discard) for
 * plugin-generated/designated simplified-language sections on editable motions (especially drafts
 * on the createconfirm screen before final submission).
 */
class SectionReviewService
{
    private const EXTRA_DATA_REVIEWED_KEY = 'joulefish_reviewed';
    private const PLUGIN_ID = 'joulefish_simplify';

    public function __construct(
        private readonly SectionSimplifier $simplifier,
    ) {
    }

    /**
     * Returns review descriptors for all designated simplified-language sections on $motion.
     *
     * @return array<int, array{
     *     section: MotionSection,
     *     sectionId: int,
     *     title: string,
     *     mode: string,
     *     required: bool,
     *     maxLen: int,
     *     content: string,
     *     isEmpty: bool,
     *     isAutofilled: bool,
     *     isAccepted: bool,
     *     needsReview: bool,
     * }>
     */
    public function getReviewableSections(Motion $motion): array
    {
        $reviewed = $this->getReviewedHashes($motion);
        $items = [];

        foreach ($motion->getActiveSections() as $section) {
            $settings = $section->getSettings();
            if ($settings === null) {
                continue;
            }

            $mode = $this->simplifier->resolveTargetMode($settings);
            if ($mode === null) {
                continue;
            }

            $content = $section->getData();
            $isEmpty = !$section->hasContentForFiltering();
            $isAutofilled = ($section->getAutofillPluginId() === self::PLUGIN_ID);
            $isAccepted = !$isEmpty && (!$isAutofilled || (($reviewed[$section->sectionId] ?? null) === sha1($content)));

            $items[] = [
                'section' => $section,
                'sectionId' => (int)$section->sectionId,
                'title' => (string)$settings->title,
                'mode' => $mode,
                'required' => ($settings->required === ConsultationSettingsMotionSection::REQUIRED_YES),
                'maxLen' => (int)$settings->maxLen,
                'content' => $content,
                'isEmpty' => $isEmpty,
                'isAutofilled' => $isAutofilled,
                'isAccepted' => $isAccepted,
                'needsReview' => ($isAutofilled && !$isAccepted),
            ];
        }

        return $items;
    }

    /**
     * Accepts the current generated content of $sectionId without modifying it.
     *
     * @return array{success: bool, status?: string, content?: string, error?: string}
     */
    public function acceptSection(Motion $motion, int $sectionId): array
    {
        $resolved = $this->resolveEditableTargetSection($motion, $sectionId);
        if (isset($resolved['error'])) {
            return ['success' => false, 'error' => $resolved['error']];
        }
        $section = $resolved['section'];

        if (!$section->hasContentForFiltering()) {
            return ['success' => false, 'error' => Yii::t('joulefish_simplify', 'review_err_empty_accept')];
        }

        $this->setReviewedHash($motion, $sectionId, sha1($section->getData()));
        $motion->save(false, ['extraData']);

        return [
            'success' => true,
            'status' => 'accepted',
            'content' => $section->getData(),
        ];
    }

    /**
     * Updates (or discards when $content is empty) a simplified-language section after sanitizing
     * and validating against Antragsgrün's required/maxLen rules.
     *
     * @return array{success: bool, status?: string, content?: string, error?: string}
     */
    public function updateSection(Motion $motion, int $sectionId, string $content): array
    {
        $resolved = $this->resolveEditableTargetSection($motion, $sectionId);
        if (isset($resolved['error'])) {
            return ['success' => false, 'error' => $resolved['error']];
        }
        $section = $resolved['section'];
        $settings = $resolved['settings'];

        $cleanContent = HTMLTools::cleanSimpleHtml($content, []);
        if (trim(HTMLTools::toPlainText($cleanContent)) === '') {
            $cleanContent = '';
        }

        if ($cleanContent === '' && $settings->required === ConsultationSettingsMotionSection::REQUIRED_YES) {
            return [
                'success' => false,
                'error' => str_replace('%FIELD%', $settings->title, Yii::t('base', 'err_no_data_given')),
            ];
        }

        $previousData = $section->getData();
        $section->setData($cleanContent);

        if (!$section->checkLength()) {
            // Restore previous in-memory data so the model isn't left in an invalid state.
            $section->setData($previousData);
            return [
                'success' => false,
                'error' => str_replace('%MAX%', (string)$settings->maxLen, Yii::t('base', 'err_max_len_exceed')),
            ];
        }

        if (!$section->save()) {
            return ['success' => false, 'error' => Yii::t('motion', 'err_create')];
        }

        if ($cleanContent === '') {
            $this->clearReviewedHash($motion, $sectionId);
        } else {
            $this->setReviewedHash($motion, $sectionId, sha1($cleanContent));
        }

        $motion->dateContentModification = date('Y-m-d H:i:s');
        $motion->save(false, ['extraData', 'dateContentModification']);
        $motion->flushCache(true);

        return [
            'success' => true,
            'status' => $cleanContent === '' ? 'discarded' : 'edited',
            'content' => $cleanContent,
        ];
    }

    /**
     * Discards (clears) a simplified-language section, subject to REQUIRED_YES validation.
     *
     * @return array{success: bool, status?: string, content?: string, error?: string}
     */
    public function discardSection(Motion $motion, int $sectionId): array
    {
        return $this->updateSection($motion, $sectionId, '');
    }

    /**
     * Regenerates a designated simplified-language section via SectionSimplifier::generateSectionContent()
     * and marks it as autofilled so the submitter can inspect/accept the new output.
     *
     * @return array{success: bool, status?: string, content?: string, error?: string}
     */
    public function regenerateSection(Motion $motion, int $sectionId): array
    {
        $resolved = $this->resolveEditableTargetSection($motion, $sectionId);
        if (isset($resolved['error'])) {
            return ['success' => false, 'error' => $resolved['error']];
        }
        $section = $resolved['section'];
        $settings = $resolved['settings'];

        $generated = $this->simplifier->generateSectionContent($motion, $section);
        if ($generated === null) {
            return ['success' => false, 'error' => Yii::t('joulefish_simplify', 'review_err_regenerate_failed')];
        }

        $cleanContent = HTMLTools::cleanSimpleHtml($generated, []);
        if (trim(HTMLTools::toPlainText($cleanContent)) === '') {
            return ['success' => false, 'error' => Yii::t('joulefish_simplify', 'review_err_regenerate_failed')];
        }

        $previousData = $section->getData();
        $section->setData($cleanContent);
        if (!$section->checkLength()) {
            $section->setData($previousData);
            return [
                'success' => false,
                'error' => str_replace('%MAX%', (string)$settings->maxLen, Yii::t('base', 'err_max_len_exceed')),
            ];
        }

        $section->markAsAutofilled(self::PLUGIN_ID);
        if (!$section->save()) {
            return ['success' => false, 'error' => Yii::t('motion', 'err_create')];
        }

        $this->clearReviewedHash($motion, $sectionId);
        $motion->dateContentModification = date('Y-m-d H:i:s');
        $motion->save(false, ['extraData', 'dateContentModification']);
        $motion->flushCache(true);

        return [
            'success' => true,
            'status' => 'regenerated',
            'content' => $cleanContent,
        ];
    }

    /**
     * @return array{section: MotionSection, settings: ConsultationSettingsMotionSection}|array{error: string}
     */
    private function resolveEditableTargetSection(Motion $motion, int $sectionId): array
    {
        if (!$motion->canEditText()) {
            return ['error' => Yii::t('motion', 'err_edit_permission')];
        }

        $targetSection = null;
        foreach ($motion->getActiveSections() as $section) {
            if ((int)$section->sectionId === $sectionId) {
                $targetSection = $section;
                break;
            }
        }

        if ($targetSection === null) {
            return ['error' => Yii::t('joulefish_simplify', 'review_err_section_not_found')];
        }

        $settings = $targetSection->getSettings();
        if ($settings === null || $this->simplifier->resolveTargetMode($settings) === null) {
            return ['error' => Yii::t('joulefish_simplify', 'review_err_not_target_section')];
        }

        return ['section' => $targetSection, 'settings' => $settings];
    }

    /**
     * @return array<int, string>
     */
    private function getReviewedHashes(Motion $motion): array
    {
        $raw = $motion->getExtraDataKey(self::EXTRA_DATA_REVIEWED_KEY);
        if (!is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $id => $hash) {
            if (is_string($hash)) {
                $result[(int)$id] = $hash;
            }
        }
        return $result;
    }

    private function setReviewedHash(Motion $motion, int $sectionId, string $hash): void
    {
        $reviewed = $this->getReviewedHashes($motion);
        $reviewed[$sectionId] = $hash;
        $motion->setExtraDataKey(self::EXTRA_DATA_REVIEWED_KEY, $reviewed);
    }

    private function clearReviewedHash(Motion $motion, int $sectionId): void
    {
        $reviewed = $this->getReviewedHashes($motion);
        if (isset($reviewed[$sectionId])) {
            unset($reviewed[$sectionId]);
            $motion->setExtraDataKey(self::EXTRA_DATA_REVIEWED_KEY, $reviewed);
        }
    }
}
