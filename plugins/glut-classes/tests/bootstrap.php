<?php

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require getenv('WP_ROOT') ?: '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once __DIR__ . '/GlutFixtures.php';

$GLOBALS['glut_test_mail'] = [];
add_filter('pre_wp_mail', static function ($short, array $atts) {
    $GLOBALS['glut_test_mail'][] = $atts;
    return true;
}, 10, 2);
