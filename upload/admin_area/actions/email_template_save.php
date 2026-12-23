<?php
const THIS_PAGE = 'admin_email_template_save';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
require_once DirPath::get('libs') . 'htmlpurifier' . DIRECTORY_SEPARATOR . 'library' . DIRECTORY_SEPARATOR . 'HTMLPurifier.auto.php';
User::getInstance()->hasPermissionOrRedirect('email_template_management');
EmailTemplate::requireTranslations();

$id_email_template = EmailTemplate::saveTranslatedEmailTemplate($_POST);
$success = (bool)$id_email_template;
$template = $_POST;
if ($success) {
    if (!error()) {
        e(lang('success'), 'm');
    }
    $template = EmailTemplate::getOneTemplate(['id_email_template' => $id_email_template]);
}
assign('editor_language', (int)($_POST['editor_language'] ?? 0));
assign('languages', EmailTemplate::getTemplateEditorTranslations((int)($template['id_email_template'] ?? 0),
    !$success && is_array($_POST['translations'] ?? null) ? $_POST['translations'] : []));

assign('template', $template);
assign('content_html', $success ? stripcslashes($email_template['content'] ?? '') : ($email_template['content'] ?? ''));
assign('global_vars', EmailTemplate::getGlobalVariables());
$response = templateWithMsgJson('blocks/email_template_edit.html', false);
$response['success'] = $success;
$response['email_template_list'] = EmailTemplate::getAllTemplate([]);
echo json_encode($response);
