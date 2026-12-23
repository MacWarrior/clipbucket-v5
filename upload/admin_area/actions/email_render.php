<?php
const THIS_PAGE = 'admin_email_render';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
require_once DirPath::get('libs') . 'htmlpurifier' . DIRECTORY_SEPARATOR . 'library' . DIRECTORY_SEPARATOR . 'HTMLPurifier.auto.php';
User::getInstance()->hasPermissionOrRedirect('email_template_management');

echo json_encode(EmailTemplate::getEditorPreviewResponse($_POST, (int)($_POST['id_email_template'] ?? 0)));
