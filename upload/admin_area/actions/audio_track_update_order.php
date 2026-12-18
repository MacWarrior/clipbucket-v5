<?php
const THIS_PAGE = 'audio_track_update_order';
const IS_AJAX = true;

require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
User::getInstance()->hasPermissionAjax('edit_video');
require_once DirPath::get('core') .'audio_track_update_order_core.php';