
<?php
const THIS_PAGE = 'collection_items';
const IS_AJAX = true;
require_once dirname(__FILE__, 3) . '/includes/admin_config.php';
User::getInstance()->hasPermissionAjax('collection_moderation');
require_once DirPath::get('core').'collection_items_core.php';