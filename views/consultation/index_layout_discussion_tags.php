<?php

use app\components\{MotionSorter, Tools, UrlHelper, HTMLTools};
use app\models\db\{Amendment, Consultation, ConsultationSettingsTag, IMotion, Motion};
use yii\helpers\Html;

/**
 * @var yii\web\View $this
 * @var Consultation $consultation
 * @var \app\models\settings\Layout $layout
 * @var IMotion[] $imotions
 * @var bool $isResolutionList
 */

$layout->addJS('npm/isotope.pkgd.min.js');
$showPrefix = !$consultation->getSettings()->hideTitlePrefix;

$imotions = array_filter($imotions, function(IMotion $motion) {
    return !in_array($motion->status, $motion->getMyConsultation()->getStatuses()->getInvisibleMotionStatuses(false));
});
if (!$showPrefix) {
    usort($imotions, function (IMotion $motion1, IMotion $motion2) {
        return $motion2->getTimestamp() <=> $motion1->getTimestamp();
    });
}
?>
<script type="module" crossorigin="anonymous">
    import { ConsultationDiscussionTags } from "/js/modules/frontend/ConsultationDiscussionTags.js";
    new ConsultationDiscussionTags(document.querySelector('.consultationDiscussionTags'));
</script>
<section class="consultationDiscussionTags">
<?php

