<?php
/*
Plugin Name: Glut SEO basics
Description: Meta description, Open Graph, robots rules and LocalBusiness and Event structured data without a heavy SEO plugin.
*/

function glut_seo_description(): string
{
    if (is_singular()) {
        $id = get_queried_object_id();
        $custom = get_post_meta($id, 'glut_description', true);
        if ($custom) {
            return $custom;
        }
        $excerpt = get_post_field('post_excerpt', $id);
        if ($excerpt) {
            return wp_strip_all_tags($excerpt);
        }
        $lead = get_post_meta($id, 'glut_lead', true);
        if ($lead) {
            return $lead;
        }
    }
    return get_bloginfo('description');
}

add_filter('pre_get_document_title', function (string $title) {
    if (is_front_page()) {
        return 'Glut Sauna & Kaltbad: wood-fired sauna and Elbe plunge in Hamburg-Altona';
    }
    if (is_singular('glut_class')) {
        return single_post_title('', false) . ' at Glut, sauna classes in Hamburg-Altona';
    }
    return $title;
});
add_filter('document_title_separator', fn() => '·');

add_action('wp_head', function () {
    $description = glut_seo_description();
    $url = is_singular() ? get_permalink() : home_url(add_query_arg([]));
    $image = '';
    $map = get_option('glut_media', []);
    if (!empty($map['steam-leil'])) {
        $image = wp_get_attachment_image_url((int) $map['steam-leil'], 'glut-wide');
    }
    if (is_singular() && ($picture = get_post_meta(get_queried_object_id(), 'glut_picture', true)) && !empty($map[$picture])) {
        $image = wp_get_attachment_image_url((int) $map[$picture], 'glut-wide');
    }
    printf("<meta name=\"description\" content=\"%s\">\n", esc_attr($description));
    printf("<meta property=\"og:type\" content=\"website\">\n<meta property=\"og:site_name\" content=\"%s\">\n", esc_attr(get_bloginfo('name')));
    printf("<meta property=\"og:title\" content=\"%s\">\n", esc_attr(wp_get_document_title()));
    printf("<meta property=\"og:description\" content=\"%s\">\n", esc_attr($description));
    printf("<meta property=\"og:url\" content=\"%s\">\n", esc_url($url));
    if ($image) {
        printf("<meta property=\"og:image\" content=\"%s\">\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n", esc_url($image));
    }
    if (is_front_page() || is_page('visit')) {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'HealthClub',
            'name' => 'Glut Sauna & Kaltbad',
            'description' => $description,
            'url' => home_url('/'),
            'image' => $image,
            'email' => 'hello@glut.test',
            'priceRange' => '€€',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'Grosse Elbstrasse 212',
                'postalCode' => '22767',
                'addressLocality' => 'Hamburg',
                'addressCountry' => 'DE',
            ],
            'openingHoursSpecification' => [
                ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '07:00', 'closes' => '22:00'],
                ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday', 'Sunday'], 'opens' => '09:00', 'closes' => '22:00'],
            ],
        ];
        printf("<script type=\"application/ld+json\">%s</script>\n", wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    if (is_page('timetable') && class_exists('Glut\\Classes\\Plugin')) {
        $days = Glut\Classes\Plugin::instance()->timetable()->days(wp_date('Y-m-d'), 7);
        $events = [];
        foreach ($days as $day) {
            foreach ($day['sessions'] as $s) {
                $events[] = [
                    '@type' => 'Event',
                    'name' => $s['class'],
                    'startDate' => $s['starts'],
                    'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                    'eventStatus' => 'https://schema.org/EventScheduled',
                    'location' => ['@type' => 'Place', 'name' => 'Glut Sauna & Kaltbad', 'address' => 'Grosse Elbstrasse 212, 22767 Hamburg'],
                    'url' => $s['class_url'],
                    'offers' => ['@type' => 'Offer', 'url' => home_url('/passes/'), 'availability' => $s['left'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut'],
                ];
            }
        }
        printf("<script type=\"application/ld+json\">%s</script>\n", wp_json_encode(['@context' => 'https://schema.org', '@graph' => array_slice($events, 0, 30)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}, 2);

add_filter('wp_robots', function (array $robots) {
    if (function_exists('is_checkout') && (is_cart() || is_checkout() || is_account_page()) || is_page('members')) {
        $robots['noindex'] = true;
        $robots['follow'] = true;
    }
    return $robots;
});

add_filter('robots_txt', function (string $output) {
    return $output . "Disallow: /cart/\nDisallow: /checkout/\nDisallow: /account/\nDisallow: /members/\nSitemap: " . home_url('/wp-sitemap.xml') . "\n";
}, 10, 1);

add_filter('wp_sitemaps_post_types', function (array $types) {
    unset($types['product']);
    return $types;
});
