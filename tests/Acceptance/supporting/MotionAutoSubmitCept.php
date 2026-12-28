<?php

/** @var \Codeception\Scenario $scenario */
use Tests\_pages\MotionPage;
use Tests\Support\AcceptanceTester;

$I = new AcceptanceTester($scenario);
$I->populateDBData1();

$motionUrl = MotionPage::getPageUrl($I, [
    'subdomain'        => 'supporter',
    'consultationPath' => 'supporter',
    'motionSlug'       => 116,
]);

$I->wantTo('enable automatic submission once enough supporters are reached');
$I->loginAndGotoStdAdminPage('supporter', 'supporter')->gotoMotionTypes(10);
$I->seeElement('#typeAutoSubmitOnSupportersReached');
$I->dontSeeCheckboxIsChecked('#typeAutoSubmitOnSupportersReached');
$I->checkOption('#typeAutoSubmitOnSupportersReached');
$I->submitForm('.adminTypeForm', [], 'save');
$I->seeCheckboxIsChecked('#typeAutoSubmitOnSupportersReached');
$I->logout();


$I->wantTo('see the hint about the automatic submission');
$I->loginAsStdUser();
$I->amOnPage($motionUrl);
$I->see('Dieser Antrag ist noch nicht eingereicht.');
$I->see('Der Antrag wird automatisch eingereicht, sobald die nötige Zahl an Unterstützer*innen erreicht ist.');


$I->wantTo('support the motion, which submits it automatically');
$I->fillField('input[name=motionSupportName]', 'My name');
$I->fillField('input[name=motionSupportOrga]', 'My organisation');
$I->submitForm('.motionSupportForm', [], 'motionSupport');
$I->see('Du unterstützt diesen Antrag nun.');
$I->see('Eingereicht (ungeprüft)', '.motionData');
$I->dontSee('Dieser Antrag ist noch nicht eingereicht.');
$I->dontSeeElement('.motionSupportFinishForm');
$I->logout();


$I->wantTo('check that the initiator does not need to submit it anymore');
$I->loginAsStdAdmin();
$I->amOnPage($motionUrl);
$I->see('Eingereicht (ungeprüft)', '.motionData');
$I->dontSeeElement('.motionSupportFinishForm');

$I->wantTo('check that the submission is logged without a user');
$I->click('#sidebar .adminEdit a');
$I->click('.sidebarActions .activity');
$I->see('Ein*e Benutzer*in hat den Antrag final eingereicht');
