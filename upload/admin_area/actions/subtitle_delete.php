<?php

const THIS_PAGE = 'subtitle_delete';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/config.inc.php';
User::getInstance()->hasPermissionAjax('edit_video');
require_once DirPath::get('core') . 'subtitle_delete_core.php';