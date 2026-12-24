<?php

namespace V5_5_3;

require_once \DirPath::get('classes') . DIRECTORY_SEPARATOR . 'migration' . DIRECTORY_SEPARATOR . 'migration.class.php';

class MWIP extends \Migration
{
    /**
     * @throws \Exception
     */
    public function start()
    {
        self::alterTable('ALTER TABLE `{tbl_prefix}video_audio_tracks` ADD COLUMN `hidden` TINYINT(1) NOT NULL DEFAULT 0', [], [
            'table' => 'video_audio_tracks',
            'column' => 'hidden'
        ]);

        self::generateTranslation('hide', [
            'fr' => 'Masquer',
            'en' => 'Hide'
        ]);
        self::generateTranslation('show', [
            'fr' => 'Afficher',
            'en' => 'Show'
        ]);

        self::generateTranslation('audio_track_hidden', [
            'fr' => 'Masquée',
            'en' => 'Hidden'
        ]);

        self::generateTranslation('regenerate_audio_tracks', [
            'fr' => 'Régénérer les pistes audio',
            'en' => 'Regenerate audio tracks'
        ]);

        self::generateTranslation('selected_video_have_their_audio_track_regenerate', [
            'fr' => 'Pistes audio régénérées pour %s vidéo(s).',
            'en' => 'Audio tracks regenerated for %s video(s).'
        ]);
        self::generateTranslation('regenerate_audio_tracks_failed', [
            'fr' => 'Échec de la régénération des pistes audio de la vidéo %s.',
            'en' => 'Failed to regenerate audio tracks for video %s.'
        ]);

        self::generateTranslation('regenerate_audio_tracks_label', [
            'fr' => 'Régénérer les pistes audio',
            'en' => 'Regenerate audio tracks'
        ]);
        self::generateTranslation('regenerate_audio_tracks_description', [
            'fr' => 'Rétablit les pistes audio manquantes à partir des vidéos MP4 converties.',
            'en' => 'Restores missing audio tracks from converted MP4 videos.'
        ]);

        self::insertTool('regenerate_audio_tracks', 'AdminTool::regenerateAudioTracksForAllVideosMP4', NULL, TRUE);
    }
}
