<?php
const THIS_PAGE = 'admin_email_save';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
require_once DirPath::get('libs') . 'htmlpurifier' . DIRECTORY_SEPARATOR . 'library' . DIRECTORY_SEPARATOR . 'HTMLPurifier.auto.php';
User::getInstance()->hasPermissionOrRedirect('email_template_management');
EmailTemplate::requireTranslations();

$id_email = EmailTemplate::saveTranslatedEmail($_POST);
$success = (bool)$id_email;
$email = $_POST;
if ($success) {
    if (!error()) {
        e(lang('success'), 'm');
    }
    $email = EmailTemplate::getOneEmail(['id_email' => $id_email]);
}
assign('email_templates', EmailTemplate::getAllTemplate([]));
assign('editor_language', (int)($_POST['editor_language'] ?? 0));
assign('languages', EmailTemplate::getEmailEditorTranslations((int)($email['id_email'] ?? 0),
    !$success && is_array($_POST['translations'] ?? null) ? $_POST['translations'] : []));

assign('email', $email);
assign('content_html', $success ? stripcslashes($email['content'] ?? '') : ($email['content'] ?? ''));
assign('global_vars', EmailTemplate::getGlobalVariables());
assign('content_vars', EmailTemplate::getVariablesFromEmail(!empty($email['id_email']) ? $email['id_email'] : 0));
$response = templateWithMsgJson('blocks/email_edit.html', false);
$response['success'] = $success;
$response['email_list'] = EmailTemplate::getTesterEmails();

echo json_encode($response);
