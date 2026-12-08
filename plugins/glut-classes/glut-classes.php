<?php
/**
 * Plugin Name:       Glut Classes
 * Description:       Weekly class timetable, bookings with waitlist and cancellation cutoff, class packs and memberships sold through WooCommerce, member area, attendance and reminder emails.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Marvel Collin
 * License:           GPL-2.0-or-later
 * Text Domain:       glut-classes
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('GLUT_CLASSES_VERSION', '1.0.1');
define('GLUT_CLASSES_FILE', __FILE__);
define('GLUT_CLASSES_DIR', plugin_dir_path(__FILE__));
define('GLUT_CLASSES_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Glut\\Classes\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = GLUT_CLASSES_DIR . 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($path)) {
        require $path;
    }
});

register_activation_hook(__FILE__, [Glut\Classes\Install\Schema::class, 'activate']);
register_deactivation_hook(__FILE__, [Glut\Classes\Install\Schema::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    Glut\Classes\Plugin::instance()->boot();
});
