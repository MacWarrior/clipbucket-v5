<?php
const THIS_PAGE = 'getVideoDetails';
include(dirname(__FILE__, 2) . '/includes/config.inc.php');

if(empty($_POST['vid'])){
    echo json_encode(['video' => false]);
    die();
}

if (!User::getInstance()->hasPermission('view_video')) {
    echo json_encode(['video' => false]);
    die();
}

$vid = $_POST['vid'];
if (is_numeric($vid)) {
    $param = ['videoid' => $vid];
} else {
    $param = ['videokey' => $vid];
}
$video = Video::getInstance()->getOne($param);

if( !video_playable($video) ) {
    echo json_encode(['video' => false]);
    die();
}

echo json_encode($video);
