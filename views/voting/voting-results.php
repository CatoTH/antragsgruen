<?php

use app\components\UrlHelper;
use app\models\db\{Consultation, User};
use app\models\proposedProcedure\Factory;
use yii\helpers\Html;
use app\components\HTMLTools;

/**
 * @var \yii\web\View $this
 */

/** @var \app\controllers\ConsultationController $controller */
$controller = $this->context;
$consultation = $controller->consultation;
/** @var \app\models\settings\Layout $layout */
$layout       = $controller->layoutParams;
// The voting endpoints authenticate by JWT, like the rest of the REST API
$layout->provideJwt = true;
$layout->addBreadcrumb(Yii::t('voting', 'votings_bc'), UrlHelper::createUrl('/consultation/votings'));
$layout->addBreadcrumb(Yii::t('voting', 'results_bc'));
$this->title = html_entity_decode(Yii::t('voting', 'results_title'), ENT_COMPAT, 'UTF-8');

$layout->addJsTranslation('voting');

$sidebarMode = 'results';
include(__DIR__ . DIRECTORY_SEPARATOR . '_sidebar.php');

$apiData = [];
foreach (Factory::getPublishedClosedVotingBlocks($consultation) as $votingBlockToRender) {
    $apiData[] = $votingBlockToRender->getUserApiObject(User::getCurrentUser());
}

$CONSTANTS = include(__DIR__ . DIRECTORY_SEPARATOR . '_constants.php');

$fullscreenButton = '<button type="button" title="' . HTMLTools::encodeTranslationForAttribute(Yii::t('motion', 'fullscreen')) . '" class="btn btn-link btnFullscreen"
        data-antragsgruen-widget="frontend/FullscreenToggle">
        <span class="glyphicon glyphicon-fullscreen" aria-hidden="true"></span>
        <span class="sr-only">' . Yii::t('motion', 'fullscreen') . '</span>
    </button>';

?>
<div class="primaryHeader">
    <h1><?= Yii::t('voting', 'results_title') ?></h1>
    <?= $fullscreenButton ?>
</div>

<?= $layout->getMiniMenu('votingSidebarSmall') ?>

<div class="content votingsNoneIndicator<?= (count($apiData) > 0 ? ' hidden' : '') ?>">
    <div class="alert alert-info">
        <?= Yii::t('voting', 'results_none') ?>
    </div>
</div>

<section class="currentVotingWidget votingCommon"
         data-voting="<?= Html::encode(\app\components\Tools::getSerializer()->serialize($apiData, 'json')) ?>"
>
    <div class="currentVoting"></div>
</section>

<script type="module" crossorigin="anonymous">
    import { VotingBlock } from "/js/modules/frontend/VotingBlock.js";
    new VotingBlock(
        document.querySelector(".currentVotingWidget"),
        <?= json_encode($CONSTANTS) ?>
    );
</script>
