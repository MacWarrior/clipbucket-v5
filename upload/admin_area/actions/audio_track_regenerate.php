<?php
const THIS_PAGE = 'audio_track_regenerate';
const IS_AJAX = true;

require_once dirname(__FILE__, 3) . '/includes/admin_config.php';

User::getInstance()->hasPermissionAjax('edit_video');

$can_update = true;
if (empty($_POST['videoid'])) {
    $can_update = false;
    e(lang('missing_params'));
    echo json_encode(['success' => false, 'msg'=>getTemplateMsg()]);
    die();
}
$videoid = (int)$_POST['videoid'];
$data = Video::getInstance()->getOne(['videoid' => $videoid]);

VideoAudioTrack::regenerateAudioTracks($videoid);

assign('videoid', $data['videoid']);
$audio_track_list = VideoAudioTrack::getAudioTracks($data['videoid']);
display_audio_track_list($audio_track_list);
