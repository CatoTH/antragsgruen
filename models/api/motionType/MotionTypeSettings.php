<?php

declare(strict_types=1);

namespace app\models\api\motionType;

use app\models\db\ConsultationMotionType;

class MotionTypeSettings
{
    public function __construct(
        public bool $amendmentsOnly,
        public MotionTypeSettingsAmendmentMultipleParagraphs $amendmentMultipleParagraphs,
        public bool $screeningMotions,
        public bool $screeningAmendments,
        public bool $hasProposedProcedure,
        public bool $hasResponsibilities,
        public bool $allowAmendmentsToAmendments,
        /** @var MotionTypeDeadlineEntry[] */
        public array $mergingDeadlines,
        /** @var MotionTypeDeadlineEntry[] */
        public array $amendmentsToAmendmentsDeadlines,
        public bool $hiddenFromHomepage,
    ) {
    }

    public static function fromEntity(ConsultationMotionType $motionType): self
    {
        $settings = $motionType->getSettingsObj();

        return new self(
            amendmentsOnly: (bool) $motionType->amendmentsOnly,
            amendmentMultipleParagraphs: MotionTypeSettingsAmendmentMultipleParagraphs::fromDbValue($motionType->amendmentMultipleParagraphs),
            screeningMotions: $settings->screeningMotions,
            screeningAmendments: $settings->screeningAmendments,
            hasProposedProcedure: $settings->hasProposedProcedure,
            hasResponsibilities: $settings->hasResponsibilities,
            allowAmendmentsToAmendments: $settings->allowAmendmentsToAmendments,
            mergingDeadlines: MotionTypeDeadlineEntry::fromDeadlineType($motionType, ConsultationMotionType::DEADLINE_MERGING),
            amendmentsToAmendmentsDeadlines: MotionTypeDeadlineEntry::fromDeadlineType($motionType, ConsultationMotionType::DEADLINE_AMENDMENTS_TO_AMENDMENTS),
            hiddenFromHomepage: $settings->hiddenFromHomepage,
        );
    }
}
