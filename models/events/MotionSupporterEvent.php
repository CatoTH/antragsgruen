<?php

declare(strict_types=1);

namespace app\models\events;

use app\models\db\{Motion, MotionSupporter};
use yii\base\Event;

class MotionSupporterEvent extends Event
{
    public function __construct(
        public MotionSupporter $supporter,
        public Motion $motion, // The instance the support was created on, so changes are visible to the caller
        public bool $hadEnoughSupportersBefore
    ) {
        parent::__construct([]);
    }
}
