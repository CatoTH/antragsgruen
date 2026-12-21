<?php

/** @var \Codeception\Scenario $scenario */
use app\models\db\Motion;
use app\models\mergeAmendments\Init;
use Tests\Support\AcceptanceTester;

$I = new AcceptanceTester($scenario);
$I->populateDBData1();

$I->wantTo('see malicious markup removed from a public merging draft');
/** @var Motion $motion */
$motion = Motion::findOne(2);
$draft = Init::fromInitForm($motion, [], [])->draftData;
$draft->public = true;
foreach ($draft->paragraphs as $paragraph) {
    $paragraph->text .= '<p>Draft text<img src="x" onerror="document.body.classList.add(\'xssExecuted\')"></p>';
}
$draft->save();
$I->gotoConsultationHome()->gotoMotionView(2);
$I->click('.motionDataTable .mergingDraft a');
$I->see('Draft text', '.motionTextFormattings');
$I->wait(0.5);
$I->dontSeeElementInDOM('body.xssExecuted');
$I->dontSeeElementInDOM('img[onerror]');
