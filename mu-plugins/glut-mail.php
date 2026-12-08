<?php
/*
Plugin Name: Glut mail
Description: Sends all mail through the local Mailpit SMTP server.
*/

add_action('phpmailer_init', function ($mailer) {
    $mailer->isSMTP();
    $mailer->Host = getenv('GLUT_SMTP_HOST') ?: 'mailpit';
    $mailer->Port = (int) (getenv('GLUT_SMTP_PORT') ?: 1025);
    $mailer->SMTPAuth = false;
    $mailer->SMTPAutoTLS = false;
});

add_filter('wp_mail_from', fn() => 'hello@glut.test');
add_filter('wp_mail_from_name', fn() => 'Glut Sauna & Kaltbad');
