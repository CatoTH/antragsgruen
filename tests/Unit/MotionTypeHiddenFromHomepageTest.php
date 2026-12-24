<?php

namespace Tests\Unit;

use app\components\MotionSorter;
use app\models\db\repostory\ConsultationRepository;
use app\models\db\{Amendment, Consultation, IMotion, Motion};
use Codeception\Attribute\Group;
use Tests\Support\Helper\DBTestBase;

#[Group('database')]
class MotionTypeHiddenFromHomepageTest extends DBTestBase
{
    /**
     * @param IMotion[] $imotions
     * @return string[]
     */
    private static function getKeys(array $imotions): array
    {
        return array_map(fn(IMotion $imotion) => (is_a($imotion, Motion::class) ? 'm' : 'a') . $imotion->id, $imotions);
    }

    public function testNothingIsFilteredByDefault(): void
    {
        /** @var Consultation $consultation */
        $consultation = Consultation::findOne(1);

        $filtered = MotionSorter::filterHiddenFromHomepage($consultation->motions);
        $this->assertSame(self::getKeys($consultation->motions), self::getKeys($filtered));
    }

    public function testMotionsAndAmendmentsOfHiddenTypesAreFiltered(): void
    {
        $consultation = ConsultationRepository::getConsultationById(1);
        $consultation->getMotionType(1)->getSettingsObj()->hiddenFromHomepage = true;

        $motion = $consultation->getMotion(2);
        $amendment = $motion->amendments[0];
        $this->assertInstanceOf(Amendment::class, $amendment);

        /** @var Motion $otherMotion Motion 4 is of motion type 7 in consultation 4 */
        $otherMotion = Motion::findOne(4);
        $this->assertFalse($otherMotion->getMyMotionType()->getSettingsObj()->hiddenFromHomepage);

        $filtered = MotionSorter::filterHiddenFromHomepage([$motion, $amendment, $otherMotion]);
        $this->assertSame(['m4'], self::getKeys($filtered));

        // The derived listings (home page, all motions, resolutions, motions by tag) build on this
        [$imotions, $resolutions] = MotionSorter::getIMotionsAndResolutions(MotionSorter::filterHiddenFromHomepage($consultation->motions));
        $this->assertSame([], $imotions);
        $this->assertSame([], $resolutions);
    }
}
