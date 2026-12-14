<?php

use app\models\db\Motion;
use yii\helpers\{Html, Url};

/**
 * @var Motion $motion
 * @var array<int, array<string, mixed>> $items
 */

$hasPendingReview = false;
foreach ($items as $item) {
    if (!empty($item['needsReview'])) {
        $hasPendingReview = true;
        break;
    }
}
?>

<div id="joulefish-review-panel" class="joulefish-review-panel content" style="margin-top: 20px; margin-bottom: 20px;">
    <section class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title" style="margin: 0;">
                <span class="glyphicon glyphicon-edit" aria-hidden="true"></span>
                <?= Html::encode(Yii::t('joulefish_simplify', 'review_heading')) ?>
            </h3>
        </div>
        <div class="panel-body">
            <?php if ($hasPendingReview): ?>
                <div class="alert alert-info" id="joulefish-review-banner">
                    <p style="margin: 0;"><?= Html::encode(Yii::t('joulefish_simplify', 'review_intro_pending')) ?></p>
                </div>
            <?php else: ?>
                <div class="alert alert-info" id="joulefish-review-banner">
                    <p style="margin: 0;"><?= Html::encode(Yii::t('joulefish_simplify', 'review_intro_done')) ?></p>
                </div>
            <?php endif; ?>

            <?php foreach ($items as $item):
                $sectionId = (int)$item['sectionId'];
                $isEmpty = (bool)$item['isEmpty'];
                $needsReview = (bool)$item['needsReview'];
                $isRequired = (bool)$item['required'];
                $badgeClass = $isEmpty ? 'label-default' : ($needsReview ? 'label-warning' : 'label-success');
                $badgeText = $isEmpty
                    ? Yii::t('joulefish_simplify', 'review_status_empty')
                    : ($needsReview
                        ? Yii::t('joulefish_simplify', 'review_status_pending')
                        : Yii::t('joulefish_simplify', 'review_status_accepted'));
            ?>
                <div class="joulefish-review-item well well-sm" data-section-id="<?= $sectionId ?>" style="margin-bottom: 15px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                        <div>
                            <strong><?= Html::encode((string)$item['title']) ?></strong>
                            <?php if ($isRequired): ?>
                                <span class="text-danger" title="<?= Html::encode(Yii::t('base', 'required')) ?>">*</span>
                            <?php endif; ?>
                            <span class="label <?= $badgeClass ?> joulefish-review-badge" style="margin-left: 6px;">
                                <?= Html::encode($badgeText) ?>
                            </span>
                        </div>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button"
                                    class="btn btn-success btn-xs joulefish-btn-accept"
                                    <?= $isEmpty ? 'disabled' : '' ?>>
                                <span class="glyphicon glyphicon-ok" aria-hidden="true"></span>
                                <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_accept')) ?>
                            </button>
                            <button type="button" class="btn btn-default btn-xs joulefish-btn-edit">
                                <span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>
                                <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_edit')) ?>
                            </button>
                            <button type="button" class="btn btn-default btn-xs joulefish-btn-regenerate">
                                <span class="glyphicon glyphicon-refresh" aria-hidden="true"></span>
                                <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_regenerate')) ?>
                            </button>
                            <?php if (!$isRequired): ?>
                                <button type="button"
                                        class="btn btn-danger btn-xs joulefish-btn-discard"
                                        <?= $isEmpty ? 'disabled' : '' ?>>
                                    <span class="glyphicon glyphicon-trash" aria-hidden="true"></span>
                                    <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_discard')) ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="joulefish-review-error alert alert-danger" style="display: none; margin-bottom: 8px;"></div>

                    <div class="joulefish-review-preview" style="background: #fff; padding: 10px; border: 1px solid #ddd; border-radius: 3px;">
                        <?php if ($isEmpty): ?>
                            <em class="text-muted"><?= Html::encode(Yii::t('joulefish_simplify', 'review_empty_placeholder')) ?></em>
                        <?php else: ?>
                            <?= (string)$item['content'] ?>
                        <?php endif; ?>
                    </div>

                    <div class="joulefish-review-editor" style="display: none; margin-top: 8px;">
                        <textarea class="form-control joulefish-review-textarea" rows="6"><?= Html::encode(trim(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], ["\n\n", "\n", "\n", "\n"], (string)$item['content'])))) ?></textarea>
                        <div style="margin-top: 8px;">
                            <button type="button" class="btn btn-primary btn-sm joulefish-btn-save">
                                <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_save')) ?>
                            </button>
                            <button type="button" class="btn btn-default btn-sm joulefish-btn-cancel">
                                <?= Html::encode(Yii::t('joulefish_simplify', 'review_btn_cancel')) ?>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<script>
