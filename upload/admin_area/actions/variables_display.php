<?php
const THIS_PAGE = 'variables_display';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';

require_once DirPath::get('libs') . 'htmlpurifier' . DIRECTORY_SEPARATOR . 'library' . DIRECTORY_SEPARATOR . 'HTMLPurifier.auto.php';
User::getInstance()->hasPermissionOrRedirect('email_template_management');
$email = EmailTemplate::getOneEmail([
    'id_email'             => (int)($_POST['id_email'] ?? 0),
    'get_template_content' => true
]);
if (!$email) {
    e(lang('unknown_email'));
    echo json_encode(['success' => false, 'msg' => getTemplateMsg()]);
    exit;
}
$variables = EmailTemplate::getTesterVariables((array)($_POST['variables'] ?? []));
$preview = [];
if (EmailTemplate::translationsEnabled()) {
    $languages = EmailTemplate::getLanguages();
    $pairs = EmailTemplate::getTranslationPairs($email, $languages);
    $default = array_search('yes', array_column($languages, 'language_default', 'language_id'), true);
    $selected = isset($_POST['id_language'])
        ? filter_var($_POST['id_language'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : (isset($pairs[$default]) ? $default : array_key_first($pairs));
    if (isset($pairs[$selected])) {
        $preview = EmailTemplate::renderTranslation($pairs[$selected][0], $pairs[$selected][1], $variables);
    }
    assign('languages', $languages);
    assign('pairs', $pairs);
    assign('selected_language', $selected);
} else {
    $preview = EmailTemplate::renderTranslation(
        ['title' => $email['title'] ?? '', 'content' => trim(stripcslashes($email['content'] ?? ''))],
        ['content' => trim(stripcslashes($email['template_content'] ?? ''))],
        $variables
    );
}
if ($preview) {
    $preview['content'] = EmailTemplate::purify($preview['content']);
}
assign('preview', $preview);
if (!empty($_POST['preview_only'])) {
    if (!$preview) {
        e(lang('email_translation_unavailable'));
    }
    echo templateWithMsgJson('blocks/email_tester_preview.html');
    exit;
}

assign('global_vars', EmailTemplate::getGlobalVariables(true));
assign('content_vars', EmailTemplate::getVariablesFromEmail($email['id_email']));
echo templateWithMsgJson('blocks/email_edit_variable.html');
