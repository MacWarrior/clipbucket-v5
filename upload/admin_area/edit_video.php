<?php
const THIS_PAGE = 'edit_video';
require_once dirname(__FILE__, 2) . '/includes/admin_config.php';

User::getInstance()->hasPermissionOrRedirect('video_moderation',true);
pages::getInstance()->page_redir();

if( config('enable_video_remote_play') == 'yes' ){
    new remote_play();
}

$video_id = $_GET['video'];

//Updating Video Details
if (isset($_POST['update'])) {
    CBvideo::getInstance()->update_video();
    if (empty(errorhandler::getInstance()->get_error())) {

        if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '14')) {
            if (!empty($_POST['default_thumb'])) {
                Video::getInstance()->setDefaultPicture($video_id, $_POST['default_thumb'], 'thumbnail');
            }

            if (config('enable_video_poster') == 'yes' && !empty($_POST['default_poster'])) {
                Video::getInstance()->setDefaultPicture($video_id, $_POST['default_poster'], 'poster');
            }

            if (config('enable_video_backdrop') == 'yes' && !empty($_POST['default_backdrop'])) {
                Video::getInstance()->setDefaultPicture($video_id, $_POST['default_backdrop'], 'backdrop');
            }
        }
    }
}


//Performing Video Actions
if ($_GET['mode'] != '') {
    CBvideo::getInstance()->action($_GET['mode'], $video_id);

    //add parameter to display message after redirect
    if ($_GET['mode'] === 'delete') {
        sessionMessageHandler::add_message(lang('class_vdo_del_msg'), 'm',  DirPath::getUrl('admin_area') . 'video_manager.php');
    }
}

$data = Video::getInstance()->getOne(['videoid'=>$video_id]);

/* Generating breadcrumb */
global $breadcrumb;
$breadcrumb[0] = ['title' => lang('videos'), 'url' => ''];
$breadcrumb[1] = ['title' => lang('manage_x', strtolower(lang('videos'))), 'url' => DirPath::getUrl('admin_area') . 'video_manager.php'];
$breadcrumb[2] = ['title' => 'Editing : ' . display_clean($data['title']), 'url' => DirPath::getUrl('admin_area') . 'edit_video.php?video=' . display_clean($video_id)];

//Check Video Exists or Not
if ($data) {
    assign('udata', userquery::getInstance()->get_user_details($data['userid']));

    $date_added = DateTime::createFRomFormat('Y-m-d', explode(' ', $data['date_added'])[0]);
    $data['date_added'] = $date_added->format(config('date_format'));

    assign('data', $data);
    assign('vidthumbs', VideoThumbs::getAllThumbFiles($video_id, '168','105',type: 'thumbnail', is_auto: true, return_with_num: true) ?: [VideoThumbs::getDefaultMissingThumb(return_with_num: true)]);
    assign('vidthumbs_custom', VideoThumbs::getAllThumbFiles($video_id, '168','105',type: 'thumbnail', is_auto: false, return_with_num: true));

    if( config('enable_video_poster') == 'yes' ){
        assign('vidthumbs_poster', VideoThumbs::getAllThumbFiles($video_id, 90,140,type: 'poster', return_with_num: true));
    }

    if( config('enable_video_backdrop') == 'yes' ) {
        assign('vidthumbs_backdrop', VideoThumbs::getAllThumbFiles($video_id, 168,105,type: 'backdrop', return_with_num: true));
    }

    if ($data['file_server_path']) {
        $file = $data['file_server_path'] . '/logs/' . $data['file_directory'] . $data['file_name'] . '.log';
    } else {
        $str = $data['file_directory'] . DIRECTORY_SEPARATOR;
        $file = DirPath::get('logs') . $str . $data['file_name'] . '.log';
    }
    assign('has_log', file_exists($file));

    $results = Video::getInstance()->getVideoViewHistory($video_id, 1);
    pages::getInstance()->paginate($results['total_pages'], 1, 'javascript:pageViewHistory(#page#, ' . $video_id . ');');
    assign('results', $results['final_results']);
    assign('modal', false);
} else {
    //add parameter to display message after redirect
    if ($_GET['mode'] == 'delete') {
        SessionMessageHandler::add_message(lang('video_deleted'), 'm',  DirPath::getUrl('admin_area') . 'video_manager.php');
    }
    SessionMessageHandler::add_message(lang('class_vdo_del_err'), 'e',  DirPath::getUrl('admin_area') . 'video_manager.php');
}

