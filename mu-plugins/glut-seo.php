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
    printf("<meta property=\"og:locale\" content=\"%s\">\n", esc_attr(get_locale()));
    printf("<meta property=\"og:type\" content=\"website\">\n<meta property=\"og:site_name\" content=\"%s\">\n", esc_attr(get_bloginfo('name')));
    printf("<meta property=\"og:title\" content=\"%s\">\n", esc_attr(wp_get_document_title()));
    printf("<meta property=\"og:description\" content=\"%s\">\n", esc_attr($description));
    printf("<meta property=\"og:url\" content=\"%s\">\n", esc_url($url));
    if ($image) {
        printf("<meta property=\"og:image\" content=\"%s\">\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n", esc_url($image));
    }
    if (is_front_page() || is_page('visit')) {
        glut_seo_json(array_merge(['@context' => 'https://schema.org'], glut_seo_business($description, $image)));
    }
    if (is_page('timetable') && class_exists('Glut\\Classes\\Plugin')) {
        glut_seo_json(['@context' => 'https://schema.org', '@graph' => glut_seo_events($image)]);
    }
    if (is_page('passes') && function_exists('wc_get_products')) {
        glut_seo_json(['@context' => 'https://schema.org', '@graph' => glut_seo_passes($image)]);
    }
    if (is_singular('glut_class')) {
        glut_seo_json([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Timetable', 'item' => home_url('/timetable/')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => single_post_title('', false), 'item' => get_permalink()],
            ],
        ]);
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
    $private = "Disallow: /cart/\nDisallow: /checkout/\nDisallow: /account/\nDisallow: /members/\n";
    $group = strpos($output, "User-agent: *\n");
    if ($group === false) {
        return "User-agent: *\n" . $private . "\n" . $output;
    }
    $end = strpos($output, "\n\n", $group);
    return $end === false ? $output . $private : substr($output, 0, $end + 1) . $private . substr($output, $end + 1);
}, 99, 1);

add_filter('wp_sitemaps_post_types', function (array $types) {
    unset($types['product']);
    return $types;
});

add_filter('wp_sitemaps_taxonomies', function (array $taxonomies) {
    unset($taxonomies['product_cat'], $taxonomies['product_tag']);
    return $taxonomies;
});

function glut_seo_json(array $data): void
{
    printf("<script type=\"application/ld+json\">%s</script>\n", wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function glut_seo_address(): array
{
    return [
        '@type' => 'PostalAddress',
        'streetAddress' => 'Grosse Elbstrasse 212',
        'postalCode' => '22767',
        'addressLocality' => 'Hamburg',
        'addressRegion' => 'Hamburg',
        'addressCountry' => 'DE',
    ];
}

function glut_seo_business(string $description, string $image): array
{
    return [
        '@type' => 'HealthClub',
        '@id' => home_url('/#club'),
        'name' => 'Glut Sauna & Kaltbad',
        'description' => $description,
        'url' => home_url('/'),
        'image' => $image,
        'email' => 'hello@glut.test',
        'priceRange' => '€€',
        'currenciesAccepted' => 'EUR',
        'address' => glut_seo_address(),
        'openingHoursSpecification' => [
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '07:00', 'closes' => '22:00'],
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday', 'Sunday'], 'opens' => '09:00', 'closes' => '22:00'],
        ],
    ];
}

function glut_seo_picture(int $postId, string $fallback): string
{
    $map = get_option('glut_media', []);
    $picture = get_post_meta($postId, 'glut_picture', true);
    if ($picture && !empty($map[$picture])) {
        return (string) wp_get_attachment_image_url((int) $map[$picture], 'glut-wide');
    }
    return $fallback;
}

function glut_seo_events(string $image): array
{
    $single = Glut\Classes\Commerce\SessionCheckout::singleProductId();
    $product = $single ? wc_get_product($single) : null;
    $unit = $product ? (float) $product->get_price() : 0.0;
    $place = ['@type' => 'Place', 'name' => 'Glut Sauna & Kaltbad', 'address' => glut_seo_address()];
    $organizer = ['@type' => 'Organization', 'name' => 'Glut Sauna & Kaltbad', 'url' => home_url('/')];
    $events = [];
    foreach (Glut\Classes\Plugin::instance()->timetable()->days(wp_date('Y-m-d'), 7) as $day) {
        foreach ($day['sessions'] as $s) {
            if (!empty($s['past'])) {
                continue;
            }
            $event = [
                '@type' => 'Event',
                'name' => $s['class'],
                'description' => $s['summary'],
                'image' => glut_seo_picture((int) $s['class_id'], $image),
                'startDate' => $s['starts'],
                'endDate' => gmdate('c', strtotime($s['starts']) + 60 * (int) $s['minutes']),
                'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                'eventStatus' => 'https://schema.org/EventScheduled',
                'location' => $place,
                'organizer' => $organizer,
                'url' => $s['class_url'],
                'maximumAttendeeCapacity' => (int) $s['capacity'],
                'remainingAttendeeCapacity' => (int) $s['left'],
                'offers' => [
                    '@type' => 'Offer',
                    'url' => home_url('/passes/'),
                    'price' => number_format($unit * (int) $s['credits'], 2, '.', ''),
                    'priceCurrency' => 'EUR',
                    'availability' => $s['left'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
                ],
            ];
            if ($s['host'] !== '') {
                $event['performer'] = ['@type' => 'Person', 'name' => $s['host']];
            }
            $events[] = $event;
        }
    }
    return array_slice($events, 0, 30);
}

function glut_seo_passes(string $image): array
{
    $items = [];
    foreach (wc_get_products(['status' => 'publish', 'limit' => 20, 'category' => ['passes'], 'orderby' => 'menu_order', 'order' => 'ASC']) as $product) {
        $items[] = [
            '@type' => 'Product',
            'name' => $product->get_name(),
            'description' => wp_strip_all_tags($product->get_short_description() ?: $product->get_description()),
            'image' => $image,
            'brand' => ['@type' => 'Brand', 'name' => 'Glut Sauna & Kaltbad'],
            'offers' => [
                '@type' => 'Offer',
                'url' => home_url('/passes/'),
                'price' => number_format((float) $product->get_price(), 2, '.', ''),
                'priceCurrency' => get_woocommerce_currency(),
                'availability' => 'https://schema.org/InStock',
                'seller' => ['@id' => home_url('/#club')],
            ],
        ];
    }
    return $items;
}

add_filter('wp_sitemaps_posts_query_args', function (array $args, string $postType) {
    if ($postType !== 'page') {
        return $args;
    }
    $private = array_filter(array_map(fn(string $slug) => (int) get_page_by_path($slug)?->ID, ['members']));
    if (function_exists('wc_get_page_id')) {
        foreach (['cart', 'checkout', 'myaccount'] as $page) {
            $private[] = wc_get_page_id($page);
        }
    }
    $args['post__not_in'] = array_merge($args['post__not_in'] ?? [], array_values(array_filter($private, fn(int $id) => $id > 0)));
    return $args;
}, 10, 2);
