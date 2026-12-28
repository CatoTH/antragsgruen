<?php

use app\components\UrlHelper;
use app\models\db\{Amendment, User};
use app\models\forms\CommentForm;
use app\views\motion\LayoutHelper as MotionLayoutHelper;
use yii\helpers\Html;

/**
 * @var \yii\web\View $this
 * @var Amendment $amendment
 * @var int[] $openedComments
 * @var string|null $adminEdit
 * @var null|string $supportStatus
 * @var null|CommentForm $commentForm
 * @var \app\models\db\IProposal $activeProposal
 * @var string|null $procedureToken
 */

$consultation = $amendment->getMyConsultation();
$motion = $amendment->getMyMotion();
$motionType   = $motion->getMyMotionType();
$hasPp = $amendment->getMyMotionType()->getSettingsObj()->hasProposedProcedure;
$hasPpAdminbox = ($hasPp && $amendment->getLatestProposal()->canEditLimitedProposedProcedure());

/** @var \app\controllers\AmendmentController $controller */
$controller = $this->context;
/** @var \app\models\settings\Layout $layout */
$layout     = $controller->layoutParams;
if ($hasPp && $hasPpAdminbox) {
    $layout->loadSelectize();
}

$backUrl = $controller->getRequestValue('backUrl');
$backTitle = $controller->getRequestValue('backTitle');
if (is_string($backUrl) && is_string($backTitle) && UrlHelper::isLocalUrl($backUrl)) {
    $layout->addBreadcrumb($backTitle, $backUrl);
    $layout->addBreadcrumb($amendment->getShortTitle());
} else {
    if (!$motionType->amendmentsOnly) {
        $motionUrl = UrlHelper::createMotionUrl($motion);
        $layout->addBreadcrumb($motion->getBreadcrumbTitle(), $motionUrl);
    }
    if ($amendment->amendingAmendmentId) {
        $amendedAmendment = $amendment->amendedAmendment;
        $layout->addBreadcrumb($amendedAmendment->getFormattedTitlePrefix() ?? '', UrlHelper::createAmendmentUrl($amendedAmendment));
    }
    if (!$consultation->getSettings()->hideTitlePrefix && $amendment->getFormattedTitlePrefix() != '') {
        $layout->addBreadcrumb($amendment->getFormattedTitlePrefix());
    } else {
        $layout->addBreadcrumb(Yii::t('amend', 'amendment'));
    }
}

$this->title = $amendment->getTitle() . ' (' . $consultation->title . ')';

$sidebarRows = include(__DIR__ . DIRECTORY_SEPARATOR . '_view_sidebar.php');

if (User::getCurrentUser()) {
    $fullscreenButton = $this->render('@app/views/shared/_fullscreen_toggle.php', [
        'init_page' => 'amendment-' . $amendment->id,
        'init_content_url' => UrlHelper::absolutizeLink(UrlHelper::createAmendmentUrl($amendment, 'rest')),
        'consultation' => $consultation,
    ]);
} else {
    $fullscreenButton = '';
}

echo '<div class="primaryHeader">';
echo '<h1>' . Html::encode($amendment->getTitle()) . '</h1>';
echo $fullscreenButton;
echo '</div>';

$layout->addJsTranslation("motion");
?>
    <script type="module" crossorigin="anonymous">
        import { AmendmentShow } from '/js/modules/frontend/AmendmentShow.js';
        new AmendmentShow();
    </script>
<?php

echo $layout->getMiniMenu('sidebarSmall');

if ($consultation->getSettings()->hasSpeechLists) {
    echo $this->render('@app/views/speech/_footer_widget', ['queue' => $motion->getActiveSpeechQueue()]);
}

$minHeight               = max(0, $sidebarRows * 40 - 100) . 'px';
$supportCollectingStatus = (
    $amendment->status === Amendment::STATUS_COLLECTING_SUPPORTERS &&
    !$amendment->isDeadlineOver()
);

echo '<div class="motionData" style="min-height: ' . $minHeight . ';"><div class="content">';

echo $this->render('_view_amendmentdata', [
    'amendment' => $amendment,
]);

echo $controller->showErrors();


