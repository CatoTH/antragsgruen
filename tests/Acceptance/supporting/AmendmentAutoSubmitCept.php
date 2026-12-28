<?php

/** @var \Codeception\Scenario $scenario */
use app\models\db\IMotion;
use Tests\_pages\AmendmentPage;
use Tests\_pages\MotionPage;
use Tests\Support\AcceptanceTester;

$I = new AcceptanceTester($scenario);
$I->populateDBData1();

$amendmentUrl = AmendmentPage::getPageUrl($I, [
    'subdomain'        => 'supporter',
    'consultationPath' => 'supporter',
    'motionSlug'       => 116,
    'amendmentId'      => AcceptanceTester::FIRST_FREE_AMENDMENT_ID,
]);

$I->wantTo('publish the motion and enable automatic submission');
$I->gotoConsultationHome(false, 'supporter', 'supporter');
$I->loginAsStdAdmin();
$I->openPage(MotionPage::class, [
    'subdomain'        => 'supporter',
    'consultationPath' => 'supporter',
    'motionSlug'       => 116,
]);
$I->click('#sidebar .adminEdit a');
$I->selectOption('#motionStatus', IMotion::STATUS_SUBMITTED_SCREENED);
$I->submitForm('#motionUpdateForm', [], 'save');

$I->gotoStdAdminPage('supporter', 'supporter')->gotoMotionTypes(10);
$I->submitForm('#policyFixForm', [], 'supportCollPolicyFix');
$I->checkOption('#typeAutoSubmitOnSupportersReached');
$I->checkOption('#typeHasOrga');
$I->submitForm('.adminTypeForm', [], 'save');
$I->seeCheckboxIsChecked('#typeAutoSubmitOnSupportersReached');
$I->logout();


$I->wantTo('create an amendment and see the hint about the automatic submission');
$I->loginAsStdUser();
$I->openPage(MotionPage::class, [
    'subdomain'        => 'supporter',
    'consultationPath' => 'supporter',
    'motionSlug'       => 116,
]);
$I->click('#sidebar .amendmentCreate a');
$I->wait(1);
$I->fillField('#sections_30', 'New title');
$I->wait(0.2);
$I->submitForm('#amendmentEditForm', [], 'save');
$I->submitForm('#amendmentConfirmForm', [], 'confirm');
$I->see('benötigt dieser mindestens 1 Unterstützer*innen.');
$I->see('Der Änderungsantrag wird automatisch eingereicht, sobald die nötige Zahl an Unterstützer*innen erreicht ist.', '.autoSubmitHint');

$I->amOnPage($amendmentUrl);
$I->see('Dieser Änderungsantrag ist noch nicht eingereicht.');
$I->see('Der Änderungsantrag wird automatisch eingereicht, sobald die nötige Zahl an Unterstützer*innen erreicht ist.');
$I->logout();


$I->wantTo('support the amendment, which submits it automatically');
$I->loginAsStdAdmin();
$I->amOnPage($amendmentUrl);
$I->fillField('input[name=motionSupportName]', 'My name');
$I->fillField('input[name=motionSupportOrga]', 'My organisation');
$I->submitForm('.motionSupportForm', [], 'motionSupport');
$I->see('Du unterstützt diesen Änderungsantrag nun.');
$I->see('Eingereicht (ungeprüft)', '.motionData');
$I->dontSee('Dieser Änderungsantrag ist noch nicht eingereicht.');
$I->logout();


$I->wantTo('check that the initiator does not need to submit it anymore');
$I->loginAsStdUser();
$I->amOnPage($amendmentUrl);
$I->see('Eingereicht (ungeprüft)', '.motionData');
$I->dontSeeElement('.amendmentSupportFinishForm');
