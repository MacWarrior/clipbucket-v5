<?php
const THIS_PAGE = 'collection_items';
const IS_AJAX = true;
require_once dirname(__FILE__, 2) . '/includes/config.inc.php';
User::getInstance()->hasPermissionAjax('allow_create_collection');
require_once DirPath::get('core').'collection_items_core.php';