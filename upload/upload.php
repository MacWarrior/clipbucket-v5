<?php
const THIS_PAGE = 'upload';
const PARENT_PAGE = 'upload';
require 'includes/config.inc.php';

if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '14')) {
    sessionMessageHandler::add_message('Sorry, you cannot upload new videos until the application has been fully updated by an administrator', 'e', User::getInstance()->getDefaultHomepageFromUserLevel());
}

User::getInstance()->hasPermissionOrRedirect('allow_video_upload', true);
Pages::getInstance()->page_redir();
subtitle('upload');

if (isset($_GET['collection'])) {
    $selected_collection = json_decode(base64_decode($_GET['collection'])) ?? 0;
    $selected_collection = Collection::getInstance()->getOne(['collection_id'=>$selected_collection, 'can_upload'=>true]);
    if (empty($selected_collection)) {
        e(lang('collection_not_exist'));
    }
    assign('selected_collection', $selected_collection);
}

if (empty(Upload::getInstance()->get_upload_options())) {
    e(lang('video_upload_disabled'));
    ClipBucket::getInstance()->show_page = false;
    display_it();
    die();
}

$step = 1;
if (isset($_POST['submit_data'])) {
    Upload::getInstance()->validate_video_upload_form();
    if (empty(errorhandler::getInstance()->get_error())) {
        $step = 2;
    }
}

assign('step', $step);
assign('cancel_uploading', lang('cancel_uploading'));
assign('pourcent_completed', lang('pourcent_completed'));
subtitle(lang('upload'));

$min_suffixe = System::isInDev() ? '' : '.min';
ClipBucket::getInstance()->addJS([
    'tmdb' . $min_suffixe . '.js'                             => 'global',
    'tag-it' . $min_suffixe . '.js'                            => 'admin',
    'pages/upload/upload' . $min_suffixe . '.js'               => 'admin',
    'init_default_tag/init_default_tag' . $min_suffixe . '.js' => 'admin',
    'plupload/js/moxie' . $min_suffixe . '.js'                 => 'admin',
    'plupload/js/plupload' . $min_suffixe . '.js'              => 'admin'
]);
if (VideoTranslations::isEnabled()) {
    assign('video_translation_languages', VideoTranslations::getFormLanguages([], isset($_POST['video_translations']) ? $_POST : null));
    ClipBucket::getInstance()->addJS(['video_translations' . $min_suffixe . '.js' => 'global']);
}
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

if( Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.0', '331') ){
    $default_category_id = Category::getInstance()->getDefaultByType('video')['category_id'];
} else {
    $default_category_id = 0;
}
assign('default_category_id', $default_category_id);

template_files('upload.html');
display_it();
