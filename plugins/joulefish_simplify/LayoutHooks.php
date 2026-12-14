<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify;

use app\controllers\MotionController;
use app\models\db\Motion;
use app\models\layoutHooks\Hooks;
use Yii;

class LayoutHooks extends Hooks
{
    public function endPage(string $before): string
    {
        $controller = Yii::$app->controller;
        if (
            !($controller instanceof MotionController)
            || $controller->action?->id !== 'createconfirm'
            || $controller->consultation === null
        ) {
            return $before;
        }

        $motionSlug = (string)Yii::$app->request->get('motionSlug', '');
        if ($motionSlug === '') {
            return $before;
        }

        $motion = $controller->consultation->getMotion($motionSlug);
        if (!$motion || $motion->status !== Motion::STATUS_DRAFT || !$motion->canEditText()) {
            return $before;
        }

        return $before . Module::renderReviewPanel($motion);
    }
}
