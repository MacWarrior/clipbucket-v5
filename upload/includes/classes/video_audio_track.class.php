<?php

class VideoAudioTrack
{
    private static string $tablename = 'video_audio_tracks';
    /**
     * @param int $videoid
     * @param bool $visible_only
     * @return array
     * @throws Exception
     */
    public static function getAudioTracks(int $videoid, bool $visible_only = false): array
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return [];
        }
        $can_hide = Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '999');
        $sql = 'SELECT `videoid`, `track_number`, `title`, `order`, ' . ($can_hide ? '`hidden`' : '0 AS `hidden`')
            . ' FROM ' . tbl(self::$tablename) . ' WHERE videoid = ' . $videoid;
        if ($visible_only && $can_hide) {
            $sql .= ' AND `hidden` = 0';
        }
        $sql .= ' ORDER BY `order`';
        return Clipbucket_db::getInstance()->_select($sql);
    }

    /**
     * @throws Exception
     */
    public static function insertFromFile(int $videoid, string $filepath): void
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return;
        }
        $existing_tracks = self::getAudioTracks($videoid);
        $existing_numbers = array_column($existing_tracks, 'track_number');
        $order = empty($existing_tracks) ? 0 : max(array_column($existing_tracks, 'order')) + 1;
        $tracks = array_values(FFMpeg::get_track_infos($filepath, 'audio'));
        $without_language = count(array_filter($tracks, function ($track) {
            return $track['language'] == '';
        }));

        foreach ($tracks as $number => $track) {
            if (in_array($number, $existing_numbers)) {
                continue;
            }

            if ($track['language'] != '') {
                $title = $track['language'];
            } elseif ($without_language == 1) {
                $title = 'original version';
            } else {
                $title = $track['title'] != '' ? $track['title'] : (string)$number;
            }

            $sql = 'INSERT IGNORE INTO ' . tbl(self::$tablename) . '(`videoid`, `track_number`, `title`, `order`) VALUES (' . $videoid . ', ' . $number . ', \'' . mysql_clean($title) . '\', ' . $order . ')';
            Clipbucket_db::getInstance()->execute($sql);
            $order++;
        }
    }

    /**
     * @param $params
     * @return bool
     * @throws Exception
     */
    public static function saveAudioTrack($params): bool
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return false;
        }
        $sql = 'UPDATE ' . tbl(self::$tablename) . ' SET `title` = \'' . mysql_clean($params['title']) . '\' WHERE `videoid` = ' . (int)$params['videoid'] . ' AND `track_number` = ' . (int)$params['track_number'];
        return (bool)Clipbucket_db::getInstance()->execute($sql);
    }

    /**
     * @param $params
     * @return bool
     * @throws Exception
     */
    public static function setAudioTrackHidden($params): bool
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return false;
        }
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '999')) {
            return false;
        }

        $sql = 'UPDATE ' . tbl(self::$tablename) . ' SET `hidden` = ' . (int)$params['hidden'] . ' WHERE `videoid` = ' . (int)$params['videoid'] . ' AND `track_number` = ' . (int)$params['track_number'];
        return (bool)Clipbucket_db::getInstance()->execute($sql);
    }

    /**
     * @param $videoid
     * @return bool
     * @throws Exception
     */
    public static function deleteAudioTracks($videoid): bool
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return false;
        }
        $sql = 'DELETE FROM ' . tbl(self::$tablename) . ' WHERE `videoid` = ' . (int)$videoid;
        return (bool)Clipbucket_db::getInstance()->execute($sql);
    }

    /**
     * @param $videoid
     * @param $lines
     * @return bool
     * @throws Exception
     */
    public static function updateAudioTrackOrder($videoid, $lines): bool
    {
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246')) {
            return false;
        }
        foreach ($lines as $order => $number) {
            $sql = 'UPDATE ' . tbl(self::$tablename) . ' SET `order` =' . (int)$order . ' WHERE `videoid` = ' . (int)$videoid . ' AND `track_number` = ' . (int)$number;
            Clipbucket_db::getInstance()->execute($sql);
        }
        return true;
    }

    /**
     * @throws Exception
     */
    public static function isAvailable(): bool
    {
        return Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246');
    }

    /**
     * @throws Exception
     */
    public static function regenerateAudioTracks(int $videoid): bool
    {
        if ($videoid <= 0 || !self::isAvailable()) {
            return false;
        }

        $video = Video::getInstance()->getOne(['videoid' => $videoid]);
        if (empty($video) || $video['file_type'] != 'mp4' || $video['status'] != 'Successful' || empty($video['file_name'])) {
            return false;
        }

        $directory = DirPath::get('videos');
        if ($video['video_version'] == 'COMMERCIAL') {
            $directory .= $video['file_directory'] . DIRECTORY_SEPARATOR . $video['file_name'] . DIRECTORY_SEPARATOR;
        } elseif ($video['video_version'] >= '2.7' && !empty($video['file_directory'])) {
            $directory .= $video['file_directory'] . DIRECTORY_SEPARATOR;
        }

        $file = $directory . $video['file_name'];
        $resolutions = json_decode($video['video_files'] ?? '', true);
        $files = [];
        foreach (is_array($resolutions) ? $resolutions : [] as $resolution) {
            $files[] = $file . (empty($resolution) ? '' : '-' . $resolution) . '.mp4';
        }
        $files[] = $file . '.mp4';
        if (empty($resolutions)) {
            $files = array_merge($files, glob($file . '-*.mp4') ?: []);
        }

        foreach ($files as $filepath) {
            if (is_file($filepath) && is_readable($filepath) && self::insertFromFile($videoid, $filepath)) {
                return true;
            }
        }

        return false;
    }
}
