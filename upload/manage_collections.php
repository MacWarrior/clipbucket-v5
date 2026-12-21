<?php
const THIS_PAGE = 'manage_collections';
const PARENT_PAGE = 'collections';
require 'includes/config.inc.php';

User::getInstance()->isUserConnectedOrRedirect();

if( !isSectionEnabled('collections') || (!isSectionEnabled('videos') && !isSectionEnabled('photos')) ){
    redirect_to(cblink(['name' => 'my_account']));
}

$udetails = userquery::getInstance()->get_user_details(User::getInstance()->getCurrentUserID());
assign('user', $udetails);
$order = 'collection_items.date_added DESC';

$mode = $_GET['mode'];
$collection_id = mysql_clean($_GET['cid']);

assign('mode', $mode);
$page = mysql_clean($_GET['page']);
$get_limit = create_query_limit($page, config('collection_per_page'));

switch ($mode) {
    case 'manage':
    default:
        if( !User::getInstance()->hasPermission('allow_create_collection') ){
            redirect_to(cblink(['name' => 'my_account']));
        }
        if (isset($_GET['delete_collection'])) {
            $collection_id = $_GET['delete_collection'];
            Collections::getInstance()->delete_collection($collection_id);
        }

        if ($_POST['delete_selected'] && is_array($_POST['check_col'])) {
            $count = count($_POST['check_col']);
            for ($i = 0; $i < $count; $i++) {
                Collections::getInstance()->delete_collection($_POST['check_col'][$i]);
            }
            errorhandler::getInstance()->flush();
            e(lang('selected_collects_del'), 'm');
        }
        $collectArray = [
            'userid'  => User::getInstance()->getCurrentUserID(),
            'limit' => $get_limit,
            'allow_children'=>true
        ];
        $usr_collections = Collection::getInstance()->getAll($collectArray);

        assign('usr_collects', $usr_collections);

        $collectArray['count'] = true;
        $total_rows = Collection::getInstance()->getAll($collectArray);
        $total_pages = count_pages($total_rows, config('collection_per_page'));

        //Pagination
        pages::getInstance()->paginate($total_pages, $page);
        subtitle(lang('manage_x', strtolower(lang('collections'))));
        break;

    case 'add_new':
        if( !User::getInstance()->hasPermission('allow_create_collection') ){
            redirect_to(cblink(['name' => 'my_account']));
        }
        $back_url = (!empty($_GET['parent_id']) && is_numeric($_GET['parent_id']) ?  Collections::getInstance()->collection_links((int)$_GET['parent_id'],'view') : (DirPath::getUrl('root').'manage_collections.php'));
        assign('back_url', $back_url);
        $params = [];
        if (!empty($_GET['type']) && Collection::getInstance()->isValidType($_GET['type'])) {
            $params['type'] = $_GET['type'];
        }

        if (!empty($_GET['parent_id'])) {
            $parent_collection = Collection::getInstance()->getOne(['collection_id' => $_GET['parent_id']]);
            $params['collection_id_parent'] = $parent_collection['collection_id'];
            $params['type'] = $parent_collection['type'];
        }
        $reqFields = Collections::getInstance()->load_required_fields($params);
        $otherFields = Collections::getInstance()->load_other_fields($params);

        assign('fields', $reqFields);
        assign('other_fields', $otherFields);

        if (!empty($_POST)) {
            $new_collection_id = Collections::getInstance()->create_collection($_POST);
            if (!error()) {
                $url = DirPath::getUrl('root') . 'manage_collections.php';
                if ((!empty($_GET['parent_id']) && is_numeric($_GET['parent_id'])) || $_GET['from'] == 'collections') {
                    $url = Collections::getInstance()->collection_links((int)$new_collection_id,'view');
                }
                SessionMessageHandler::add_message(lang('collect_added_msg'), 'm', $url);
            }
        }
        break;

    case 'edit':
    case 'edit_collection':
    case 'edit_collect':
        if( !User::getInstance()->hasPermission('allow_create_collection') ){
            redirect_to(cblink(['name' => 'my_account']));
        }

        $collection = Collection::getInstance()->getOne([
            'collection_id'         => $collection_id,
            'hide_empty_collection' => 'no'
        ]);
        if (empty($collection)) {
            SessionMessageHandler::add_message(lang('collection_not_exist'), 'e', DirPath::getUrl('root') . 'manage_collections.php');
            break;
        }
        if (!Collections::getInstance()->is_collection_owner($collection, User::getInstance()->getCurrentUserID()) && !User::getInstance()->hasAdminAccess()) {
            SessionMessageHandler::add_message(lang('cant_edit_collection'), 'e', DirPath::getUrl('root') . 'manage_collections.php');
            break;
        }

        if (isset($_POST['update_collection'])) {
            $_POST['collection_id'] = $collection['collection_id'];
            Collections::getInstance()->update_collection($_POST);
            if (isset($_POST['default_thumb'])) {
                Collection::getInstance()->setDefautThumb($_POST['default_thumb'], $collection_id);
            }
        }

        $collection = Collection::getInstance()->getOne(['collection_id' => $collection_id, 'hide_empty_collection' => 'no']);
        if (empty($collection)) {
            SessionMessageHandler::add_message(lang('collection_not_exist'), 'e', DirPath::getUrl('root') . 'manage_collections.php');
        }
        foreach (['poster', 'backdrop'] as $image_type) {
            if (!CollectionThumbs::isTypeAllowed($collection, $image_type)) {
                continue;
            }
            if (isset($_POST['update_collection']) && !error()) {
                try {
                    if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '227')) {
                        $files = $_FILES['collection_' . $image_type] ?? [];
                        if (!empty($files['name']) && is_array($files['name'])) {
                            foreach ($files['name'] as $key => $name) {
                                if (($files['error'][$key] ?? UPLOAD_ERR_NO_FILE) == UPLOAD_ERR_NO_FILE) {
                                    continue;
                                }
                                if (!is_uploaded_file($files['tmp_name'][$key] ?? '')) {
                                    e(lang('error_uploading_thumb'));
                                    continue;
                                }
                                $image_id = CollectionThumbs::importImage($collection, [
                                    'name'     => $name,
                                    'tmp_name' => $files['tmp_name'][$key],
                                    'error'    => $files['error'][$key]
                                ], $image_type);
                                if ($image_id && !CollectionThumbs::getDefaultImageId((int)$collection_id, $image_type)) {
                                    CollectionThumbs::setDefaultImage((int)$collection_id, $image_id, $image_type);
                                }
                            }
                        }
                        if (isset($_POST['default_' . $image_type])) {
                            $default_image = filter_var($_POST['default_' . $image_type], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                            if (!$default_image) {
                                throw new Exception(lang('technical_error'));
                            }
                            CollectionThumbs::setDefaultImage((int)$collection_id, $default_image, $image_type);
                        }
                    } else {
                        if (isset($_POST['default_' . $image_type]) || !empty($_FILES['collection_' . $image_type]['name'][0])) {
                            e(lang('cant_perform_action_until_app_fully_updated'));
                        }
                    }
                } catch (Exception $exception) {
                    e($exception->getMessage());
                }
            }
            $collection['default_' . $image_type] = CollectionThumbs::getDefaultImageId((int)$collection_id, $image_type);
            assign('collection_' . $image_type . 's', CollectionThumbs::getAll([
                'collection_id' => $collection_id,
                'type'          => $image_type
            ]));
        }

        $items = Collection::getInstance()->getItemRecursivly(['collection_id' => $collection['collection_id']]);
        if ($collection['type'] == 'videos') {
            foreach ($items as &$item) {
                $item['id'] = $item['videoid'];
            }
        } else {
            foreach ($items as &$item) {
                $item['id'] = $item['photo_id'];
            }
        }
        assign('items', $items);

        $reqFields = Collections::getInstance()->load_required_fields($collection);
        $otherFields = Collections::getInstance()->load_other_fields($collection);

        assign('fields', $reqFields);
        assign('other_fields', $otherFields);
        assign('c', $collection);
        assign('custom_thumb', CollectionThumbs::getThumbFile($collection['collection_id']));
        subtitle(lang('edit_collection'));
        break;

    case 'collection_items':
    case 'items':
    case 'manage_items':
        if (!User::getInstance()->hasPermission('allow_create_collection')) {
            redirect_to(cblink(['name' => 'my_account']));
        }

        $type = $_GET['type'];
        switch ($type) {
            default:
            case 'videos':
                $type = 'videos';
                if (isset($_POST['delete_selected'])) {
                    $count = count($_POST['check_item']);
                    for ($i = 0; $i < $count; $i++) {
                        Collection::removeItemFromCollection($collection_id, $_POST['check_item'][$i], $type);
                    }
                    errorhandler::getInstance()->flush();
                    e(lang('collect_item_removed', $type), 'm');

                }
                break;

            case 'photos':
                if (isset($_POST['delete_selected'])) {
                    $count = count($_POST['check_item']);
                    for ($i = 0; $i < $count; $i++) {
                        Collection::removeItemFromCollection($collection_id, $_POST['check_item'][$i], $type);
                        CBPhotos::getInstance()->make_photo_orphan($collection_id, $_POST['check_item'][$i]);
                    }
                    errorhandler::getInstance()->flush();
                    e(lang('collect_item_removed', $type), 'm');
                }
                break;
        }

        assign('type', $type);
        $get_limit = create_query_limit($page, config('collection_items_page'));

        $params = [
            'collection_id' => $collection_id,
            'with_items'    => true,
            'limit'         => $get_limit
        ];
        $objs = Collection::getInstance()->getOne($params);

        if ($objs['total_objects'] < config('collection_items_page') && $page == 1) {
            $total_rows = $objs['total_objects'];
        } else {
            unset($params['limit']);
            unset($params['with_items']);
            $total_rows = Collection::getInstance()->getOne($params)['total_objects'];
        }

        //Pagination
        $total_pages = count_pages($total_rows, COLLIP);
        pages::getInstance()->paginate($total_pages, $page);
        $collection = Collection::getInstance()->getOne(['collection_id' => $collection_id]);

        assign('c', $collection);
        assign('objs', $objs);

        subtitle(lang('manage_collection_items'));
        break;

    case 'favorite':
    case 'favorites':
    case 'fav':
        if( !User::getInstance()->hasPermission('view_collections') ){
            redirect_to(cblink(['name' => 'my_account']));
        }

        if (isset($_GET['remove_fav_collection'])) {
            $collection_id = mysql_clean($_GET['remove_fav_collection']);
            Collection::getInstance()->removeFromFavorites($collection_id);
        }

        if (isset($_POST['remove_selected_favs']) && is_array($_POST['check_col'])) {
            $total = count($_POST['check_col']);
            for ($i = 0; $i < $total; $i++) {
                Collection::getInstance()->removeFromFavorites($_POST['check_col'][$i]);
            }
            errorhandler::getInstance()->flush();
            e(lang('total_fav_collection_removed', $total), 'm');
        }

        $cond = '';
        if (get('query') != '') {
            $cond = ' (collection.collection_name LIKE \'%' . mysql_clean(get('query')) . '%\' OR collection.collection_tags LIKE \'%' . mysql_clean(get('query')) . '%\' )';
        }

        $col_arr = [
            'limit' => $get_limit,
            'order' => tbl('favorites.date_added DESC'),
            'cond'  => $cond
        ];
        $collections = Collection::getInstance()->getAllFavorites($col_arr);
        assign('collections', $collections);

        $col_arr['count_only'] = true;
        $total_rows = Collection::getInstance()->getAllFavorites($col_arr);
        $total_pages = count_pages($total_rows, COLLPP);

        //Pagination
        pages::getInstance()->paginate($total_pages, $page);
        subtitle(lang('manage_favorite_collections'));
}

$min_suffixe = System::isInDev() ? '' : '.min';
ClipBucket::getInstance()->addJS([
    'tmdb' . $min_suffixe . '.js'                                        => 'global',
    'tag-it' . $min_suffixe . '.js'                                      => 'admin',
    'pages/manage_collections/manage_collections' . $min_suffixe . '.js' => 'admin',
    'init_default_tag/init_default_tag' . $min_suffixe . '.js'           => 'admin',
    'collection_items' . $min_suffixe . '.js'                            => 'global',
    'collection_video_preview' . $min_suffixe . '.js'                    => 'global'
]);
ClipBucket::getInstance()->addCSS([
    'jquery.tagit' . $min_suffixe . '.css'     => 'admin',
    'tagit.ui-zendesk' . $min_suffixe . '.css' => 'admin'
]);
$available_tags = Tags::fill_auto_complete_tags('collection');
assign('available_tags', $available_tags);

template_files('manage_collections.html');
display_it();
