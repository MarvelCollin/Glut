<?php

namespace Glut\Classes\Install;

use Glut\Classes\Service\Scheduler;

defined('ABSPATH') || exit;

final class Schema
{
    public const DB_VERSION = '1.2.0';
    public const OPTION = 'glut_classes_db_version';
    public const CAPABILITY = 'glut_manage';

    public static function tables(): array
    {
        global $wpdb;
        return [
            'slots' => $wpdb->prefix . 'glut_slots',
            'sessions' => $wpdb->prefix . 'glut_sessions',
            'bookings' => $wpdb->prefix . 'glut_bookings',
            'ledger' => $wpdb->prefix . 'glut_ledger',
        ];
    }

    public static function activate(): void
    {
        self::install();
        Scheduler::schedule();
        flush_rewrite_rules(false);
    }

    public static function deactivate(): void
    {
        Scheduler::unschedule();
    }

    public static function maybeUpgrade(): void
    {
        if (get_option(self::OPTION) !== self::DB_VERSION) {
            self::install();
        }
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $t = self::tables();

        dbDelta("CREATE TABLE {$t['slots']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  class_id bigint(20) unsigned NOT NULL,
  instructor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  weekday tinyint(1) unsigned NOT NULL,
  start_time time NOT NULL,
  capacity smallint(5) unsigned DEFAULT NULL,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY weekday (weekday, active)
) $charset;");

        dbDelta("CREATE TABLE {$t['sessions']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slot_id bigint(20) unsigned DEFAULT NULL,
  class_id bigint(20) unsigned NOT NULL,
  instructor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  room_id bigint(20) unsigned NOT NULL DEFAULT 0,
  starts_at datetime NOT NULL,
  ends_at datetime NOT NULL,
  capacity smallint(5) unsigned NOT NULL,
  credits tinyint(3) unsigned NOT NULL DEFAULT 1,
  status varchar(20) NOT NULL DEFAULT 'scheduled',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slot_start (slot_id, starts_at),
  KEY starts_at (starts_at, status)
) $charset;");

        dbDelta("CREATE TABLE {$t['bookings']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL,
  credits_used tinyint(3) unsigned NOT NULL DEFAULT 0,
  source varchar(20) NOT NULL DEFAULT 'credits',
  queued_at datetime NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  reminded_at datetime DEFAULT NULL,
  skipped_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY session_user (session_id, user_id),
  KEY user_status (user_id, status),
  KEY session_status (session_id, status, queued_at)
) $charset;");

        dbDelta("CREATE TABLE {$t['ledger']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  delta int(11) NOT NULL,
  reason varchar(30) NOT NULL,
  ref_id bigint(20) unsigned DEFAULT NULL,
  note varchar(190) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id, created_at)
) $charset;");

        self::addRoles();
        update_option(self::OPTION, self::DB_VERSION, false);
    }

    private static function addRoles(): void
    {
        $admin = get_role('administrator');
        if ($admin && !$admin->has_cap(self::CAPABILITY)) {
            $admin->add_cap(self::CAPABILITY);
        }
        if (!get_role('glut_desk')) {
            add_role('glut_desk', __('Front desk', 'glut-classes'), [
                'read' => true,
                self::CAPABILITY => true,
                'list_users' => true,
            ]);
        }
    }
}
