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

        self::insertTool('regenerate_audio_tracks', 'AdminTool::regenerateAudioTracksForAllVideosMP4', NULL, TRUE);
    }
}
