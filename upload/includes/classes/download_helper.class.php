<?php

class DownloadHelper
{
    public static function getUrl(string $type, int $id, array $params = []): string
    {
        return DirPath::getUrl('actions') . 'download_media.php?'
            . http_build_query(['type' => $type, 'id' => $id] + $params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @throws Exception
     */
    public static function sendMedia(array $params): void
    {
        $type = $params['type'] ?? '';
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($type) || !$id) {
            http_response_code(404);
            return;
        }

        $filepath = match ($type) {
            'photo' => self::getPhotoFile($id, $params),
            'video_image', 'subtitle' => self::getVideoFile($type, $id, $params),
            'collection_image' => self::getCollectionFile($id, $params),
            'avatar', 'background' => self::getUserFile($type, $id),
            default => '',
        };
        $directory = match ($type) {
            'video_image', 'collection_image' => 'thumbs',
            'subtitle' => 'subtitles',
            'avatar' => 'avatars',
            'background' => 'backgrounds',
            default => '',
        };
        if ($type === 'photo') {
            $filepath = self::getLocalFile($filepath, 'photos') ?: self::getLocalFile($filepath, 'thumbs', 'photo');
        } elseif ($directory !== '') {
            $filepath = self::getLocalFile($filepath, $directory);
        }
        if ($filepath === '') {
            http_response_code(404);
            return;
        }

        $filename = basename($filepath);
        $unwatermarked = $type === 'photo' && ($params['unwatermarked'] ?? '') === '1' && User::getInstance()->hasAdminAccess();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        $handle = $type === 'photo' && !$unwatermarked ? tmpfile() : fopen($filepath, 'rb');
        if (!$handle) {
            http_response_code(404);
            return;
        }
        if ($type === 'photo' && !$unwatermarked) {
            $temporary_path = stream_get_meta_data($handle)['uri'];
            if (!copy($filepath, $temporary_path) || !PhotoThumbs::watermark_image($temporary_path, $temporary_path)) {
                fclose($handle);
                http_response_code(503);
                return;
            }
            $filepath = $temporary_path;
            rewind($handle);
        }

        $size = fstat($handle)['size'];
        $mime = $type === 'subtitle' ? 'text/vtt; charset=UTF-8' : (getimagesize($filepath)['mime'] ?? '');
        if ($type !== 'subtitle' && !in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            fclose($handle);
            http_response_code(404);
            return;
        }

        if ($type === 'photo' && !$unwatermarked && strtolower(getExt($filename)) === 'gif' && $mime === 'image/jpeg') {
            $filename = pathinfo($filename, PATHINFO_FILENAME) . '.jpg';
        }
        $fallback_name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . $fallback_name . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . $size);
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            self::stream($handle, 0, $size - 1, 65536);
        }
        fclose($handle);
    }

    /**
     * Resolve only files inside the expected media directory.
     */
    private static function getLocalFile(string $filepath, string $directory, string $subdirectory = ''): string
    {
        if ($filepath === '') {
            return '';
        }
        $root = realpath(DirPath::get($directory) . $subdirectory);
        $path = realpath($filepath);
        if (!$root || !$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path) || !is_readable($path)) {
            return '';
        }
        return $path;
    }

    private static function getWidth(array $params): int|string|null
    {
        $width = $params['width'] ?? '';
        if ($width === 'original') {
            return $width;
        }
        return filter_var($width, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    /**
     * @throws Exception
     */
    private static function getPhotoFile(int $id, array $params): string
    {
        $user = User::getInstance();
        if (!isSectionEnabled('photos') || !$user->hasPermission('view_photos')) {
            return '';
        }
        $photo = Photo::getInstance()->getOne(['photo_id' => $id]);
        if (!$photo || Photo::getInstance()->isCurrentUserRestricted($id)) {
            return '';
        }
        if (!$user->hasAdminAccess() && $photo['userid'] != $user->getCurrentUserID()) {
            $collection_id = (int)($photo['collection_id'] ?? 0);
            if (!$collection_id || !Collection::getInstance()->getOne(['collection_id' => $collection_id, 'type' => 'photos'])) {
                return '';
            }
        }

        $legacy = $params['legacy'] ?? '';
        if (in_array($legacy, ['t', 'm', 'l', 'o', 'source'], true)) {
            $directory = get_photo_date_folder($photo);
            return DirPath::get('photos') . ($directory ? $directory . DIRECTORY_SEPARATOR : '')
                . $photo['filename'] . ($legacy === 'source' ? '' : '_' . $legacy) . '.' . $photo['ext'];
        }
        $width = self::getWidth($params);
        return $width === null ? '' : PhotoThumbs::getThumbFile($id, $width, 'filepath');
    }

    /**
     * @throws Exception
     */
    private static function getVideoFile(string $type, int $id, array $params): string
    {
        $user = User::getInstance();
        if (!isSectionEnabled('videos') || !$user->hasPermission('view_video')) {
            return '';
        }
        $video = Video::getInstance()->getOne(['videoid' => $id]);
        if (!$video || !video_playable($video, false)) {
            return '';
        }

        if ($type === 'subtitle') {
            return Subtitle::getFilePath($video, $params['number'] ?? null);
        }

        $kind = $params['kind'] ?? '';
        $file = $params['file'] ?? '';
        if (!in_array($kind, ['thumbnail', 'poster', 'backdrop'], true) || !is_string($file) || $file === '') {
            return '';
        }
        foreach (VideoThumbs::getAllThumbFiles($id, 0, 0, $kind, return_type: 'filepath') as $path) {
            if (self::getRelativeThumbPath($path) === $file) {
                return $path;
            }
        }
        return '';
    }

    public static function getRelativeThumbPath(string $filepath): string
    {
        $directory = DirPath::get('thumbs');
        return str_starts_with($filepath, $directory)
            ? str_replace(DIRECTORY_SEPARATOR, '/', substr($filepath, strlen($directory))) : '';
    }

    /**
     * @throws Exception
     */
    private static function getCollectionFile(int $id, array $params): string
    {
        if (!isSectionEnabled('collections') || !User::getInstance()->hasPermission('view_collections')) {
            return '';
        }
        $collection = Collection::getInstance()->getOne(['collection_id' => $id]);
        if (!$collection || (!isSectionEnabled($collection['type']) && !User::getInstance()->hasAdminAccess())) {
            return '';
        }
        $image_id = filter_var($params['image'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $width = self::getWidth($params);
        if (!$image_id || $width === null) {
            return '';
        }
        $image = CollectionThumbs::getOne(['collection_id' => $id, 'id_collection_image' => $image_id]);
        return $image ? CollectionThumbs::getImageFile($image, $width, 'filepath') : '';
    }

    /**
     * @throws Exception
     */
    private static function getUserFile(string $type, int $id): string
    {
        $users = User::getInstance();
        if ($type === 'avatar') {
            $user = $users->getOne(['userid' => $id]);
            return empty($user['avatar']) ? '' : DirPath::get('avatars') . $user['avatar'];
        }

        if (!isSectionEnabled('channels') || !$users->hasPermission('view_channel')) {
            return '';
        }
        $channel = $users->getOne(['userid' => $id, 'channel_enable' => true]);
        $admin = $users->hasAdminAccess();
        $userquery = userquery::getInstance();
        if (!$channel || $id == $userquery->get_anonymous_user() || ($channel['ban_status'] === 'yes' && !$admin)) {
            return '';
        }

        $viewer_id = $users->getCurrentUserID();
        if ($viewer_id != $id) {
            $profile = $userquery->get_user_profile($id);
            $visibility = $profile['show_profile'] ?? '';
            if (!$viewer_id && in_array($visibility, ['friends', 'members'], true)) {
                return '';
            }
            if (!$admin && (($visibility === 'friends' && !$userquery->is_confirmed_friend($id, $viewer_id))
                    || ($viewer_id && $userquery->is_user_banned(user_name(), $id, $channel['banned_users'])))) {
                return '';
            }
        }

        return empty($channel['background']) ? '' : DirPath::get('backgrounds') . $channel['background'];
    }

    public static function stream($handle, int $start, int $end, int $chunk_size, int $limit_kib = 0): void
    {
        if (fseek($handle, $start) !== 0) {
            return;
        }

        $remaining = $end - $start + 1;
        $first_chunk = true;
        while ($remaining > 0 && !connection_aborted()) {
            $length = min($remaining, !$first_chunk && $limit_kib > 0 ? $limit_kib * 1024 : $chunk_size);
            $start_time = microtime(true);
            $content = fread($handle, $length);
            if ($content === false || $content === '') {
                return;
            }
            $sent = strlen($content);
            echo $content;
            flush();
            $remaining -= $sent;

            if (!$first_chunk && $limit_kib > 0 && !connection_aborted()) {
                $sleep_time = ($sent / ($limit_kib * 1024)) - (microtime(true) - $start_time);
                if ($sleep_time > 0) {
                    usleep((int)($sleep_time * 1e6));
                }
            }
            $first_chunk = false;
        }
    }
}
