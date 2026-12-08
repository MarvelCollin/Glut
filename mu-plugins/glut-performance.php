<?php
/*
Plugin Name: Glut performance
Description: WebP sub-sizes, no emoji script, lighter front end for guests.
*/

add_filter('image_editor_output_format', function (array $formats) {
    $formats['image/jpeg'] = 'image/webp';
    $formats['image/png'] = 'image/webp';
    return $formats;
});
add_filter('big_image_size_threshold', fn() => 1920);
add_filter('wp_editor_set_quality', fn($q, $mime) => $mime === 'image/webp' ? 78 : $q, 10, 2);

remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('admin_print_scripts', 'print_emoji_detection_script');
remove_action('admin_print_styles', 'print_emoji_styles');
add_filter('emoji_svg_url', '__return_false');

add_action('wp_enqueue_scripts', function () {
    if (is_admin() || is_user_logged_in()) {
        return;
    }
    if (function_exists('is_woocommerce') && !is_cart() && !is_checkout() && !is_account_page()) {
        foreach (['wc-blocks-style', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'wc-blocks-vendors-style'] as $handle) {
            wp_dequeue_style($handle);
        }
        foreach (['wc-cart-fragments', 'woocommerce', 'wc-add-to-cart', 'sourcebuster-js', 'wc-order-attribution'] as $handle) {
            wp_dequeue_script($handle);
        }
    }
    wp_dequeue_style('wp-block-library');
    wp_dequeue_style('global-styles');
    wp_dequeue_style('classic-theme-styles');
}, 99);


add_action('wp_default_scripts', function (WP_Scripts $scripts) {
    if (is_admin() || !isset($scripts->registered['jquery'])) {
        return;
    }
    $scripts->registered['jquery']->deps = array_diff($scripts->registered['jquery']->deps, ['jquery-migrate']);
    foreach (['jquery', 'jquery-core'] as $handle) {
        $scripts->add_data($handle, 'group', 1);
    }
});

add_action('wp_enqueue_scripts', function () {
    if (!is_admin() && !is_user_logged_in()) {
        wp_dequeue_style('wc-ppcp-mini-cart-buttons');
    }
}, 100);

function glut_unready_payment_sources(): array
{
    static $sources = null;
    if ($sources !== null) {
        return $sources;
    }
    $sources = [];
    $stripe = get_option('woocommerce_stripe_settings', []);
    $stripeKey = ($stripe['testmode'] ?? 'yes') === 'yes' ? ($stripe['test_publishable_key'] ?? '') : ($stripe['publishable_key'] ?? '');
    if ($stripeKey === '') {
        $sources[] = 'woocommerce-gateway-stripe';
        $sources[] = 'js.stripe.com';
    }
    $paypal = get_option('woocommerce_ppcp-gateway_settings', []);
    if (($paypal['enabled'] ?? 'no') !== 'yes') {
        $sources[] = 'woocommerce-paypal-payments';
        $sources[] = 'paypal.com';
    }
    return $sources;
}

add_filter('script_loader_tag', function (string $tag, string $handle, string $src) {
    if (is_admin()) {
        return $tag;
    }
    foreach (glut_unready_payment_sources() as $needle) {
        if (str_contains($src, $needle)) {
            return '';
        }
    }
    return $tag;
}, 10, 3);

add_filter('max_srcset_image_width', fn() => 1400);
add_filter('wp_omit_loading_attr_threshold', fn() => 1);
add_filter('wp_get_loading_optimization_attributes', function (array $attrs, string $tag) {
    static $leadClaimed = false;
    if (is_admin() || $tag !== 'img') {
        return $attrs;
    }
    if (!$leadClaimed) {
        $leadClaimed = true;
        unset($attrs['loading']);
        $attrs['fetchpriority'] = 'high';
        return $attrs;
    }
    unset($attrs['fetchpriority']);
    $attrs['loading'] = 'lazy';
    return $attrs;
}, 10, 2);
