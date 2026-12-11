<?php

const THIS_PAGE = 'download_media';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit();
}

require_once dirname(__DIR__) . '/includes/config.inc.php';

DownloadHelper::sendMedia($_GET);
