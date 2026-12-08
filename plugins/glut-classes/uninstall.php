<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

if (!get_option('glut_classes_delete_data')) {
    return;
}

global $wpdb;
foreach (['glut_slots', 'glut_sessions', 'glut_bookings', 'glut_ledger'] as $table) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
}
delete_option('glut_classes_db_version');
delete_option('glut_classes_settings');
delete_metadata('user', 0, 'glut_member_until', '', true);
delete_metadata('user', 0, 'glut_member_plan', '', true);
delete_metadata('user', 0, 'glut_member_notice_for', '', true);
remove_role('glut_desk');
$admin = get_role('administrator');
if ($admin) {
    $admin->remove_cap('glut_manage');
}
