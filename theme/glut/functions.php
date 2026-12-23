<?php

defined('ABSPATH') || exit;

define('GLUT_THEME_VERSION', '1.4.8');

add_action('after_setup_theme', function () {
    load_theme_textdomain('glut', get_template_directory() . '/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets']);
    add_theme_support('woocommerce');
    add_theme_support('responsive-embeds');
    register_nav_menus([
        'primary' => __('Header', 'glut'),
        'footer' => __('Footer', 'glut'),
    ]);
    add_image_size('glut-wide', 1800, 1100, true);
    add_image_size('glut-tall', 1000, 1250, true);
    add_image_size('glut-square', 1000, 1000, true);
    add_image_size('glut-card', 900, 600, true);
    add_image_size('glut-wide-small', 1200, 733, true);
    add_image_size('glut-wide-phone', 800, 489, true);
    add_image_size('glut-tall-small', 640, 800, true);
    add_image_size('glut-square-small', 750, 750, true);
});

add_action('wp_enqueue_scripts', function () {
    $uri = get_template_directory_uri();
    wp_enqueue_style('glut', $uri . '/assets/css/site.css', [], GLUT_THEME_VERSION);
    wp_enqueue_script('glut-gsap', $uri . '/assets/vendor/gsap.min.js', [], '3.15.1', ['in_footer' => true, 'strategy' => 'defer']);
    wp_enqueue_script('glut-scrolltrigger', $uri . '/assets/vendor/ScrollTrigger.min.js', ['glut-gsap'], '3.15.1', ['in_footer' => true, 'strategy' => 'defer']);
    wp_enqueue_script('glut-lenis', $uri . '/assets/vendor/lenis.min.js', [], '1.3.30', ['in_footer' => true, 'strategy' => 'defer']);
    wp_enqueue_script('glut', $uri . '/assets/js/site.js', ['glut-gsap', 'glut-scrolltrigger', 'glut-lenis'], GLUT_THEME_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
});

add_action('wp_head', function () {
    $uri = get_template_directory_uri();
    printf('<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url($uri . '/assets/fonts/bebas-neue-latin-400-normal.woff2'));
    printf('<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url($uri . '/assets/fonts/eb-garamond-latin-400-normal.woff2'));
    printf('<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url($uri . '/assets/fonts/eb-garamond-latin-500-normal.woff2'));
    echo "<script>(function(d){d.classList.add('js');if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;d.classList.add('motion');setTimeout(function(){if(!d.classList.contains('is-ready'))d.classList.remove('motion')},5000)})(document.documentElement)</script>\n";
}, 1);

add_action('wp_footer', function () {
    echo "<script>(function(h){if(!h)return;var y=h.offsetHeight/2,s=document.querySelectorAll('[data-ink]'),i,r,hero=document.querySelector('[data-hero]');for(i=0;i<s.length;i++){r=s[i].getBoundingClientRect();if(r.top<=y&&r.bottom>y){h.classList.toggle('is-light',s[i].getAttribute('data-ink')==='light');h.style.setProperty('--header-bg',getComputedStyle(s[i]).backgroundColor);break}}h.classList.toggle('is-solid',hero?hero.getBoundingClientRect().bottom<innerHeight*.55:scrollY>40)})(document.querySelector('[data-header]'))</script>\n";
}, 1);

add_filter('body_class', function (array $classes) {
    if (is_front_page()) {
        $classes[] = 'is-home';
    }
    return $classes;
});

function glut_media(string $slug): int
{
    $map = get_option('glut_media', []);
    return (int) ($map[$slug] ?? 0);
}

function glut_image(string $slug, string $size, array $attr = []): string
{
    $id = glut_media($slug);
    if (!$id) {
        return '';
    }
    return wp_get_attachment_image($id, $size, false, $attr);
}

function glut_caption(string $slug): string
{
    $id = glut_media($slug);
    return $id ? wp_get_attachment_caption($id) : '';
}

function glut_roll(string $text): string
{
    $out = '<span class="roll" aria-hidden="true">';
    $i = 0;
    foreach (mb_str_split($text) as $char) {
        $glyph = $char === ' ' ? '&nbsp;' : esc_html($char);
        $out .= sprintf('<span class="roll__c" style="--i:%d"><span>%s</span><span>%s</span></span>', $i++, $glyph, $glyph);
    }
    return $out . '</span><span class="screen-reader-text">' . esc_html($text) . '</span>';
}

function glut_menu_items(): array
{
    return [
        ['label' => __('Timetable', 'glut'), 'url' => home_url('/timetable/')],
        ['label' => __('Passes', 'glut'), 'url' => home_url('/passes/')],
        ['label' => __('Visit', 'glut'), 'url' => home_url('/visit/')],
        ['label' => is_user_logged_in() ? __('Your bookings', 'glut') : __('Log in', 'glut'), 'url' => home_url('/members/')],
    ];
}

function glut_credits(): array
{
    $credits = get_option('glut_credits', []);
    return is_array($credits) ? $credits : [];
}

add_action('login_enqueue_scripts', function () {
    wp_enqueue_style('glut-login', get_theme_file_uri('assets/css/login.css'), ['login'], GLUT_THEME_VERSION);
});
add_filter('login_headerurl', fn() => home_url('/'));
add_filter('login_headertext', fn() => 'Glut');
add_filter('login_display_language_dropdown', '__return_false');

add_filter('woocommerce_enqueue_styles', function (array $styles) {
    unset($styles['woocommerce-smallscreen']);
    return $styles;
});

add_filter('woocommerce_add_to_cart_redirect', fn() => wc_get_checkout_url());
add_filter('wc_add_to_cart_message_html', '__return_empty_string');
add_filter('woocommerce_cart_item_permalink', '__return_empty_string');
add_filter('woocommerce_order_item_permalink', '__return_false');

add_action('template_redirect', function () {
    if (!function_exists('is_product')) {
        return;
    }
    if (is_shop() || is_product() || is_product_taxonomy()) {
        wp_safe_redirect(home_url('/passes/'), 301);
        exit;
    }
    if (is_cart()) {
        wp_safe_redirect(WC()->cart && !WC()->cart->is_empty() ? wc_get_checkout_url() : home_url('/passes/'));
        exit;
    }
});

add_action('init', function () {
    remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
});
