<?php

/** @var \Codeception\Scenario $scenario */
use app\models\db\{ConsultationMotionType, Motion, MotionSupporter, User};
use Tests\Support\AcceptanceTester;

$I = new AcceptanceTester($scenario);
$I->populateDBData1();

$payload = '<img src="x" class="xssTest">';

/** @var Motion $motion */
$motion = Motion::findOne(2);
$motion->title = $payload;
$motion->save(runValidation: false);

$I->wantTo('see the motion title escaped in the admin amendment editor');
$I->loginAndGotoMotionList()->gotoAmendmentEdit(1);
$I->see($payload, '.motionEditLinkHolder');
$I->dontSeeElementInDOM('img.xssTest');

$I->wantTo('see user names escaped when filtering the user list');
/** @var User $user */
$user = User::findOne(1);
$user->name = $payload . ' Testadmin';
$user->organization = $payload;
$user->save(runValidation: false);

$I->gotoConsultationHome();
$I->gotoStdAdminPage()->gotoUserAdministration();
$I->waitForElement('.userList .user1');
$I->fillField('.usernameFilter input', 'src');
$I->wait(0.3);
$I->see($payload, '.userList .user1 .nameFiltered');
$I->see('src', '.userList .user1 .nameFiltered strong');
$I->dontSeeElementInDOM('img.xssTest');
$I->fillField('.usernameFilter input', '> testadmin');
$I->wait(0.3);
$I->see($payload, '.userList .user1 .additional');
$I->dontSeeElementInDOM('img.xssTest');

$I->wantTo('see the user name escaped in the confirmation dialog when removing a user');
$I->executeJS('document.querySelector(".userList .user1 .btnRemove").click();');
$I->wait(1);
$I->see($payload, '.bootbox');
$I->dontSeeElementInDOM('img.xssTest');
$I->executeJS('$(".bootbox").modal("hide");');
$I->wait(1);

$I->wantTo('see the initiator escaped in the widget for the currently debated motion');
/** @var MotionSupporter $initiator */
$initiator = MotionSupporter::findOne(['motionId' => 2, 'role' => MotionSupporter::ROLE_INITIATOR]);
$initiator->name = $payload;
$initiator->save(runValidation: false);
$motion->onSupportersChanged();

$I->gotoConsultationHome();
$I->waitForElement('.debatedItem .initiators');
$I->see($payload, '.debatedItem .initiators');
$I->dontSeeElementInDOM('img.xssTest');

$I->wantTo('see the initiator escaped on the page of motions collecting supporters');
$page = $I->gotoStdAdminPage('supporter', 'supporter')->gotoAppearance();
$I->checkOption('#collectingPage');
$page->saveForm();

/** @var MotionSupporter $initiator */
$initiator = MotionSupporter::findOne(['motionId' => 116, 'role' => MotionSupporter::ROLE_INITIATOR]);
$initiator->name = $payload;
$initiator->organization = $payload;
$initiator->save(runValidation: false);
Motion::findOne(116)->onSupportersChanged();

$I->gotoConsultationHome(true, 'supporter', 'supporter');
$I->click('#sidebar .collecting a');
$I->see($payload, '.motion116');
$I->dontSeeElementInDOM('img.xssTest');

$I->wantTo('see the motion type title escaped');
/** @var ConsultationMotionType $motionType */
$motionType = ConsultationMotionType::findOne(1);
$motionType->titleSingular = $payload;
$motionType->titlePlural = $payload;
$motionType->save(runValidation: false);

$I->gotoAmendment(true, 2, 1);
$I->see($payload, '.motionDataTable .motionRow th');
$I->dontSeeElementInDOM('img.xssTest');
$I->gotoMotionList();
$I->dontSeeElementInDOM('img.xssTest');
