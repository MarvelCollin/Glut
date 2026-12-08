<?php

namespace Glut\Classes\Data;

use Glut\Classes\Install\Schema;

defined('ABSPATH') || exit;

final class Ledger
{
    private string $table;

    public function __construct()
    {
        $this->table = Schema::tables()['ledger'];
    }

    public function balance(int $userId, bool $lock = false): int
    {
        global $wpdb;
        $suffix = $lock ? 'FOR UPDATE' : '';
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(delta), 0) FROM {$this->table} WHERE user_id = %d $suffix",
            $userId
        ));
    }

    public function add(int $userId, int $delta, string $reason, ?int $refId = null, string $note = ''): int
    {
        global $wpdb;
        $wpdb->insert($this->table, [
            'user_id' => $userId,
            'delta' => $delta,
            'reason' => sanitize_key($reason),
            'ref_id' => $refId,
            'note' => mb_substr(sanitize_text_field($note), 0, 190),
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql', true),
        ], ['%d', '%d', '%s', $refId === null ? null : '%d', '%s', '%d', '%s']);
        return (int) $wpdb->insert_id;
    }

    public function history(int $userId, int $limit = 12): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d",
            $userId,
            $limit
        ));
    }

    public function balances(array $userIds): array
    {
        global $wpdb;
        if (!$userIds) {
            return [];
        }
        $ids = implode(',', array_map('absint', $userIds));
        $rows = $wpdb->get_results("SELECT user_id, SUM(delta) AS balance FROM {$this->table} WHERE user_id IN ($ids) GROUP BY user_id");
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->user_id] = (int) $row->balance;
        }
        return $map;
    }

    public function userIds(): array
    {
        global $wpdb;
        return array_map('intval', $wpdb->get_col("SELECT DISTINCT user_id FROM {$this->table}"));
    }
}
