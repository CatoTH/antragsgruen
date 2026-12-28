<?php

declare(strict_types=1);

namespace app\models\events;

use app\models\db\{Amendment, AmendmentSupporter};
use yii\base\Event;

class AmendmentSupporterEvent extends Event
{
    public function __construct(
        public AmendmentSupporter $supporter,
        public Amendment $amendment, // The instance the support was created on, so changes are visible to the caller
        public bool $hadEnoughSupportersBefore
    ) {
        parent::__construct([]);
    }
}