$comments = \app\models\db\IComment::getNewestForConsultations([$consultation], 10);
if (count($comments) > 0) {
    ?>
    <section class="expandableRecentComments <?= (count($comments) > 4 ? 'shortened' : '') ?>">
        <h2 class="green"><?= Yii::t('con', 'discuss_comments_title') ?></h2>
        <div class="commentListHolder content">
            <div class="commentList">
                <?php
                foreach ($comments as $comment) {
                    $text  = $comment->getTextAbstract(150);
                    $title = $comment->getIMotion()->getTitleWithPrefix();
                    $more  = '<span class="glyphicon glyphicon-chevron-right" aria-hidden="true"></span> ' . Yii::t('con', 'discuss_comment_link');
                    ?>
                    <div class="motionCommentHolder">
                        <article class="motionComment">
                            <div class="date"><?= Tools::formatMysqlDate($comment->dateCreation) ?></div>
                            <h3 class="commentHeader"><?= Html::encode($comment->name) ?></h3>
                            <div class="commentText">
                                <?= Html::encode($text) ?>
                                <?= Html::a($more, $comment->getLink()) ?>
                            </div>
                            <footer class="motionLink">
                                <?= Yii::t('con', 'discuss_comment_link') ?>:
                                <?= Html::a(Html::encode($title), $comment->getLink()) ?>
                            </footer>
                        </article>
                    </div>
                    <?php
                }
                ?>
            </div>
            <div class="moreActivitiesLink">
                <?php
                $title = '<span class="glyphicon glyphicon-chevron-right" aria-hidden="true"></span> ' . Yii::t('con', 'discuss_comments_more');
                echo Html::a($title, UrlHelper::createUrl('consultation/activitylog'));
                ?>
            </div>
            <div class="showAllComments">
                <button class="btn btn-link">
                    <span class="glyphicon glyphicon-chevron-down" aria-hidden="true"></span>
                    <?= Yii::t('con', 'discuss_comments_expand') ?>
                </button>
            </div>
        </div>
    </section>
    <?php
}
?>

    <h2 class="green" id="motionListSorterTitle"><?= ($isResolutionList ? Yii::t('con', 'resolutions') : Yii::t('con', 'All Motions')) ?></h2>
    <section class="motionListFilter content" id="motionListSorter" aria-labelledby="motionListSorterTitle">
        <?php
        $tags = ConsultationSettingsTag::getMostPopularTags($imotions);
        ?>
        <div>
            <div class="tagList">
                <a href="#" class="btn btn-info btn-xs" data-filter="*"><?= Yii::t('con', 'discuss_filter_all') ?></a>
                <?php
                foreach ($tags as $tag) {
                    $btn = 'btn-default';
                    echo '<a href="#" data-filter=".tag' . $tag['id'] . '" class="btn ' . $btn . ' btn-xs tag' . $tag['id'] . '">';
                    echo Html::encode($tag['title']) . ' <span class="num">(' . $tag['num'] . ')</span></a>';
                }
                ?>
            </div>
            <div class="searchBar clearfix">
                <div class="btn-group btn-group-sm pull-right motionSort" role="group"
                     aria-label="<?= Html::encode(Yii::t('con', 'discuss_sort_aria')) ?>">
                    <?php
                    if ($showPrefix) {
                        ?>
                        <button type="button" class="btn btn-default" data-sort="titlePrefix" data-order="asc">
                            <?= Yii::t('con', 'discuss_sort_prefix') ?>
                        </button>
                        <?php
                    }
                    ?>
                    <button type="button" class="btn btn-default" data-sort="title" data-order="asc">
                        <?= Yii::t('con', 'discuss_sort_title') ?>
                    </button>
                    <button type="button" class="btn btn-default active" data-sort="created" data-order="desc">
                        <?= Yii::t('con', 'discuss_sort_newest') ?>
                    </button>
                    <button type="button" class="btn btn-default" data-sort="created" data-order="asc">
                        <?= Yii::t('con', 'discuss_sort_oldest') ?>
                    </button>
                    <button type="button" class="btn btn-default" data-sort="amendments" data-order="desc"
                            title="<?= HTMLTools::encodeTranslationForAttribute(Yii::t('con', 'discuss_sort_amend')) ?>">
                        <span class="glyphicon glyphicon-flash" role="img" aria-label="<?= HTMLTools::encodeTranslationForAttribute(Yii::t('con', 'discuss_sort_amend')) ?>"></span>
                    </button>
                    <button type="button" class="btn btn-default" data-sort="comments" data-order="desc"
                            title="<?= HTMLTools::encodeTranslationForAttribute(Yii::t('con', 'discuss_sort_comment')) ?>">
                        <span class="glyphicon glyphicon-comment" role="img" aria-label="<?= HTMLTools::encodeTranslationForAttribute(Yii::t('con', 'discuss_sort_comment')) ?>"></span>
                    </button>
                </div>
            </div>
        </div>

        <div class="motionListFiltered">
            <?php
            echo '<ul class="motionList motionListFilterTags">';
            foreach ($imotions as $imotion) {
                $status = $imotion->getFormattedStatus();

                $cssClasses   = ['sortitem', 'motion'];
                if (is_a($imotion, Motion::class)) {
                    $cssClasses[] = 'motionRow' . $imotion->id;
                }
                if (is_a($imotion, Amendment::class)) {
                    $cssClasses[] = 'amendmentRow' . $imotion->id;
                }
                foreach ($imotion->getPublicTopicTags() as $tag) {
                    $cssClasses[] = 'tag' . $tag->id;
                }

                $commentCount   = $imotion->getNumOfAllVisibleComments(false);
                $amendmentCount = count($imotion->getVisibleAmendments(false));

                echo '<li class="' . implode(' ', $cssClasses) . '" ' .
                     'data-created="' . $imotion->getTimestamp() . '" ' .
                     'data-title="' . Html::encode($imotion->title) . '" ' .
                     'data-title-prefix="' . Html::encode($imotion->getFormattedTitlePrefix(\app\models\layoutHooks\Layout::CONTEXT_MOTION_LIST)) . '" ' .
                     'data-num-comments="' . $commentCount . '" ' .
                     'data-num-amendments="' . $amendmentCount . '">';
                echo '<p class="stats">';

                if ($amendmentCount > 0) {
                    echo '<span class="amendments"><span class="glyphicon glyphicon-flash"></span> ' . $amendmentCount . '</span>';
                }
                if ($commentCount > 0) {
                    echo '<span class="comments"><span class="glyphicon glyphicon-comment"></span> ' . $commentCount . '</span>';
                }
                echo '</p>' . "\n";
                echo '<p class="title">' . "\n";

                if (is_a($imotion, Motion::class)) {
                    $motionUrl = UrlHelper::createMotionUrl($imotion);
                    $className = 'motionLink' . $imotion->id;
                } else {
                    /** @var Amendment $motionUrl */
                    $motionUrl = UrlHelper::createAmendmentUrl($imotion);
                    $className = 'amendmentLink' . $imotion->id;
                }
                echo '<a href="' . Html::encode($motionUrl) . '" class="' . $className . '">';

                echo ' <span class="motionTitle">' . Html::encode($imotion->getTitleWithPrefix()) . '</span>';

                echo '</a>';
                echo "</p>\n";
                echo '<p class="info">';
                echo Html::encode($imotion->getInitiatorsStr()) . ', ';
                echo Tools::formatMysqlDate($imotion->dateCreation);
                echo '</p>';
                $abstract = null;
                $abstractSection = null;
                foreach ($imotion->getSortedSections(true) as $section) {
                    if ($section->getSettings()->type === \app\models\sectionTypes\ISectionType::TYPE_TEXT_SIMPLE &&
                        $section->getSettings()->maxLen !== 0) {
                        $abstract = \app\components\HTMLTools::toPlainText($section->getData(), true);
                        $abstractSection = $section;
                    }
                }
                if ($abstract) {
                    $langAttr = ($abstractSection && $abstractSection->needsLanguageLabel())
                        ? ' lang="' . Html::encode((string) $abstractSection->getDisplayLanguage()) . '"' : '';
                    echo '<blockquote class="abstract"' . $langAttr . '>' . Html::encode($abstract) . '</blockquote>';
                }
                echo '</li>';
            }
            echo '</ul>';

            ?>
        </div>
    </section>
</section>
