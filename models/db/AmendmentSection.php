<?php

namespace app\models\db;

use app\models\SectionedParagraph;
use app\models\settings\AntragsgruenApp;
use app\components\{diff\AmendmentRewriter, diff\ArrayMatcher, diff\Diff, diff\DiffRenderer, HTMLTools, LineSplitter};
use app\models\exceptions\Internal;
use app\models\sectionTypes\{ISectionType, SectionLanguageMode};

/**
 * @property int|null $amendmentId
 * @property int $sectionId
 * @property string $data
 * @property string $dataRaw
 * @property int $public
 * @property string $cache
 * @property string|null $metadata
 */
class AmendmentSection extends IMotionSection
{
    private ?MotionSection $originalMotionSection = null;
    private ?AmendmentSection $amendedAmendmentSection = null;

    public static function tableName(): string
    {
        return AntragsgruenApp::getInstance()->tablePrefix . 'amendmentSection';
    }

    public function getSettings(): ?ConsultationSettingsMotionSection
    {
        $section = $this->getOriginalMotionSection();
        if ($section) {
            return $section->getSettings();
        } else {
            return ConsultationSettingsMotionSection::findOne($this->sectionId);
        }
    }

    public function getAmendment(): ?Amendment
    {
        if ($this->amendmentId === null) {
            return null;
        }
        return $this->getCachedConsultation()->getAmendment($this->amendmentId);
    }

    public function getMotion(): ?Motion
    {
        if ($this->originalMotionSection) {
            return $this->originalMotionSection->getMotion();
        }
        if ($this->amendmentId === null) {
            return null;
        }
        return $this->getCachedConsultation()->getMotion($this->getAmendment()->motionId);
    }

    public function getCachedConsultation(): ?Consultation
    {
        $current = Consultation::getCurrent();
        if ($current) {
            if ($this->amendmentId === null) {
                return $current;
            }
            $amend = $current->getAmendment($this->amendmentId);
            if ($amend) {
                return $current;
            }
        }
        $amendment = Amendment::findOne($this->amendmentId);

        return $amendment?->getMyConsultation();
    }

    public function rules(): array
    {
        return [
            [['amendmentId', 'sectionId'], 'required'],
            [['amendmentId', 'sectionId'], 'number'],
            [['dataRaw'], 'safe'],
        ];
    }

    public function getOriginalMotionSection(): ?MotionSection
    {
        if ($this->originalMotionSection === null) {
            $motion = $this->getMotion();
            if ($motion) {
                foreach ($this->getMotion()->getActiveSections() as $section) {
                    if ($section->sectionId === $this->sectionId) {
                        $this->originalMotionSection = $section;
                    }
                }
            } else {
                return null;
            }
        }
        return $this->originalMotionSection;
    }

    /**
     * An amendment section is pre-filled with the motion's original text even where the amendment
     * proposes no change there, so "not empty" would treat every language as having content. What
     * matters here is whether the amendment actually changes anything - i.e. whether it differs
     * from the original - matching how e.g. Title::getAmendmentFormatted()/
     * TextSimpleCommon::getAmendmentFormatted() already decide whether there's anything to display.
     */
    public function hasContentForFiltering(): bool
    {
        $original = $this->getOriginalMotionSection();
        if ($original) {
            return $this->getData() !== $original->getData();
        }

        return !$this->getSectionType()->isEmpty();
    }

    public function setOriginalMotionSection(MotionSection $motionSection): void
    {
        $this->originalMotionSection = $motionSection;
    }

    /**
     * Only needed while creating an amendment to another amendment, as there is no saved amendment yet
     * to derive the amended amendment from.
     */
    public function setAmendedAmendmentSection(?AmendmentSection $amendmentSection): void
    {
        $this->amendedAmendmentSection = $amendmentSection;
    }

