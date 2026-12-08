<?php
/*
Plugin Name: Glut hardening
Description: Security headers, no XML-RPC, no user enumeration, quieter login errors.
*/

add_filter('xmlrpc_enabled', '__return_false');
add_filter('pings_open', '__return_false');
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
add_filter('the_generator', '__return_empty_string');

add_action('send_headers', function () {
    if (is_admin()) {
        return;
    }
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(self "https://js.stripe.com" "https://www.paypal.com")');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self' https://www.paypal.com https://www.sandbox.paypal.com https://hooks.stripe.com");
    if (is_ssl()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header_remove('X-Powered-By');
    header_remove('X-Pingback');
});

add_action('template_redirect', function () {
    if (!is_user_logged_in() && (isset($_GET['author']) || is_author())) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 0);

add_filter('rest_endpoints', function (array $endpoints) {
    if (!current_user_can('list_users')) {
        unset($endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $endpoints;
});

add_filter('login_errors', fn() => 'The username or password is not right.');
add_filter('wp_sitemaps_add_provider', fn($provider, $name) => $name === 'users' ? false : $provider, 10, 2);

add_action('admin_menu', function () {
    remove_menu_page('edit.php');
    remove_menu_page('edit-comments.php');
}, 999);

add_action('admin_bar_menu', function ($bar) {
    $bar->remove_node('comments');
    $bar->remove_node('new-post');
}, 999);