$resolution_list = getResolution_list($data);
assign('resolution_list', $resolution_list);

$subtitle_list = Subtitle::getVideoSubtitles($data) ?: [];
assign('subtitle_list', $subtitle_list);

$audio_track_list = VideoAudioTrack::getAudioTracks($data['videoid']);
assign('audio_track_list', $audio_track_list);
$min_suffixe = System::isInDev() ? '' : '.min';
if (VideoTranslations::isEnabled()) {
    assign('video_translation_languages', VideoTranslations::getFormLanguages($data, error() ? $_POST : null));
    ClipBucket::getInstance()->addAdminJS(['video_translations' . $min_suffixe . '.js' => 'global']);
}
if( config('enable_video_embed_players') == 'yes' ){
    $list_icons = SocialNetworks::getInstance()->getAllIcons();
    assign('list_icons', $list_icons);

    $embed_players_list = Video::getInstance()->getEmbedPlayers(['videoid' => $video_id]);
    assign('embed_players_list', $embed_players_list);

    ClipBucket::getInstance()->addAdminJS([
        'pages/edit_video/embed_players' . $min_suffixe . '.js'       => 'admin'
    ]);
}

//Deleting comment
if (isset($_POST['del_cmt'])) {
    Comments::delete(['comment_id' => $_POST['cmt_id']]);
}

assign('uploader_info', User::getInstance()->getOne(['userid'=>$data['userid']]));

if (in_array($data['status'], ['Processing', 'Waiting'])) {
    $ids_to_check_progress[] = $data['videoid'];
}
Assign('ids_to_check_progress', json_encode($ids_to_check_progress??[]));

$params = [];
$params['type'] = 'v';
$params['type_id'] = $video_id;
$params['order'] = ' comment_id DESC';
$comments = Comments::getAll($params);
assign('comments', $comments);

ClipBucket::getInstance()->addAdminJS([
    'tmdb' . $min_suffixe . '.js'                              => 'global',
    'tag-it' . $min_suffixe . '.js'                            => 'admin',
    'pages/edit_video/edit_video' . $min_suffixe . '.js'       => 'admin',
    'init_default_tag/init_default_tag' . $min_suffixe . '.js' => 'admin'
]);

ClipBucket::getInstance()->addAdminCSS([
    'jquery.tagit' . $min_suffixe . '.css'     => 'admin',
    'tagit.ui-zendesk' . $min_suffixe . '.css' => 'admin'
]);

if( config('enable_visual_editor_comments') == 'yes' ){
    ClipBucket::getInstance()->addAdminJS(['toastui/toastui-editor-all' . $min_suffixe . '.js' => 'libs']);
    ClipBucket::getInstance()->addAdminCSS(['/toastui/toastui-editor' . $min_suffixe . '.css' => 'libs']);
}
$datepicker_js_lang = '';
if( Language::getInstance()->getLang() != 'en'){
    $datepicker_js_lang = '_languages/datepicker-'.Language::getInstance()->getLang();
}
ClipBucket::getInstance()->addAdminJS(['jquery_plugs/datepicker'.$datepicker_js_lang.'.js' => 'global']);
ClipBucket::getInstance()->addAdminCSS(['jquery_ui/jquery_ui' . $min_suffixe . '.css' => 'libs']);

assign('anonymous_id', userquery::getInstance()->get_anonymous_user());
$available_tags['video'] = Tags::fill_auto_complete_tags('video');
$available_tags['actors'] = Tags::fill_auto_complete_tags('actors');
$available_tags['crew'] = Tags::fill_auto_complete_tags('crew');
$available_tags['director'] = Tags::fill_auto_complete_tags('director');
$available_tags['executive_producer'] = Tags::fill_auto_complete_tags('executive_producer');
$available_tags['producer'] = Tags::fill_auto_complete_tags('producer');
$available_tags['genre'] = Tags::fill_auto_complete_tags('genre');
assign('available_tags',$available_tags);

assign('link_user', DirPath::getUrl('admin_area') . 'view_user.php?uid=' . $data['userid']);
assign('use_backdrop_default', Video::getUseBackdropDefault($data));

subtitle('Edit Video');
template_files('edit_video.html');
display_it();
