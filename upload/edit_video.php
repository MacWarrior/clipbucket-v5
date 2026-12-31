<?php
const THIS_PAGE = 'edit_video';
const PARENT_PAGE = 'videos';

require 'includes/config.inc.php';

User::getInstance()->isUserConnectedOrRedirect();

if( config('videosSection') != 'yes' ){
    redirect_to(DirPath::getUrl('root'));
}

pages::getInstance()->page_redir();

$userid = user_id();
$udetails = userquery::getInstance()->get_user_details($userid);
assign('user', $udetails);
assign('p', userquery::getInstance()->get_user_profile($udetails['userid']));

$vid = mysql_clean($_GET['vid']);
//get video details
$vdetails = Video::getInstance()->getOne(['videoid'=>$vid]);

if ($vdetails['userid'] != $userid) {
    e(lang('no_edit_video'));
    ClipBucket::getInstance()->show_page = false;
} else {
    //Updating Video Details
    if (isset($_POST['update_video'])) {
        $_POST['videoid'] = $vid;
        CBvideo::getInstance()->update_video();
        if (empty(errorhandler::getInstance()->get_error())) {
            if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '14') && (!empty($_POST['default_thumb']) || !empty($_POST['default_poster']) || !empty($_POST['default_backdrop']))) {
                if (!empty($_POST['default_thumb'])) {
                    Video::getInstance()->setDefaultPicture($vid, $_POST['default_thumb'], 'thumbnail');
                }
                if (config('enable_video_poster') == 'yes' && !empty($_POST['default_poster'])) {
                    Video::getInstance()->setDefaultPicture($vid, $_POST['default_poster'], 'poster');
                }
                if (config('enable_video_backdrop') == 'yes' && !empty($_POST['default_backdrop'])) {
                    Video::getInstance()->setDefaultPicture($vid, $_POST['default_backdrop'], 'backdrop');
                }
            }
            $vdetails = Video::getInstance()->getOne(['videoid' => $vid]);
        }
    }

    assign('v', $vdetails);
    assign('vidthumbs', VideoThumbs::getAllThumbFiles($vid, '168','105',type: 'thumbnail', is_auto: true, return_with_num: true) ?: [VideoThumbs::getDefaultMissingThumb(return_with_num: true)]);
    assign('vidthumbs_custom', VideoThumbs::getAllThumbFiles($vid, '168','105',type: 'thumbnail', is_auto: false, return_with_num: true));
    if( config('enable_video_poster') == 'yes' ) {
        assign('vidthumbs_poster', VideoThumbs::getAllThumbFiles($vid, 90,140,type: 'poster', return_with_num: true));

    }

    if( config('enable_video_backdrop') == 'yes' ) {
        assign('vidthumbs_backdrop', VideoThumbs::getAllThumbFiles($vid, 168,105,type: 'backdrop', return_with_num: true));
    }

}

$min_suffixe = System::isInDev() ? '' : '.min';
if (VideoTranslations::isEnabled()) {
    assign('video_translation_languages', VideoTranslations::getFormLanguages($vdetails, error() ? $_POST : null));
    ClipBucket::getInstance()->addJS(['video_translations' . $min_suffixe . '.js' => 'global']);
}
ClipBucket::getInstance()->addJS([
    'tmdb' . $min_suffixe . '.js'                              => 'global',
    'tag-it' . $min_suffixe . '.js'                            => 'admin',
    'init_default_tag/init_default_tag' . $min_suffixe . '.js' => 'admin',
    'pages/edit_video/edit_video' . $min_suffixe . '.js'       => 'admin'
]);
ClipBucket::getInstance()->addCSS([
    'jquery.tagit' . $min_suffixe . '.css'     => 'admin',
    'tagit.ui-zendesk' . $min_suffixe . '.css' => 'admin'
]);
$available_tags['video'] = Tags::fill_auto_complete_tags('video');
$available_tags['actors'] = Tags::fill_auto_complete_tags('actors');
$available_tags['crew'] = Tags::fill_auto_complete_tags('crew');
$available_tags['director'] = Tags::fill_auto_complete_tags('director');
$available_tags['executive_producer'] = Tags::fill_auto_complete_tags('executive_producer');
$available_tags['producer'] = Tags::fill_auto_complete_tags('producer');
$available_tags['genre'] = Tags::fill_auto_complete_tags('genre');
assign('available_tags',$available_tags);
$subtitle_list = Subtitle::getVideoSubtitles($vdetails) ?: [];
assign('subtitle_list', $subtitle_list);
assign('use_backdrop_default', Video::getUseBackdropDefault($vdetails));
subtitle(lang('vdo_edit_vdo'));
template_files('edit_video.html');
display_it();
