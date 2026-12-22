<?php

use app\components\{HTMLTools, UrlHelper};
use app\models\db\{Amendment, Motion};
use app\models\mergeAmendments\{Draft, Init};
use yii\helpers\Html;

/**
 * @var Yii\web\View $this
 * @var Motion $motion
 * @var Draft|null $draft
 * @var Motion|null $unconfirmed
 * @var Amendment[] $amendments
 */

/** @var \app\controllers\MotionController $controller */
$controller  = $this->context;
/** @var \app\models\settings\Layout $layout */
$layout      = $controller->layoutParams;

$this->title           = str_replace('%NAME%', $motion->getTitleWithPrefix(), Yii::t('amend', 'merge_init_title'));
$layout->robotsNoindex = true;
$layout->addBreadcrumb($motion->getBreadcrumbTitle(), UrlHelper::createMotionUrl($motion));
$layout->addBreadcrumb(Yii::t('amend', 'merge_bread'));

?>
<h1><?= Html::encode($this->title) ?></h1>
<script type="module" crossorigin="anonymous">
    import { MergeInit } from "/js/modules/frontend/MergeInit.js";
    new MergeInit(document.querySelector(".motionMergeInit"));
</script>
<div class="motionMergeInit">
    <div class="content">
        <div class="alert alert-info">
            <?= Yii::t('amend', 'merge_init_explanation') ?>
        </div>
    </div>

    <h2 class="green"><?= Yii::t('amend', 'merge_init_all') ?></h2>
    <div class="content">
        <?php
        if ($unconfirmed) { ?>
            <div class="alert alert-info unconfirmedExistsAlert">
                <?php
                echo Yii::t('amend', 'merge_init_unconf_hint');
                $confirmUrl = UrlHelper::createMotionUrl($unconfirmed, 'merge-amendments-confirm');
                ?>
                <div class="pull-right">
                    <a href="<?= Html::encode($confirmUrl) ?>" class="btn btn-primary">
                        <?= Yii::t('amend', 'merge_init_unconf_btn') ?>
                    </a>
                </div>
            </div>
            <?php
        }
        if ($draft) { ?>
            <div class="alert alert-info draftExistsAlert">
                <?php
                $date = \app\components\Tools::formatMysqlDateTime($draft->draftMotion->dateCreation);
                echo str_replace('%DATE%', $date, Yii::t('amend', 'merge_init_draft_hint'));

                $mergeContUrl = UrlHelper::createMotionUrl($motion, 'merge-amendments', ['resume' => $draft->draftMotion->id]);
                ?>
                <div class="pull-right">
                    <a href="<?= Html::encode($mergeContUrl) ?>" class="btn btn-primary">
                        <?= Yii::t('amend', 'merge_init_draft_btn') ?>
                    </a>
                </div>
            </div>
            <?php
        } ?>

        <?php
        $formUrl = UrlHelper::createMotionUrl($motion, 'merge-amendments');
        echo Html::beginForm($formUrl, 'post', ['class' => 'mergeAllRow']);

        if (count($amendments) > 0) {
            $hasProposals = false;
            $hasProposalText = false;
            $hasVoteResults = false;
            foreach ($motion->getVisibleAmendmentsSorted() as $amend) {
                if ($amend->getLatestProposal()->proposalStatus !== null) {
                    $hasProposals = true;
                }
                if ($amend->getLatestProposal()->getMyProposalReference()) {
                    $hasProposalText = true;
                }
                if (in_array($amend->votingStatus, [Amendment::STATUS_ACCEPTED, Amendment::STATUS_REJECTED])) {
                    $hasVoteResults = true;
                }
            }
            ?>
            <div class="toMergeAmendments">
                <table class="mergeTable">
                    <thead>
                    <tr>
                        <th class="colCheck"><?= Yii::t('amend', 'merge_amtable_merge') ?></th>
                        <th class="colTitle"><?= Yii::t('amend', 'merge_amtable_title') ?></th>
                        <th class="colStatus"><?= Yii::t('amend', 'merge_amtable_status') ?></th>
                        <?php
                        if ($hasProposals) {
                            ?>
                            <th class="colProposal"><?= Yii::t('amend', 'merge_amtable_proposal') ?></th>
                            <?php
                        }
                        if ($hasVoteResults) {
                            ?>
                            <th class="colProposal"><?= Yii::t('amend', 'merge_amtable_voting') ?></th>
                            <?php
                        }
                        ?>
                        <th class="colText"><?= Yii::t('amend', 'merge_amtable_text') ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php
                    foreach ($amendments as $amend) {
                        $id = 'markAmendment' . $amend->id;
                        echo '<tr class="amendment' . $amend->id . '"><td class="colCheck">';
                        echo Html::checkbox(
                            'amendments[' . $amend->id . ']',
                            $amend->markForMergingByDefault($hasProposals),
                            ['class' => 'selectSingle amendment' . $amend->id, 'id' => $id]
                        );
                        echo '</td><td class="colTitle">';
                        echo '<label for="' . $id . '">';
                        echo Html::a(Html::encode($amend->getFormattedTitlePrefix()), $amend->getLink());
                        echo '</label>';
                        if ($amend->globalAlternative) {
                            echo ' <small>(' . Yii::t('amend', 'global_alternative') . ')</small>';
                        }
                        echo '</td><td class="colStatus">';
                        echo $amend->getFormattedStatus();
                        echo '</td>';
                        if ($hasProposals) {
                            echo '<td class="colProposal">' . $amend->getLatestProposal()?->getFormattedProposalStatus() . '</td>';
                        }
                        if ($hasVoteResults) {
                            echo '<td class="colVoting">';
                            if ($amend->votingStatus === Amendment::STATUS_ACCEPTED) {
                                echo Yii::t('voting', 'status_accepted');
                            }
                            if ($amend->votingStatus === Amendment::STATUS_REJECTED) {
                                echo Yii::t('voting', 'status_rejected');
                            }
                            echo '</td>';
                        }

                        /** @var \app\models\db\AmendmentProposal[] $proposalsWithAlternativeText */
                        $proposalsWithAlternativeText = array_values(array_filter($amend->proposals, function (\app\models\db\AmendmentProposal $amendProposal) {
                            return $amendProposal->hasAlternativeProposaltext(false);
                        }));
                        $needsLabels = (count($amend->proposals) > 1);

                        echo '<td class="colText hasAlternative">';
                        if (count($proposalsWithAlternativeText) > 0) {
                            echo '<label class="textOriginal">';
                            echo '<input type="radio" name="textVersion[' . $amend->id . ']" value="' . Init::TEXT_VERSION_ORIGINAL . '"> ';
                            echo Yii::t('amend', 'merge_amtable_text_orig') . ' ';
                            echo HTMLTools::amendmentDiffTooltip($amend, 'bottom');
                            echo '</label>';

                            foreach ($proposalsWithAlternativeText as $proposal) {
                                echo '<label class="textProposal">';
                                echo '<input type="radio" name="textVersion[' . $amend->id . ']" value="' . Init::TEXT_VERSION_PROPOSAL . $proposal->id . '" checked>';
                                echo ' ' . Yii::t('amend', 'merge_amtable_text_prop') . ' ';
                                if ($needsLabels) {
                                    echo $proposal->version . ' ';
                                }
                                echo HTMLTools::amendmentDiffTooltip($proposal->getMyProposalReference(), 'bottom');
                                echo '</label>';
                            }
                        } else {
                            echo HTMLTools::amendmentDiffTooltip($amend, 'bottom');
                        }
                        echo '</td>';
                        echo '</tr>' . "\n";
                    }
                    ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <td class="colCheck">
                            <input type="checkbox" name="selectAll" class="selectAll"
                                   title="<?= HTMLTools::encodeTranslationForAttribute(Yii::t('amend', 'merge_amtable_all')) ?>">
                        </td>
                    </tr>
                    </tfoot>
                </table>
            </div>
            <?php
            $exportLink = UrlHelper::createMotionUrl($motion, 'merge-amendments-init-pdf', ['activated' => 'IDS']);
            ?>
            <div class="pull-left exportHolder">
                <a href="<?= Html::encode($exportLink) ?>"><span class="glyphicon glyphicon-download"></span> PDF</a>
            </div>
            <?php
        }

        if ($draft) {
            ?>
            <input type="hidden" name="discard" value="1">
            <button type="submit" class="btn btn-default discard pull-right">
                <?= Yii::t('amend', 'merge_init_all_discard') ?>
            </button>
            <?php
        } else {
            ?>
            <button type="submit" class="btn btn-primary pull-right">
                <?= Yii::t('amend', 'merge_init_all_start') ?>
            </button>
            <?php
        }
        echo Html::endForm();
        ?>
    </div>

    <h2 class="green"><?= Yii::t('amend', 'merge_init_single') ?></h2>
    <div class="content">
        <ul class="mergeSingle">
            <?php
            foreach ($motion->getAmendmentsRelevantForCollisionDetection() as $amendment) {
                $mergeUrl = UrlHelper::createAmendmentUrl($amendment, 'merge');
                ?>
                <li>
                    <?= HTMLTools::amendmentDiffTooltip($amendment, 'right') ?>
                    <a href="<?= Html::encode($mergeUrl) ?>">
                        <span class="merge"><?= Yii::t('amend', 'merge_merge') ?>:</span>
                        <span class="title"><?= Html::encode($amendment->getShortTitle()) ?></span>
                        <span class="initiator">(<?= Yii::t('amend', 'merge1_amend_by') ?>:
                            <?= Html::encode($amendment->getInitiatorsStr()) ?>)</span>
                    </a>
                </li>
                <?php
            }
            ?>
        </ul>
    </div>
</div>
