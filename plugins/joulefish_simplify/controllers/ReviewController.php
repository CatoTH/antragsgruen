<?php

declare(strict_types=1);

namespace app\plugins\joulefish_simplify\controllers;

use app\models\db\Motion;
use app\plugins\joulefish_simplify\{Module, SectionReviewService, SectionSimplifier};
use Yii;
use yii\web\{Controller, Response};

/**
 * Handles submitter review actions (accept, edit/save, regenerate, discard) for autofilled
 * simplified-language sections on a draft/editable motion before final confirmation.
 */
class ReviewController extends Controller
{
    public function actionHandle(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            Yii::$app->response->statusCode = 405;
            return ['success' => false, 'error' => 'Method Not Allowed'];
        }

        $motionId = (int)Yii::$app->request->post('motionId', 0);
        $sectionId = (int)Yii::$app->request->post('sectionId', 0);
        $action = (string)Yii::$app->request->post('reviewAction', '');

        if ($motionId <= 0 || $sectionId <= 0) {
            Yii::$app->response->statusCode = 400;
            return ['success' => false, 'error' => 'Invalid motionId or sectionId'];
        }

        $motion = Motion::findOne($motionId);
        if (!$motion) {
            Yii::$app->response->statusCode = 404;
            return ['success' => false, 'error' => Yii::t('motion', 'err_not_found')];
        }

        if (!$motion->canEditText()) {
            Yii::$app->response->statusCode = 403;
            return ['success' => false, 'error' => Yii::t('motion', 'err_edit_permission')];
        }

        if ($motion->status === Motion::STATUS_DRAFT) {
            $policy = $motion->getMyMotionType()->getMotionPolicy();
            if (!$policy->checkCurrUserMotion()) {
                Yii::$app->response->statusCode = 403;
                return ['success' => false, 'error' => Yii::t('motion', 'err_create_permission')];
            }
        }

        $service = $this->createReviewService();
        if ($service === null && $action === 'regenerate') {
            return ['success' => false, 'error' => Yii::t('joulefish_simplify', 'review_err_regenerate_failed')];
        }

        if ($service === null) {
            // Even when API endpoint is disabled, accept/edit/discard must still work.
            $dummyClient = new \app\plugins\joulefish_simplify\JoulefishClient('');
            $service = new SectionReviewService(new SectionSimplifier($dummyClient, Module::getSectionTitleConfig()));
        }

        return match ($action) {
            'accept' => $service->acceptSection($motion, $sectionId),
            'save' => $service->updateSection($motion, $sectionId, (string)Yii::$app->request->post('content', '')),
            'discard' => $service->discardSection($motion, $sectionId),
            'regenerate' => $service->regenerateSection($motion, $sectionId),
            default => ['success' => false, 'error' => 'Unknown reviewAction'],
        };
    }

    private function createReviewService(): ?SectionReviewService
    {
        $endpoint = Module::getApiUrl();
        if ($endpoint === '') {
            return null;
        }

        $client = new \app\plugins\joulefish_simplify\JoulefishClient($endpoint, Module::getApiKey());
        return new SectionReviewService(new SectionSimplifier($client, Module::getSectionTitleConfig()));
    }
}
