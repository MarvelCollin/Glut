<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#13100e">
<link rel="icon" href="<?php echo esc_url(get_theme_file_uri('assets/img/icon.svg')); ?>" type="image/svg+xml">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e('Skip to content', 'glut'); ?></a>
<header class="site-header" data-header>
    <a class="brand" href="<?php echo esc_url(home_url('/')); ?>" data-brand>
        <span aria-hidden="true">Glut</span><span class="screen-reader-text"><?php esc_html_e('Glut Sauna & Kaltbad, home', 'glut'); ?></span>
    </a>
    <nav class="nav" aria-label="<?php esc_attr_e('Main', 'glut'); ?>">
        <ul class="nav__list">
            <?php foreach (glut_menu_items() as $item) : ?>
                <li><a class="nav__link" href="<?php echo esc_url($item['url']); ?>"><?php echo glut_roll($item['label']); ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <a class="btn btn--accent nav__book" href="<?php echo esc_url(home_url('/timetable/')); ?>"><?php echo glut_roll(__('Book a place', 'glut')); ?></a>
    <button class="nav__toggle" type="button" aria-expanded="false" aria-controls="menu-panel" data-menu-toggle data-close-label="<?php esc_attr_e('Close', 'glut'); ?>"><?php esc_html_e('Menu', 'glut'); ?></button>
</header>
<div class="menu-panel" id="menu-panel" hidden data-menu-panel>
    <nav aria-label="<?php esc_attr_e('Main', 'glut'); ?>">
        <ul>
            <li><a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Home', 'glut'); ?></a></li>
            <?php foreach (glut_menu_items() as $item) : ?>
                <li><a href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['label']); ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <p><?php esc_html_e('Grosse Elbstrasse 212, 22767 Hamburg. Open daily from 7:00, weekends from 9:00.', 'glut'); ?></p>
</div>
<main id="main" class="site-main">
