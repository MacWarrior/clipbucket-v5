<?php
const THIS_PAGE = 'import_tmdb';
const IS_AJAX = true;
require_once dirname(__FILE__, 2) . '/includes/config.inc.php';


if ($_POST['target'] == 'collection') {
    User::getInstance()->hasPermissionAjax('collection_moderation');
    if (config('enable_search_tmdb_fo') != 'yes' || config('enable_tmdb') != 'yes' || config('tmdb_token') == '') {
        echo json_encode(['success' => false]);
        return;
    }
} else {
    User::getInstance()->hasPermissionAjax('video_moderation');
    if (config('tmdb_enable_on_front_end') != 'yes' || config('enable_tmdb') != 'yes' || config('tmdb_token') == '') {
        echo json_encode(['success' => false]);
        return;
    }
}
User::getInstance()->hasPermissionAjax('edit_video');
$translation = [];
try {
    $context = Tmdb::requestContext($_POST);
    $translation = Tmdb::getInstance()->importDataFromTmdb(
        $context['videoid'] ?? 0, $context['tmdb_video_id'] ?? 0, $_POST['type'] ?? '',
        $context['target'], $context['season'], $context['episode']
    );
} catch (Exception $exception) {
    e($exception->getMessage());
}


if (errorhandler::getInstance()->get_error()) {
    echo json_encode([
        'success' => false,
        'msg'     => getTemplateMsg()
    ]);
} elseif ($context['target'] === 'collection') {
    echo json_encode(['success' => true]);
} else {
    $video = Video::getInstance()->getOne(['videoid' => $_POST['videoid']]);
    $return = [
        'success'      => true,
        'video_detail' => $video
    ];
    if (($_POST['from'] ?? '') == 'upload') {
        $return['translation'] = $translation;
        if ($video['status'] == 'Successful') {
            assign('data', $video);
            ob_start();
            show_player(['vdetails' => $video]);
            $return['player'] = ob_get_clean();
        }
        $return['id'] =  $video['videoid'];
        $return['html'] = Upload::displayVideoThumbsForm($video);
        $return['msg'] = lang('video_detail_saved');
    }
    echo json_encode($return);
}
