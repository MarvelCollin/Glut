<?php

use Glut\Classes\Data\Slots;

function glut_upsert_post(string $type, string $slug, array $data): int
{
    $existing = get_page_by_path($slug, OBJECT, $type);
    $post = array_merge(['post_type' => $type, 'post_name' => $slug, 'post_status' => 'publish'], $data);
    if ($existing) {
        $post['ID'] = $existing->ID;
        return (int) wp_update_post($post);
    }
    return (int) wp_insert_post($post);
}

$rooms = [
    'ofenraum' => ['Ofenraum', '90 degrees', 'stove room'],
    'kaltbecken' => ['Kaltbecken', '4 degrees', 'cold plunge'],
    'ruhehaus' => ['Ruhehaus', '21 degrees', 'rest house'],
];
$roomIds = [];
foreach ($rooms as $slug => [$name, $note, $gloss]) {
    $term = term_exists($slug, 'glut_room') ?: wp_insert_term($name, 'glut_room', ['slug' => $slug]);
    $roomIds[$slug] = (int) $term['term_id'];
    wp_update_term($roomIds[$slug], 'glut_room', ['description' => $gloss]);
    update_term_meta($roomIds[$slug], 'glut_room_note', $note);
}

$hosts = [
    'ines-hartwig' => ['Ines Hartwig', 'Aufguss master. Ines pours the evening rituals and writes the infusion list every season.'],
    'joost-de-vries' => ['Joost de Vries', 'Cold water coach from Scheveningen. Teaches the plunge course and keeps the jetty ladder in winter.'],
    'frieda-lamm' => ['Frieda Lamm', 'Breathwork teacher. Leads the morning Breath and cold sessions and the Sunday class.'],
    'malte-soerensen' => ['Malte Sörensen', 'Lights the stove at six, binds the birch whisks and pours the lunchtime Aufguss.'],
];
$hostIds = [];
foreach ($hosts as $slug => [$name, $bio]) {
    $hostIds[$slug] = glut_upsert_post('glut_instructor', $slug, ['post_title' => $name, 'post_content' => $bio]);
}

$classes = [
    'aufguss-ritual' => [
        'title' => 'Aufguss ritual',
        'excerpt' => 'The host pours birch and pine infusions over the stones and fans the heat round the room in three waves.',
        'content' => "<p>Three waves of heat in the Ofenraum. Before each one the host pours an infusion over the stones, birch and pine in winter, mint and hay in summer, then moves the steam round the benches with a towel so everyone feels it.</p><p>Sit high for the full heat or low to take it gently. Between waves the door stays shut; after the last one we go straight to the plunge.</p><h2 class=\"minor\">Bring</h2><p>Two towels, one to sit on and one for after. Water bottle. Nothing metal.</p>",
        'minutes' => 45, 'capacity' => 14, 'credits' => 1, 'room' => 'ofenraum', 'host' => 'Ines Hartwig', 'picture' => 'steam-leil', 'order' => 1,
    ],
    'elbe-plunge-course' => [
        'title' => 'Elbe plunge course',
        'excerpt' => 'How to breathe into cold water, how long to stay and how to warm up again, with the coach beside you on the ladder.',
        'content' => "<p>For first-timers and for anyone who has been doing it wrong. We start with ten minutes of breathing on the jetty, then three short plunges with the coach next to you, then the sauna to warm up properly.</p><p>From December to February the last plunge is from the jetty ladder into the river itself, if the water is calm and above two degrees.</p><h2 class=\"minor\">Bring</h2><p>Swimwear, a warm hat, wool socks for after. Tell us about heart or blood pressure conditions before you book.</p>",
        'minutes' => 60, 'capacity' => 8, 'credits' => 2, 'room' => 'kaltbecken', 'host' => 'Joost de Vries', 'picture' => 'ice-lake', 'order' => 2,
    ],
    'breath-and-cold' => [
        'title' => 'Breath and cold',
        'excerpt' => 'Twenty minutes of breathwork in the Ruhehaus, then a guided plunge and a slow round of heat.',
        'content' => "<p>A morning class. Twenty minutes of slow breathing on mats in the Ruhehaus, then one guided plunge and one round in the Ofenraum. You are out by half past eight with the day still ahead.</p><h2 class=\"minor\">Bring</h2><p>Swimwear, one towel, something warm. Breakfast after, not before.</p>",
        'minutes' => 50, 'capacity' => 10, 'credits' => 1, 'room' => 'ruhehaus', 'host' => 'Frieda Lamm', 'picture' => 'winter-steps', 'order' => 3,
    ],
    'silent-sauna-evening' => [
        'title' => 'Silent sauna evening',
        'excerpt' => 'No talking, low light, the stove ticking. Two hours to come and go between rounds at your own pace.',
        'content' => "<p>Two hours with no talking anywhere in the house. Low light, no Aufguss, no music, only the stove and the river. Go between heat, plunge and rest as often as you like.</p><h2 class=\"minor\">Bring</h2><p>Two towels and nothing to read.</p>",
        'minutes' => 120, 'capacity' => 14, 'credits' => 1, 'room' => 'ofenraum', 'host' => 'Ines Hartwig', 'picture' => 'smoke-stove', 'order' => 4,
    ],
    'birch-whisk-ritual' => [
        'title' => 'Birch whisk ritual',
        'excerpt' => 'One guest at a time: fresh birch whisks, soaked and warmed, pressed and tapped along your back and legs, Finnish style.',
        'content' => "<p>A one-to-one session in the Ofenraum. The whisk is soaked, warmed over the stones and pressed along your back, shoulders and legs, then tapped lightly to move the heat. It smells of summer even in January.</p><p>One place per session, so it fills fast. Join the waitlist: if someone cancels, you are booked in and emailed straight away.</p>",
        'minutes' => 30, 'capacity' => 1, 'credits' => 2, 'room' => 'ofenraum', 'host' => 'Malte Sörensen', 'picture' => 'bucket-vihta', 'order' => 5,
    ],
];
$classIds = [];
foreach ($classes as $slug => $c) {
    $id = glut_upsert_post('glut_class', $slug, [
        'post_title' => $c['title'],
        'post_excerpt' => $c['excerpt'],
        'post_content' => $c['content'],
        'menu_order' => $c['order'],
    ]);
    update_post_meta($id, 'glut_duration', $c['minutes']);
    update_post_meta($id, 'glut_capacity', $c['capacity']);
    update_post_meta($id, 'glut_credits', $c['credits']);
    update_post_meta($id, 'glut_host_name', $c['host']);
    update_post_meta($id, 'glut_picture', $c['picture']);
    wp_set_object_terms($id, [$roomIds[$c['room']]], 'glut_room');
    $classIds[$slug] = $id;
}

