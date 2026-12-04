<?php
const THIS_PAGE = 'subtitle_delete';
const IS_AJAX = true;
require_once dirname(__FILE__, 2) . '/includes/config.inc.php';
User::getInstance()->hasPermissionAjax('allow_video_upload');
require_once DirPath::get('core') . 'subtitle_delete_core.php';