<?php

namespace Glut\Classes\Data;

use Glut\Classes\Domain\Policy;
use Glut\Classes\Install\Schema;

defined('ABSPATH') || exit;

final class Bookings
{
    private string $table;
    private string $sessions;

    public function __construct()
    {
        $this->table = Schema::tables()['bookings'];
        $this->sessions = Schema::tables()['sessions'];
    }

    public function find(int $id): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)) ?: null;
    }

    public function lock(int $id): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d FOR UPDATE", $id)) ?: null;
    }

    public function findFor(int $sessionId, int $userId): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE session_id = %d AND user_id = %d",
            $sessionId,
            $userId
        )) ?: null;
    }

    public function lockFor(int $sessionId, int $userId): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE session_id = %d AND user_id = %d FOR UPDATE",
            $sessionId,
            $userId
        )) ?: null;
    }

    public function save(int $sessionId, int $userId, string $status, int $credits, string $source, ?object $existing): int
    {
        global $wpdb;
        $now = current_time('mysql', true);
        $row = [
            'status' => $status,
            'credits_used' => $credits,
            'source' => $source,
            'queued_at' => $now,
            'updated_at' => $now,
            'reminded_at' => null,
            'skipped_at' => null,
        ];
        if ($existing) {
            $wpdb->update($this->table, $row, ['id' => (int) $existing->id], ['%s', '%d', '%s', '%s', '%s', null, null], ['%d']);
            return (int) $existing->id;
        }
        $row += ['session_id' => $sessionId, 'user_id' => $userId, 'created_at' => $now];
        unset($row['reminded_at'], $row['skipped_at']);
        $wpdb->insert($this->table, $row, ['%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s']);
        return (int) $wpdb->insert_id;
    }

    public function update(int $id, array $fields): void
    {
        global $wpdb;
        $fields['updated_at'] = current_time('mysql', true);
        $formats = array_map(static fn($value) => is_int($value) ? '%d' : '%s', $fields);
        $wpdb->update($this->table, $fields, ['id' => $id], array_values($formats), ['%d']);
    }

    public function waitlist(int $sessionId, bool $lock = false): array
    {
        global $wpdb;
        $suffix = $lock ? 'FOR UPDATE' : '';
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE session_id = %d AND status = 'waitlist' ORDER BY queued_at ASC, id ASC $suffix",
            $sessionId
        ));
    }

    public function waitlistPosition(object $booking): int
    {
        global $wpdb;
        return 1 + (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE session_id = %d AND status = 'waitlist' AND (queued_at < %s OR (queued_at = %s AND id < %d))",
            (int) $booking->session_id,
            $booking->queued_at,
            $booking->queued_at,
            (int) $booking->id
        ));
    }

    public function forSession(int $sessionId): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT b.*, u.display_name, u.user_email FROM {$this->table} b
             LEFT JOIN {$wpdb->users} u ON u.ID = b.user_id
             WHERE b.session_id = %d
             ORDER BY FIELD(b.status, 'booked', 'attended', 'no_show', 'waitlist', 'late_cancel', 'cancelled'), b.queued_at ASC, b.id ASC",
            $sessionId
        ));
    }

    public function forUser(int $userId, string $direction, int $limit = 20): array
    {
        global $wpdb;
        $now = current_time('mysql', true);
        $compare = $direction === 'upcoming' ? '>=' : '<';
        $order = $direction === 'upcoming' ? 'ASC' : 'DESC';
        $active = "'" . implode("','", Policy::ACTIVE) . "'";
        $statusSql = $direction === 'upcoming' ? "AND b.status IN ($active)" : '';
        return $wpdb->get_results($wpdb->prepare(
            "SELECT b.*, s.class_id, s.instructor_id, s.room_id, s.starts_at, s.ends_at, s.status AS session_status
             FROM {$this->table} b INNER JOIN {$this->sessions} s ON s.id = b.session_id
             WHERE b.user_id = %d AND s.starts_at $compare %s $statusSql
             ORDER BY s.starts_at $order LIMIT %d",
            $userId,
            $now,
            $limit
        ));
    }

    public function statusesFor(int $userId, array $sessionIds): array
    {
        global $wpdb;
        if (!$sessionIds) {
            return [];
        }
        $ids = implode(',', array_map('absint', $sessionIds));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, session_id, status, queued_at FROM {$this->table} WHERE user_id = %d AND session_id IN ($ids)",
            $userId
        ));
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->session_id] = $row;
        }
        return $map;
    }

    public function dueReminders(string $fromUtc, string $toUtc): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT b.* FROM {$this->table} b INNER JOIN {$this->sessions} s ON s.id = b.session_id
             WHERE b.status = 'booked' AND b.reminded_at IS NULL AND s.status = 'scheduled'
             AND s.starts_at > %s AND s.starts_at <= %s",
            $fromUtc,
            $toUtc
        ));
    }

    public function countsByUser(array $userIds): array
    {
        global $wpdb;
        if (!$userIds) {
            return [];
        }
        $ids = implode(',', array_map('absint', $userIds));
        $rows = $wpdb->get_results(
            "SELECT user_id, SUM(status = 'attended') AS attended, SUM(status = 'no_show') AS no_show, SUM(status IN ('booked','waitlist')) AS open
             FROM {$this->table} WHERE user_id IN ($ids) GROUP BY user_id"
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->user_id] = $row;
        }
        return $map;
    }
}
