<?php

use app\components\UrlHelper;
use yii\helpers\Html;

/**
 * @var \yii\web\View $this
 * @var \app\models\db\Motion $motion
 */

/** @var \app\controllers\MotionController $controller */
$controller            = $this->context;
/** @var \app\models\settings\Layout $layout */
$layout                = $controller->layoutParams;
$layout->robotsNoindex = true;

$backUrl = $controller->getRequestValue('backUrl');
$backTitle = $controller->getRequestValue('backTitle');
if (is_string($backUrl) && is_string($backTitle) && UrlHelper::isLocalUrl($backUrl)) {
    $layout->addBreadcrumb($backTitle, $backUrl);
}
if (!$motion->getMyConsultation()->getForcedMotion()) {
    $layout->addBreadcrumb($motion->motionType->getTitleSingularForDisplay());
}

$this->title = Yii::t('motion', 'err_not_visible_title') . ' (' . $motion->getMyConsultation()->title . ')';

?>
<h1><?= Html::encode(Yii::t('motion', 'err_not_visible_title')) ?></h1>
<div class="content">
    <div class="alert alert-danger"><?= Yii::t('motion', 'err_not_visible') ?></div>
</div>
