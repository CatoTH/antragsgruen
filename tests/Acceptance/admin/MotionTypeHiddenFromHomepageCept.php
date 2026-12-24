<?php

/** @var \Codeception\Scenario $scenario */
use Tests\Support\AcceptanceTester;

$I = new AcceptanceTester($scenario);
$I->populateDBData1();

$I->wantTo('see the motions of the motion type on the home page');
$I->gotoConsultationHome();
$I->seeElement('.motionLink2');
$I->seeElement('.motionLink3');

$I->wantTo('hide the motion type from the home page');
$I->loginAndGotoStdAdminPage();
$I->click('.motionType1');
$I->dontSeeCheckboxIsChecked('#typeHiddenFromHomepage');
$I->checkOption('#typeHiddenFromHomepage');
$I->submitForm('.adminTypeForm', [], 'save');
$I->seeCheckboxIsChecked('#typeHiddenFromHomepage');

$I->wantTo('confirm the motions are not listed anymore, but still accessible');
$I->gotoConsultationHome();
$I->dontSeeElement('.motionLink2');
$I->dontSeeElement('.motionLink3');
$I->amOnPage(Yii::$app->getUrlManager()->createUrl(['consultation/motions', 'subdomain' => 'stdparteitag', 'consultationPath' => 'std-parteitag']));
$I->see(mb_strtoupper('Anträge'), 'h1');
$I->dontSeeElement('.motionLink2');
$I->gotoMotion();
$I->see('O’zapft is!', 'h1');

$I->wantTo('show the motion type on the home page again');
$I->gotoStdAdminPage();
$I->click('.motionType1');
$I->uncheckOption('#typeHiddenFromHomepage');
$I->submitForm('.adminTypeForm', [], 'save');
$I->gotoConsultationHome();
$I->seeElement('.motionLink2');
