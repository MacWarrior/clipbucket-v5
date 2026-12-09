<?php

require 'includes/config.inc.php';

if ( config('videosSection') != 'yes') {
    redirect_to(User::getInstance()->getDefaultHomepageFromUserLevel());
}

$vkey = $_GET['v'] ?? false;

if(is_numeric($vkey)){
    $search = 'videoid';
} else {
    $search = 'videokey';
}

$vdo = Video::getInstance()->getOne([$search => $vkey]);
if (!empty($vdo) && (($vdo['broadcast'] == 'public' || $vdo['active'] == 'yes') && !User::getInstance()->hasPermission('view_video') )) {
    SessionMessageHandler::add_message(lang('video_not_exist_or_cant_access'), 'w', cblink(['name' => 'signin']));
}
if( !video_playable($vdo) ) {
    addErrorHandlerMessagesToSessionMessageHandler('all', User::getInstance()->getDefaultHomepageFromUserLevel());
}
$ids_to_check_progress=[];
if (in_array($vdo['status'], ['Processing', 'Waiting'])) {
    $ids_to_check_progress[] = $vdo['videoid'];
}
assign('ids_to_check_progress', json_encode($ids_to_check_progress));
$assign_arry['vdo'] = $vdo;

$is_playlist = false;
if( config('playlistsSection') == 'yes' ){
    $playlist_id = (int)$_GET['play_list'];
    if( !empty($playlist_id) ){
        $playlist = Playlist::getInstance()->getAll([
            'first_only'  => true,
            'playlist_id' => $playlist_id
        ]);
        $assign_arry['playlist'] = $playlist;

        $playlist_items = CBvideo::getInstance()->get_playlist_items($playlist_id, 'playlist_items.date_added DESC');
        $assign_arry['playlist_items'] = $playlist_items;

        $is_playlist = true;
    }
}

if( config('collectionsSection') == 'yes' && User::getInstance()->hasPermission('allow_create_collection') ){
    $params = [];
    $params['type'] = 'videos';

    if (!User::getInstance()->hasAdminAccess()) {
        $params['userid'] = user_id();
    }
    $collections = Collection::getInstance()->getAllIndent($params) ? : [];
    assign('collections', $collections);
    assign('item_id', $vdo['videoid']);
}

if( config('video_download') == 1 && CbVideo::getInstance()->downloadable($vdo) ){
    assign('video_download', true);
    assign('video_download_links', Video::getInstance($vdo['videoid'])->getQualityLinks('download'));
} else {
    assign('video_download', false);
}

if( !$is_playlist ){
    $videoid = $vdo['videoid'];
    $param = ['title'             => $vdo['title'],
              'tags'              => $vdo['tags'],
              'limit'             => 12,
              'order'             => 'RAND()',
              'status'            => 'Successful'
    ];
    $param_public = [];
    if (config('enable_public_video_page') == 'yes' ) {
        $param_public['public'] = ($public ?? false);
    }
    $param = array_merge($param_public, $param);
    $related_videos = Video::getInstance()->getAll($param);
    if ($related_videos) {
        $related_videos = array_filter($related_videos, function ($video) use ($videoid){
            return $video['videoid'] != $videoid;
        });
    }
    $relMode = '';
    if (!$related_videos) {
        $relMode = 'ono';
        $param = ['limit'             => 12,
                  'order'             => 'date_added DESC',
                  'status'            => 'Successful'
        ];
        $param = array_merge($param_public, $param);
        $related_videos = Video::getInstance()->getAll($param);
        if ($related_videos) {
            $related_videos = array_filter($related_videos, function ($video) use ($videoid) {
                return $video['videoid'] != $videoid;
            });
        }
    }
    $assign_arry['videos'] = $related_videos;
    $assign_arry['relMode'] = $relMode;
}

//Calling Functions When Video Is going to play
call_watch_video_function($vdo);
subtitle(ucfirst($vdo['title']));

$ids_to_check_progress=[];
if (in_array($vdo['status'], ['Processing', 'Waiting'])) {
    $ids_to_check_progress[] = $vdo['videoid'];
}
assign('ids_to_check_progress', json_encode($ids_to_check_progress));

# assigning all variables
array_val_assign($assign_arry);
assign('anonymous_id', userquery::getInstance()->get_anonymous_user());
//link edit
assign('link_edit_bo', DirPath::getUrl('admin_area') . 'edit_video.php?video=' . $vdo['videoid']);
assign('link_edit_fo',  DirPath::getUrl('root') . 'edit_video.php?vid=' . $vdo['videoid']);

$min_suffixe = System::isInDev() ? '' : '.min';
ClipBucket::getInstance()->addJS([
    'tag-it' . $min_suffixe . '.js'                               => 'admin'
    ,'pages/watch_video/watch_video' . $min_suffixe . '.js'       => 'admin'
    ,'init_readonly_tag/init_readonly_tag' . $min_suffixe . '.js' => 'admin'
]);
ClipBucket::getInstance()->addCSS([
    'jquery.tagit' . $min_suffixe . '.css'      => 'admin'
    ,'tagit.ui-zendesk' . $min_suffixe . '.css' => 'admin'
    ,'readonly_tag' . $min_suffixe . '.css'     => 'admin'
]);

if (THIS_PAGE === 'watch_video' && ClipBucket::getInstance()->template === 'cb_28') {
    ClipBucket::getInstance()->addCSS([
        'watch-video-theater' . $min_suffixe . '.css' => 'admin'
    ]);
}

if( config('enable_comments_video') == 'yes' ) {
    ClipBucket::getInstance()->addJS(['pages/add_comment/add_comment' . $min_suffixe . '.js' => 'admin']);

    if (config('enable_visual_editor_comments') == 'yes') {
        ClipBucket::getInstance()->addJS(['toastui/toastui-editor-all' . $min_suffixe . '.js' => 'libs']);
        ClipBucket::getInstance()->addCSS(['toastui/toastui-editor' . $min_suffixe . '.css' => 'libs']);

        $filepath = DirPath::get('libs') . 'toastui' . DIRECTORY_SEPARATOR . 'toastui-editor-' . config('default_theme') . $min_suffixe . '.css';
        if (config('default_theme') != '' && file_exists($filepath)) {
            ClipBucket::getInstance()->addCSS([
                'toastui/toastui-editor-' . config('default_theme') . $min_suffixe . '.css' => 'libs'
            ]);
        }

        $filepath = DirPath::get('libs') . 'toastui' . DIRECTORY_SEPARATOR . 'i18n' . DIRECTORY_SEPARATOR . strtolower(Language::getInstance()->getLang()) . $min_suffixe . '.js';
        if (file_exists($filepath)) {
            ClipBucket::getInstance()->addJS([
                'pages/add_comment/add_comment' . $min_suffixe . '.js'                                  => 'admin',
                'toastui/i18n/' . strtolower(Language::getInstance()->getLang()) . $min_suffixe . '.js' => 'libs'
            ]);
            Comments::initVisualComments();
        }
    }
}

assign('is_favorite', Video::isFavorite($vdo['videoid']));

if (config('enable_video_categories')!='no') {
    $category_links = [];
    foreach (json_decode($vdo['category_list'],true) as $video_category) {
        $category_links[] = '<a href="' . cblink(['name' => 'category', 'data' => ['category_id' => $video_category['id'], 'category_name' => $video_category['name']], 'type' => 'video']) . '">' . display_clean($video_category['name']) . '</a>';
    }
    assign('category_links', implode(',', $category_links));
}

template_files('watch_video.html');
display_it();
