<?php

if (empty($_POST['videoid']) || !isset($_POST['track_number']) || !in_array($_POST['hidden'] ?? null, ['0', '1'], true)) {
    e(lang('missing_params'));
    echo json_encode(['success' => false, 'msg'=>getTemplateMsg()]);
    die();
}
$video = (int)$_POST['videoid'];
$number = (int)$_POST['track_number'];
$data = Video::getInstance()->getOne(['videoid' => $video]);

if (empty($data) || ($data['userid'] != User::getInstance()->getCurrentUserID() && !User::getInstance()->hasAdminAccess())) {
    e(lang('insufficient_privileges'));
    echo json_encode(['success' => false, 'msg'=>getTemplateMsg()]);
    die();
}

$success = VideoAudioTrack::setAudioTrackHidden(['videoid' => $video, 'track_number' => $number, 'hidden' => $_POST['hidden']]);
echo json_encode(['success' => $success, 'msg'=>getTemplateMsg()]);