    /**
     * The text this amendment section is written against when editing single paragraphs:
     * for an amendment to another amendment, that amendment's text (so its changes are kept),
     * otherwise the original motion text.
     */
    public function getBaseTextForEditing(): ?string
    {
        $amendedSection = $this->amendedAmendmentSection;
        $amendedAmendment = $this->getAmendment()?->amendedAmendment;
        if ($amendedSection === null && $amendedAmendment) {
            foreach ($amendedAmendment->getActiveSections() as $section) {
                if ($section->sectionId === $this->sectionId) {
                    $amendedSection = $section;
                }
            }
        }
        if ($amendedSection && $amendedSection->data !== '') {
            return $amendedSection->data;
        }
        return $this->getOriginalMotionSection()?->getData();
    }

    public function getFirstLineNumber(): int
    {
        $first = $this->getMotion()->getFirstLineNumber();
        // All languages, for the same reason as MotionSection::getFirstLineNumber(): must find
        // $this and produce a stable line count regardless of the reader's browsing language.
        foreach ($this->getAmendment()->getSortedSections(false, false, SectionLanguageMode::AllLanguages) as $section) {
            /** @var AmendmentSection $section */
            if ($section->sectionId === $this->sectionId) {
                return $first;
            }
            if (!$section->getOriginalMotionSection()) {
                throw new Internal('Did not find myself');
            }
            $first += $section->getOriginalMotionSection()->getNumberOfCountableLines();
        }
        throw new Internal('Did not find myself');
    }

    /**
     * Paragraph numbering starts at 0
     * The last returned paragraph number does not actually exist but exists to calculate the length of the
     * actual last paragraph
     *
     * @return int[]
     */
    public function getParagraphLineNumberHelper(): array
    {
        $motionParas = HTMLTools::sectionSimpleHTML($this->getOriginalMotionSection()->getData());
        $motionParas = array_map(fn(SectionedParagraph $par) => $par->html, $motionParas);
        $lineLength      = $this->getMotion()->getMyConsultation()->getSettings()->lineLength;
        $lineNumber      = $this->getFirstLineNumber();
        $paraLineNumbers = [];
        for ($paraNo = 0; $paraNo < count($motionParas); $paraNo++) {
            $paraLineNumbers[$paraNo] = $lineNumber;
            $lineNumber += LineSplitter::countMotionParaLines($motionParas[$paraNo], $lineLength);
        }
        $paraLineNumbers[count($motionParas)] = $lineNumber;
        return $paraLineNumbers;
    }

    /**
     * Returns a hashmap of changed paragraphs.
     * The paragraphs are returned as object including additional information about the line numbers etc.
     *
     * @param SectionedParagraph[] $origParagraphs
     * @param bool $splitListItems
     * @param int[]|null $origParagraphLineCounts The number of lines of each of $origParagraphs, if already known.
     *                                            Avoids counting them again for every amendment.
     * @return MotionSectionParagraphAmendment[]
     */
    public function diffDataToOrigParagraphs(array $origParagraphs, bool $splitListItems = true, ?array $origParagraphLineCounts = null): array
    {
        /*
        $cached = $this->getCacheItem('diffDataToOrigParagraphs');
        if ($cached !== null && false) {
            return $cached;
        }
        */

        $firstLine  = $this->getFirstLineNumber();
        $lineLength = $this->getMotion()->getMyConsultation()->getSettings()->lineLength;

        $amParagraphs = [];
        $newSections = HTMLTools::sectionSimpleHTML($this->data, $splitListItems);
        $diff         = new Diff();
        $diffParas    = $diff->compareHtmlParagraphs($origParagraphs, $newSections, DiffRenderer::FORMATTING_CLASSES);

        foreach ($diffParas as $paraNo => $diffPara) {
            $firstDiffPos = DiffRenderer::paragraphContainsDiff($diffPara);
            if ($firstDiffPos !== null) {
                $unchanged             = mb_substr($diffPara, 0, $firstDiffPos);
                $lines                 = LineSplitter::countMotionParaLines($unchanged, $lineLength);
                $firstDiffLine         = $firstLine + $lines - 1;
                $amSec                 = new MotionSectionParagraphAmendment(
                    $this->amendmentId,
                    $this->sectionId,
                    $paraNo,
                    $diffPara,
                    $firstDiffLine
                );
                $amParagraphs[$paraNo] = $amSec;
            }
            if (count($origParagraphs) > 0) {
                // $origParagraphs can be empty if the original motion is completely empty
                $firstLine += $origParagraphLineCounts[$paraNo] ?? LineSplitter::countMotionParaLines($origParagraphs[$paraNo]->html, $lineLength);
            }
        }
        /*
        $this->setCacheItem('diffDataToOrigParagraphs', $amParagraphs);
        */
        return $amParagraphs;
    }

