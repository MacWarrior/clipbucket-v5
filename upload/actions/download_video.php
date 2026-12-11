<?php
define('THIS_PAGE', 'download_video');
require_once dirname(__FILE__, 2) . '/includes/config.inc.php';

$mode = $_GET['mode'];
$videoKey = $_GET['videokey'];

if( empty($videoKey) || empty($mode) ) {
    redirect_to(Network::get_server_url());
}

if( config('videosSection') != 'yes' || ($mode != 'cast ' && !User::getInstance()->hasPermission('view_video')) ){
    redirect_to(Network::get_server_url() . '403.php');
}

$video = Video::getInstance()->getOne(['videokey' => $videoKey]);
if( empty($video) ) {
    redirect_to(Network::get_server_url());
}

if( $video['file_type'] == 'mp4' && empty($_GET['res']) ) {
    redirect_to(Network::get_server_url());
}

$video_playable = video_playable($video);
if( $mode != 'cast' && !$video_playable ) {
    redirect_to(Network::get_server_url());
}

if( $mode == 'download' && !CbVideo::getInstance()->downloadable($video) ){
    redirect_to(Network::get_server_url());
}

if( !$video_playable && $mode == 'cast' && !Video::getInstance($video['videoid'])->isCastAuthed() ){
    redirect_to(Network::get_server_url());
}

$video_path = DirPath::get('videos') . $video['file_directory'] . DIRECTORY_SEPARATOR . $video['file_name'];
$filepath = null;

if( $video['file_type'] == 'hls' ){
    $requested_file = $_GET['file'] ?? '';
    if( is_string($requested_file) ){
        $filepath = $video_path . DIRECTORY_SEPARATOR . ($requested_file === '' ? 'index.m3u8' : basename($requested_file));
    }
} elseif( $video['file_type'] == 'mp4' ){
    $resolution = $_GET['res'];
    $resolutions = json_decode($video['video_files']);
    if( is_string($resolution) && is_array($resolutions) && in_array($resolution, array_map('strval', $resolutions), true) ){
        $filepath = $video_path . '-' . $resolution . '.mp4';
    }
}

if( !$filepath || !is_file($filepath) || !is_readable($filepath) ){
    redirect_to(Network::get_server_url() . '404.php');
}

$size = filesize($filepath);
if( $size === false ){
    redirect_to(Network::get_server_url() . '404.php');
}

$file = ['filepath' => $filepath, 'size' => $size];

$file_extension = getExt($file['filepath']);
// A rewritten HLS playlist is served as a complete representation.
if ($file_extension !== 'm3u8' && isset($_SERVER['HTTP_RANGE'])) {
    list(, $range) = explode('=', $_SERVER['HTTP_RANGE'], 2);
    list($start, $end) = explode('-', $range);
    $start = intval($start);
    $end = ($end === '') ? $file['size'] - 1 : intval($end);

    header('HTTP/1.1 206 Partial Content');
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $file['size']);
} else {
    $start = 0;
    $end = $file['size'] - 1;
    header('HTTP/1.1 200 OK');
}

if( $mode == 'download' ){
    header('Content-Type: application/octet-stream');
    $file_name = preg_replace('/[\x00-\x1F\x7F"\\\\]/', '', $video['title']) . '-' . CB_video_js::getVideoResolutionTitleFromFilePath($_GET['res']) . '.mp4';
    header('Content-Disposition: attachment; filename="' . $file_name . '"');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    $buffer_size = 8192;
} else {
    switch( $file_extension ){
        case 'm3u8':
            header('Content-Type: application/vnd.apple.mpegurl');
            break;
        case 'ts':
            header('Content-Type: video/mp2t');
            header('Accept-Ranges: bytes');
            break;
        default:
            header('Content-Type: video/mp4');
            header('Accept-Ranges: bytes');
            break;
    }
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Accel-Buffering: no');
    $buffer_size = 65536;

    if ($file_extension === 'm3u8') {
        $content = file_get_contents($file['filepath']);
        $content = preg_replace_callback('/(URI="([^"]+\.m3u8)")|([^#].*\.ts)|(^[^#].*\.m3u8)/m', function ($matches) use($videoKey, $mode) {
            if (!empty($matches[2])) {
                return 'URI="./download_video.php?mode=' . $mode . '&videokey=' . $videoKey . '&file=' . urlencode($matches[2]) . '"';
            } elseif (!empty($matches[3])) {
                return "\n" . './download_video.php?mode=' . $mode . '&videokey=' . $videoKey . '&file=' . urlencode(trim($matches[3]));
            } elseif (!empty($matches[4])) {
                return "\n" . './download_video.php?mode=' . $mode . '&videokey=' . $videoKey . '&file=' . urlencode(trim($matches[4]));
            }
        }, $content);

        header('Content-Length: ' . strlen($content));
        echo $content;
        exit();
    }
}

unset($video);
if( session_status() === PHP_SESSION_ACTIVE ){
    session_write_close();
}
Clipbucket_db::getInstance()->close();

header('Content-Length: ' . ($end - $start + 1));
header('Connection: close');

ob_end_clean();
flush();

$handle = fopen($file['filepath'], 'rb');
if ($handle === false) {
    header('HTTP/1.0 500 Internal Server Error');
    DiscordLog::sendDump('Erreur 500 ?');
    exit('Erreur lors de l\'ouverture du fichier.');
}

// TODO : Get user speed limit
DownloadHelper::stream($handle, $start, $end, $buffer_size, 1000);

fclose($handle);
exit();
