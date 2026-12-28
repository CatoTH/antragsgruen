<?php

namespace app\plugins\motionslides\controllers;

use app\controllers\Base;
use app\models\exceptions\{Access, NotFound};
use app\models\settings\Privileges;
use app\models\db\{Consultation, ConsultationText, IMotion, User};

class PageController extends Base
{
    private function findIMotionByPrefix(Consultation $consultation, string $prefix): ?IMotion
    {
        foreach ($consultation->motions as $motion) {
            if ($prefix === $motion->getFormattedTitlePrefix()) {
                return $motion;
            }

            foreach ($motion->amendments as $amendment) {
                if ($prefix === $motion->getFormattedTitlePrefix() . ': ' . $amendment->getFormattedTitlePrefix()) {
                    return $amendment;
                }
            }
        }
        return null;
    }

    public function actionFromImotions(string $pageSlug): void
    {
        $consultation = $this->consultation;
        if (!$consultation) {
            throw new NotFound('Consultation not found');
        }
        $page = ConsultationText::getPageData($this->site, $consultation, $pageSlug);
        if (!User::havePrivilege($consultation, Privileges::PRIVILEGE_CONTENT_EDIT, null)) {
            throw new Access('No permissions to edit this page');
        }

        $motionPrefixes = explode(",", $this->getPostValue('imotions'));
        $errors = [];
        $imotions = [];
        foreach ($motionPrefixes as $motionPrefix) {
            $motionPrefix = trim($motionPrefix);
            if ($motionPrefix === '') {
                $errors[] = 'Empty motion prefix given';
                continue;
            }
            $imotion = $this->findIMotionByPrefix($consultation, $motionPrefix);
            if (!$imotion) {
                $errors[] = 'Prefix not found: ' . $motionPrefix;
                continue;
            }

            $imotions[] = $imotion;
        }

        if (count($errors) > 0) {
            $this->getHttpSession()->setFlash('error', implode("\n", $errors));
        } elseif (count($imotions) > 0) {
            $this->getHttpSession()->setFlash('success', 'Success.');

            $html = $this->renderPartial(
                '@app/plugins/motionslides/views/imotion-page', ['imotions' => $imotions]
            );

            $page->text = $html;
            $page->save();
        }

        $this->redirect($page->getUrl());
    }
}