    /**
     * Returns a hashmap of changed paragraphs. Only the actual diff-string is returned.
     *
     * @param SectionedParagraph[] $origParagraphs
     * @return string[]
     */
    public function diffStrToOrigParagraphs(array $origParagraphs, bool $splitListItems, int $formatting): array
    {
        $amParagraphs = [];
        $newSections = HTMLTools::sectionSimpleHTML($this->data, $splitListItems);
        $diff         = new Diff();
        $diffParas = $diff->compareHtmlParagraphs($origParagraphs, $newSections, $formatting);
        foreach ($diffParas as $paraNo => $diffPara) {
            $firstDiffPos = DiffRenderer::paragraphContainsDiff($diffPara);
            if ($firstDiffPos !== null) {
                $amParagraphs[$paraNo] = $diffPara;
            }
        }
        return $amParagraphs;
    }

    /**
     * @return string[]
     */
    public function getParagraphsRelativeToOriginal(bool $splitListItems = true): array
    {
        $newSections = HTMLTools::sectionSimpleHTML($this->data, $splitListItems);
        $oldSections = HTMLTools::sectionSimpleHTML($this->getOriginalMotionSection()->getData(), $splitListItems);
        return ArrayMatcher::computeMatchingAffectedParagraphs($oldSections, $newSections);
    }

    /**
     * @param string[] $overrides
     * @throws Internal
     */
    public function canRewrite(string $newMotionHtml, array $overrides): bool
    {
        if ($this->getSettings()->type !== ISectionType::TYPE_TEXT_SIMPLE) {
            throw new Internal('Rewriting is only possible for simple text');
        }
        $oldMotionHtml = $this->getOriginalMotionSection()->getData();
        return AmendmentRewriter::canRewrite($oldMotionHtml, $newMotionHtml, $this->data, $overrides);
    }

    /**
     * @return array<array{text: string, amendmentDiff: string, motionNewDiff: string, lineFrom?: int, lineTo?: int}>
     */
    public function getRewriteCollisions(string $newMotionHtml, bool $asDiff = false, bool $debug = false): array
    {
        if ($this->getSettings()->type != ISectionType::TYPE_TEXT_SIMPLE) {
            throw new Internal('Rewriting is only possible for simple text');
        }
        $oldMotionHtml = $this->getOriginalMotionSection()->getData();
        return AmendmentRewriter::getCollidingParagraphs(
            $oldMotionHtml,
            $newMotionHtml,
            $this->data,
            $asDiff,
            $this->getParagraphLineNumberHelper(),
            $debug
        );
    }

    /**
     * @param string[] $overrides
     */
    public function performRewrite(string $newMotionHtml, array $overrides = []): void
    {
        $overrides     = array_map(fn (string $html): string => HTMLTools::cleanSimpleHtml($html), $overrides);
        $oldMotionHtml = $this->getOriginalMotionSection()->getData();
        $this->data    = AmendmentRewriter::performRewrite($oldMotionHtml, $newMotionHtml, $this->data, $overrides);
    }

    public function getData(): string
    {
        /** @phpstan-ignore-next-line */
        return ($this->data === null ? '' : $this->data); // null = not yet populated, e.g. a freshly constructed section
    }

    public function setData(string $data): void
    {
        // setAmendmentData() is called for every submitted section on every save, whether or not its
        // content actually changed - only clear the marker on a genuine edit, so re-saving an
        // amendment without touching an auto-filled section keeps it marked as such.
        if ($data !== $this->getData()) {
            $this->clearAutofillMarker();
        }
        $this->data = $data;
    }
}
