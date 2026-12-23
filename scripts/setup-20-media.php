<?php

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

$credits = json_decode(file_get_contents('/media-src/credits.json'), true);
$alts = [
    'steam-leil' => 'Water poured on hot stones in a smoke sauna, steam rising',
    'heater-stones' => 'Grey sauna stones piled high on an electric heater',
    'smoke-stove' => 'A wood stove glowing with embers inside a smoke sauna',
    'birch-whisks' => 'Workers tying bundles of birch twigs into sauna whisks, 1962',
    'bucket-vihta' => 'A metal bucket and ladle beside a fresh birch whisk on a sauna bench',
    'ladle-bucket' => 'A copper sauna bucket with a long wooden ladle on a pine bench',
    'barrel-sauna' => 'Inside a barrel sauna, pine benches either side and a window onto trees',
    'winter-steps' => 'A steel ladder leading into a hole cut in sea ice',
    'ice-lake' => 'A patch of open water in a frozen lake ringed with snow',
    'altona-ferry' => 'A green and white HADAG ferry crossing the Elbe at Altona',
];
$captions = [
    'steam-leil' => 'Throwing water on the stones in an Estonian smoke sauna.',
    'birch-whisks' => 'Tying sauna whisks from fresh birch, Finland, 1962.',
    'altona-ferry' => 'A HADAG ferry on the Elbe off Altona.',
];
$map = get_option('glut_media', []);
$list = [];
foreach ($credits as $slug => $credit) {
    $existing = isset($map[$slug]) ? get_post($map[$slug]) : null;
    if (!$existing) {
        $tmp = wp_tempnam($slug . '.jpg');
        copy('/media-src/' . $slug . '.jpg', $tmp);
        $id = media_handle_sideload(['name' => 'glut-' . $slug . '.jpg', 'tmp_name' => $tmp], 0, $alts[$slug] ?? '');
        if (is_wp_error($id)) {
            WP_CLI::warning($slug . ': ' . $id->get_error_message());
            continue;
        }
        $map[$slug] = $id;
    }
    $id = (int) $map[$slug];
    wp_update_image_subsizes($id);
    update_post_meta($id, '_wp_attachment_image_alt', $alts[$slug] ?? '');
    wp_update_post(['ID' => $id, 'post_excerpt' => $captions[$slug] ?? '', 'post_content' => sprintf('%s by %s, %s, %s', $credit['title'], $credit['creator'], $credit['licence'], $credit['source'])]);
    $list[$slug] = $credit + ['id' => $id];
}
update_option('glut_media', $map);
update_option('glut_credits', $list);
WP_CLI::success(count($map) . ' pictures in the media library.');