$week = [
    1 => [['07:30', 'breath-and-cold', 'frieda-lamm'], ['18:30', 'aufguss-ritual', 'ines-hartwig'], ['20:00', 'silent-sauna-evening', 'malte-soerensen']],
    2 => [['07:30', 'aufguss-ritual', 'malte-soerensen'], ['17:00', 'birch-whisk-ritual', 'malte-soerensen'], ['19:00', 'elbe-plunge-course', 'joost-de-vries']],
    3 => [['07:30', 'breath-and-cold', 'frieda-lamm'], ['18:30', 'aufguss-ritual', 'ines-hartwig'], ['20:00', 'birch-whisk-ritual', 'malte-soerensen']],
    4 => [['12:30', 'aufguss-ritual', 'malte-soerensen'], ['19:00', 'elbe-plunge-course', 'joost-de-vries'], ['20:30', 'silent-sauna-evening', 'ines-hartwig']],
    5 => [['07:30', 'breath-and-cold', 'frieda-lamm'], ['18:00', 'aufguss-ritual', 'ines-hartwig'], ['19:30', 'birch-whisk-ritual', 'malte-soerensen']],
    6 => [['10:00', 'elbe-plunge-course', 'joost-de-vries'], ['14:00', 'aufguss-ritual', 'ines-hartwig'], ['16:00', 'birch-whisk-ritual', 'malte-soerensen'], ['19:00', 'silent-sauna-evening', 'ines-hartwig']],
    7 => [['10:00', 'breath-and-cold', 'frieda-lamm'], ['12:00', 'aufguss-ritual', 'malte-soerensen'], ['18:00', 'silent-sauna-evening', 'ines-hartwig']],
];
$slots = new Slots();
if (!$slots->all()) {
    foreach ($week as $day => $items) {
        foreach ($items as [$time, $class, $host]) {
            $slots->save(['class_id' => $classIds[$class], 'instructor_id' => $hostIds[$host], 'weekday' => $day, 'start_time' => $time . ':00', 'capacity' => 0, 'active' => 1]);
        }
    }
}
WP_CLI::success(count($classIds) . ' classes, ' . count($hostIds) . ' hosts, ' . count($slots->all()) . ' weekly slots.');
