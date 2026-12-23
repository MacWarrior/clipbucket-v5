<?php
const THIS_PAGE = 'admin_email_tester_send';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';

User::getInstance()->hasPermissionOrRedirect('email_template_management');
EmailTemplate::requireTranslations();

$success = true;
$id_language = filter_var($_POST['id_language'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id_language) {
    e(lang('email_translation_unavailable'));
    $success = false;
}
if (empty($_POST['id_email'])) {
    e(lang('unknown_email'));
    $success = false;
} else {
    $email = EmailTemplate::getOneEmail(['id_email' => (int)$_POST['id_email']]);
    if (!$email) {
        e(lang('unknown_email'));
        $success = false;
    }
}
if (empty($_POST['email_recipient'])) {
    e(lang('missing_email_recipient'));
    $success = false;
} else {
    if( !Email::isValid($_POST['email_recipient']) ){
        $success = false;
        e(lang('invalid_email_recipient'));
    }
}
if (empty($_POST['recipient'])) {
    e(lang('missing_recipient'));
    $success = false;
}
if (empty($_POST['email_sender'])) {
    if (!empty(config('email_sender_address'))) {
        $_POST['email_sender'] = config('email_sender_address');
    } else {
        e(lang('missing_email_sender'));
        $success = false;
    }
} else {
    if( !Email::isValid($_POST['email_sender']) ){
        $success = false;
        e(lang('invalid_email_sender'));
    }
}
if (empty($_POST['sender'])) {
    if (!empty(config('email_sender_name'))) {
        $_POST['sender'] = config('email_sender_name');
    } else {
        e(lang('missing_sender'));
        $success = false;
    }
}
if ($success) {
    //sendMail
    $success = EmailTemplate::sendMail(
        $email['code'],
        [
            'mail' => $_POST['email_recipient'],
            'name' => $_POST['recipient']
        ],
        EmailTemplate::getTesterVariables((array)($_POST['variables'] ?? [])),
        $_POST['email_sender'],
        $_POST['sender'],
        true,
        $id_language,
        (int)$email['id_email']
    );
}
if ($success === true) {
    e(lang('success'), 'm');
}
echo json_encode([
    'success' => $success,
    'msg'     => getTemplateMsg()
]);
