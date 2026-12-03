<?php
const THIS_PAGE = 'admin_email_render';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
require_once DirPath::get('libs') . 'htmlpurifier' . DIRECTORY_SEPARATOR . 'library' . DIRECTORY_SEPARATOR . 'HTMLPurifier.auto.php';
User::getInstance()->hasPermissionOrRedirect('email_template_management');
EmailTemplate::requireTranslations();

$content = $_POST['email_content'] ?? '';
$content_txt = $_POST['email_content_txt'] ?? '';
if (!is_string($content) || !is_string($content_txt)) {
    echo json_encode(['success' => false, 'msg' => lang('technical_error')]);
    exit;
}

$translation = [
    'content' => $content,
    'content_txt' => $content_txt
];
$rendered = EmailTemplate::renderEditor($translation, (int)($_POST['id_email_template'] ?? 0), (int)($_POST['id_language'] ?? 0));
echo json_encode([
    'success' => true,
    'email_render' => EmailTemplate::purify($rendered['content']),
    'email_render_txt' => $rendered['content_txt'],
    'template_is_empty' => $rendered['template_is_empty']
]);