if ($supportCollectingStatus) {
    echo '<div class="alert alert-info supportCollectionHint" role="alert">';
    $supportType   = $amendment->getMyMotionType()->getAmendmentSupportTypeClass();
    $min           = $supportType->getSettingsObj()->minSupporters;
    $curr          = count($amendment->getSupporters(true));
    $minAll        = $min + 1;
    $currAll       = $curr + count($motion->getInitiators());
    $minFemale     = $supportType->getSettingsObj()->minSupportersFemale;
    $currFemale  = $amendment->getSupporterCountByGender('female');

    $searches = ['%MIN%', '%CURR%', '%MIN_ALL%', '%CURR_ALL%', '%MIN_F%', '%CURR_F%'];
    $replaces = [$min, $curr, $minAll, $currAll, $minFemale, $currFemale];

    if ($amendment->hasEnoughSupporters($supportType)) {
        $textTmpl = $motion->getMyMotionType()->getConsultationTextWithFallback('amend', 'support_collection_reached_hint');
        if ($supportType->getSettingsObj()->allowMoreSupporters) {
            $textTmpl .= ' ' . $motion->getMyMotionType()->getConsultationTextWithFallback('amend', 'support_collection_reached_hint_m');
        }
        echo str_replace($searches, $replaces, $textTmpl);
    } else {
        if ($minFemale) {
            echo str_replace($searches, $replaces, Yii::t('motion', 'support_collection_hint_female'));
        } else {
            $textTmpl = $motion->getMyMotionType()->getConsultationTextWithFallback('amend', 'support_collection_hint');
            echo str_replace($searches, $replaces, $textTmpl);
        }
        if ($supportType->getSettingsObj()->autoSubmitOnSupportersReached) {
            echo ' ' . $amendment->getMyMotionType()->getConsultationTextWithFallback('amend', 'support_collection_auto_hint');
        }
    }
    if (!is_a($motion->getMyMotionType()->getAmendmentSupportPolicy(), \app\models\policies\All::class) && !User::getCurrentUser()) {
        $loginUrl = UrlHelper::createUrl(['user/login', 'backUrl' => Yii::$app->request->url]);
        echo '<div style="vertical-align: middle; line-height: 40px; margin-top: 20px;">';
        echo '<a href="' . Html::encode($loginUrl) . '" class="btn btn-default pull-right" rel="nofollow">' .
             '<span class="icon glyphicon glyphicon-log-in" aria-hidden="true"></span> ' .
             Yii::t('base', 'menu_login') . '</a>';

        echo Html::encode(Yii::t('structure', 'policy_logged_supp_denied'));
        echo '</div>';
    }
    echo '</div>';
}
if ($amendment->canFinishSupportCollection()) {
    echo Html::beginForm('', 'post', ['class' => 'amendmentSupportFinishForm']);

    echo '<button type="submit" name="amendmentSupportFinish" class="btn btn-success">';
    echo Yii::t('amend', 'support_finish_btn');
    echo '</button>';

    echo Html::endForm();
}

echo '</div>';
echo '</div>';

if (User::getCurrentUser()?->getSettingsObj()->allowPrivateComments && !$amendment->getPrivateComment() && $consultation->getSettings()->showPrivateNotes) {
    ?>
    <div class="privateNoteOpener">
        <button class="btn btn-link btn-sm" tabindex="0" type="button">
            <span class="glyphicon glyphicon-pushpin" aria-hidden="true"></span>
            <?= Yii::t('motion', 'private_notes') ?>
        </button>
    </div>
    <?php
}

if ($hasPp) {
    if ($hasPpAdminbox) {
        ?>
        <div class="proposedChangesOpener">
            <button class="btn btn-default btn-sm">
                <span class="glyphicon glyphicon-chevron-down" aria-hidden="true"></span>
                <?= Yii::t('amend', 'proposal_open') ?>
            </button>
        </div>
        <?php

        echo $this->render('_set_proposed_procedure', [
            'amendment' => $amendment,
            'proposal' => $activeProposal,
            'context'   => 'view',
            'msgAlert'  => null,
        ]);
    }
    if ($activeProposal->proposalFeedbackHasBeenRequested() && $activeProposal->canAgreeToProposedProcedure($procedureToken)) {
        echo $this->render('@app/views/shared/_view_agree_to_proposal', ['imotion' => $amendment, 'proposal' => $activeProposal, 'procedureToken' => $procedureToken]);
    }
}

if ($amendment->status === Amendment::STATUS_DRAFT) {
    ?>
    <div class="content">
        <div class="alert alert-info alertDraft">
            <p><?= Yii::t('motion', 'info_draft_admin') ?></p>
        </div>
    </div>
    <?php
}

echo $this->render('_view_text', [
    'amendment' => $amendment,
    'proposal' => $activeProposal,
]);

$currUserId    = (Yii::$app->user->isGuest ? 0 : Yii::$app->user->id);
$supporters    = $amendment->getSupporters(true);
$supportPolicy = $motion->getMyMotionType()->getAmendmentSupportPolicy();
$supportType   = $motion->getMyMotionType()->getAmendmentSupportTypeClass();

$loginlessSupported = \app\models\db\AmendmentSupporter::getMyLoginlessSupportIds();
echo MotionLayoutHelper::printSupportingSection($amendment, $supporters, $supportPolicy, $supportType, $loginlessSupported);
echo MotionLayoutHelper::printLikeDislikeSection($amendment, $supportPolicy, $supportStatus);

$amendingAmendments = $amendment->getVisibleAmendments();
if (count($amendingAmendments) > 0) {
    echo '<section class="amendments" aria-labelledby="amendmentsTitle">' .
        '<h2 class="green" id="amendmentsTitle">' . Yii::t('amend', 'amending_amendments') . '</h2>
    <div class="content">';

    echo '<ul class="amendments">';
    foreach ($amendingAmendments as $amendingAmendment) {
        echo '<li>';
        $aename = $amendingAmendment->getFormattedTitlePrefix();
        if ($aename === '') {
            $aename = $amendingAmendment->id;
        }
        $amendLink     = UrlHelper::createAmendmentUrl($amendingAmendment);
        $amendStatuses = $consultation->getStatuses()->getStatusNames();
        echo Html::a(Html::encode($aename), $amendLink, ['class' => 'amendment' . $amendingAmendment->id]);
        echo ' (' . Html::encode($amendingAmendment->getInitiatorsStr() . ', ' . $amendStatuses[$amendingAmendment->status]) . ')';
        echo '</li>';
    }
    echo '</ul>';

    echo '</div></section>';
}

$alternativeCommentView = \app\models\layoutHooks\Layout::getAmendmentAlternativeComments($amendment);
if ($alternativeCommentView) {
    echo $alternativeCommentView;
} elseif ($motion->getMyMotionType()->maySeeIComments()) {
    echo $this->render('_view_comments', ['amendment' => $amendment, 'commentForm' => $commentForm]);
}
