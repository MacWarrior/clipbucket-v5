<?php
const THIS_PAGE = 'sitemap';
require 'includes/config.inc.php';

if( config('enable_sitemap') != 'yes' ){
    redirect_to(cblink(['name' => 'error_403']));
}

header("Content-Type: text/xml charset=utf-8");
$params = ['limit' => 100];
$videos = Video::getInstance()->getAll($params);
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">
    <?php
    foreach ($videos as $video) {
        $video_urls = Video::getInstance($video['videoid'])->getQualityLinks();
        $media_url = reset($video_urls);
        $player_url = DirPath::getUrl('player') . 'embed_player.php?vid=' . rawurlencode($video['videokey']);
        ?>
        <url>
            <loc><?php echo video_link($video); ?></loc>
            <video:video>
                <?php if ($media_url) { ?>
                    <video:content_loc><?php echo htmlspecialchars($media_url, ENT_XML1, 'UTF-8'); ?></video:content_loc>
                <?php } ?>
                <video:player_loc allow_embed="yes"><?php echo htmlspecialchars($player_url, ENT_XML1, 'UTF-8'); ?></video:player_loc>
                <video:thumbnail_loc><?php echo htmlspecialchars(VideoThumbs::getDefaultThumbFile($video['videoid'], '416', '260'), ENT_XML1, 'UTF-8'); ?></video:thumbnail_loc>
                <video:title><![CDATA[<?php echo substr($video['title'], 0, 500); ?>]]></video:title>
                <video:description><![CDATA[<?php echo substr($video['description'], 0, 300); ?>]]></video:description>
                <video:rating><?php
                    $vrating = $video['rating'] / 2;
                    $findcond = strpos($vrating, '.');
                    if ($findcond == "1") {
                        $firstrating = str_replace(',', '.', $vrating);
                        echo $firstrating;
                    } else {
                        echo $vrating . '.0';
                    }
                    ?></video:rating>
                <video:view_count><?php echo $video['views']; ?></video:view_count>
                <video:publication_date><?php
                    echo cbdate("Y-m-d\TH:i:s", $video['date_added']) . '+00:00';
                    ?></video:publication_date>
                <?php
                $vtags = strip_tags(tags($video['tags'], 'video'));
                $vtableau = explode(",", $vtags);
                for ($i = 0; $i < sizeof($vtableau); $i++) {
                    echo '<video:tag><![CDATA[' . trim($vtableau[$i]) . ']]></video:tag>';
                }
                ?>
                <video:category><?php echo strip_tags(categories($video['category'], 'video')); ?></video:category>
                <video:family_friendly>yes</video:family_friendly>
                <video:duration><?php
                    echo round($video['duration']);
                    ?></video:duration>
            </video:video>
        </url>
        <?php
    }
    ?>
</urlset>