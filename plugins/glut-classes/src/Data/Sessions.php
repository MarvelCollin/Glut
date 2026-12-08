<?php

namespace Glut\Classes\Data;

use Glut\Classes\Domain\Policy;
use Glut\Classes\Install\Schema;

defined('ABSPATH') || exit;

final class Sessions
{
    private string $table;
    private string $bookings;

    public function __construct()
    {
        $this->table = Schema::tables()['sessions'];
        $this->bookings = Schema::tables()['bookings'];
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

    public function insert(array $row): int
    {
        global $wpdb;
        $row['created_at'] = current_time('mysql', true);
        $wpdb->insert($this->table, $row, $this->formats($row));
        return (int) $wpdb->insert_id;
    }

    public function insertIgnore(array $row): bool
    {
        global $wpdb;
        $row['created_at'] = current_time('mysql', true);
        $columns = implode(', ', array_keys($row));
        $placeholders = implode(', ', $this->formats($row));
        $sql = $wpdb->prepare("INSERT IGNORE INTO {$this->table} ($columns) VALUES ($placeholders)", array_values($row));
        return (bool) $wpdb->query($sql);
    }

    public function setStatus(int $id, string $status): void
    {
        global $wpdb;
        $wpdb->update($this->table, ['status' => $status], ['id' => $id], ['%s'], ['%d']);
    }

    public function update(int $id, array $fields): void
    {
        global $wpdb;
        $wpdb->update($this->table, $fields, ['id' => $id], $this->formats($fields), ['%d']);
    }

    public function between(string $fromUtc, string $toUtc, bool $includeCancelled = false): array
    {
        global $wpdb;
        $holds = "'" . implode("','", Policy::HOLDS_SPOT) . "'";
        $statusSql = $includeCancelled ? '' : "AND s.status = 'scheduled'";
        return $wpdb->get_results($wpdb->prepare(
            "SELECT s.*,
                (SELECT COUNT(*) FROM {$this->bookings} b WHERE b.session_id = s.id AND b.status IN ($holds)) AS taken,
                (SELECT COUNT(*) FROM {$this->bookings} b WHERE b.session_id = s.id AND b.status = 'waitlist') AS waiting
             FROM {$this->table} s
             WHERE s.starts_at >= %s AND s.starts_at < %s $statusSql
             ORDER BY s.starts_at ASC, s.id ASC",
            $fromUtc,
            $toUtc
        ));
    }

    public function taken(int $sessionId): int
    {
        global $wpdb;
        $holds = "'" . implode("','", Policy::HOLDS_SPOT) . "'";
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->bookings} WHERE session_id = %d AND status IN ($holds)",
            $sessionId
        ));
    }

    private function formats(array $row): array
    {
        return array_map(static fn($value) => is_int($value) ? '%d' : '%s', $row);
    }
}