(function() {
    const panel = document.getElementById('joulefish-review-panel');
    if (!panel) return;

    const confirmForm = document.getElementById('motionConfirmForm');
    if (confirmForm && confirmForm.parentNode) {
        confirmForm.parentNode.insertBefore(panel, confirmForm);
    }

    const endpoint = <?= json_encode(Url::to(['/joulefish_simplify/review/handle'])) ?>;
    const csrfToken = <?= json_encode(Yii::$app->request->csrfToken) ?>;
    const csrfParam = <?= json_encode(Yii::$app->request->csrfParam) ?>;
    const motionId = <?= (int)$motion->id ?>;

    const labels = {
        empty: <?= json_encode(Yii::t('joulefish_simplify', 'review_status_empty')) ?>,
        pending: <?= json_encode(Yii::t('joulefish_simplify', 'review_status_pending')) ?>,
        accepted: <?= json_encode(Yii::t('joulefish_simplify', 'review_status_accepted')) ?>,
        emptyPlaceholder: <?= json_encode(Yii::t('joulefish_simplify', 'review_empty_placeholder')) ?>,
        networkError: <?= json_encode(Yii::t('joulefish_simplify', 'network_error_prefix')) ?>
    };

    function sendAction(item, action, extraParams) {
        const errorBox = item.querySelector('.joulefish-review-error');
        errorBox.style.display = 'none';

        const params = new URLSearchParams({
            motionId: String(motionId),
            sectionId: item.getAttribute('data-section-id'),
            reviewAction: action
        });
        params.append(csrfParam, csrfToken);
        if (extraParams) {
            Object.keys(extraParams).forEach(k => params.append(k, extraParams[k]));
        }

        return fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-Token': csrfToken
            },
            body: params
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                errorBox.textContent = data.error || 'Error';
                errorBox.style.display = 'block';
                return null;
            }
            updateItemUI(item, data);
            return data;
        })
        .catch(err => {
            errorBox.textContent = labels.networkError + ': ' + err.message;
            errorBox.style.display = 'block';
            return null;
        });
    }

    function updateItemUI(item, data) {
        const badge = item.querySelector('.joulefish-review-badge');
        const preview = item.querySelector('.joulefish-review-preview');
        const editor = item.querySelector('.joulefish-review-editor');
        const acceptBtn = item.querySelector('.joulefish-btn-accept');
        const discardBtn = item.querySelector('.joulefish-btn-discard');

        editor.style.display = 'none';
        preview.style.display = 'block';

        if (data.status === 'discarded' || !data.content) {
            badge.className = 'label label-default joulefish-review-badge';
            badge.textContent = labels.empty;
            preview.innerHTML = '<em class="text-muted">' + labels.emptyPlaceholder + '</em>';
            if (acceptBtn) acceptBtn.disabled = true;
            if (discardBtn) discardBtn.disabled = true;
        } else {
            preview.innerHTML = data.content;
            if (acceptBtn) acceptBtn.disabled = false;
            if (discardBtn) discardBtn.disabled = false;

            if (data.status === 'regenerated') {
                badge.className = 'label label-warning joulefish-review-badge';
                badge.textContent = labels.pending;
            } else {
                badge.className = 'label label-success joulefish-review-badge';
                badge.textContent = labels.accepted;
            }
        }
    }

    panel.querySelectorAll('.joulefish-review-item').forEach(item => {
        const preview = item.querySelector('.joulefish-review-preview');
        const editor = item.querySelector('.joulefish-review-editor');
        const textarea = item.querySelector('.joulefish-review-textarea');

        item.querySelector('.joulefish-btn-accept')?.addEventListener('click', () => {
            sendAction(item, 'accept');
        });

        item.querySelector('.joulefish-btn-edit')?.addEventListener('click', () => {
            preview.style.display = 'none';
            editor.style.display = 'block';
            textarea.focus();
        });

        item.querySelector('.joulefish-btn-cancel')?.addEventListener('click', () => {
            editor.style.display = 'none';
            preview.style.display = 'block';
        });

        item.querySelector('.joulefish-btn-save')?.addEventListener('click', () => {
            sendAction(item, 'save', { content: textarea.value });
        });

        item.querySelector('.joulefish-btn-regenerate')?.addEventListener('click', () => {
            sendAction(item, 'regenerate');
        });

        item.querySelector('.joulefish-btn-discard')?.addEventListener('click', () => {
            sendAction(item, 'discard');
        });
    });
})();
</script>
