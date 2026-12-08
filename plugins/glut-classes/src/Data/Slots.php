<?php

namespace Glut\Classes\Data;

use Glut\Classes\Install\Schema;

defined('ABSPATH') || exit;

final class Slots
{
    private string $table;

    public function __construct()
    {
        $this->table = Schema::tables()['slots'];
    }

    public function all(bool $activeOnly = false): array
    {
        global $wpdb;
        $where = $activeOnly ? 'WHERE active = 1' : '';
        return $wpdb->get_results("SELECT * FROM {$this->table} $where ORDER BY weekday ASC, start_time ASC");
    }

    public function find(int $id): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)) ?: null;
    }

    public function save(array $data, int $id = 0): int
    {
        global $wpdb;
        $row = [
            'class_id' => absint($data['class_id']),
            'instructor_id' => absint($data['instructor_id']),
            'weekday' => max(1, min(7, absint($data['weekday']))),
            'start_time' => $data['start_time'],
            'capacity' => $data['capacity'] ? absint($data['capacity']) : null,
            'active' => empty($data['active']) ? 0 : 1,
        ];
        $formats = ['%d', '%d', '%d', '%s', $row['capacity'] === null ? null : '%d', '%d'];
        if ($id) {
            $wpdb->update($this->table, $row, ['id' => $id], $formats, ['%d']);
            return $id;
        }
        $row['created_at'] = current_time('mysql', true);
        $formats[] = '%s';
        $wpdb->insert($this->table, $row, $formats);
        return (int) $wpdb->insert_id;
    }

    public function delete(int $id): void
    {
        global $wpdb;
        $wpdb->delete($this->table, ['id' => $id], ['%d']);
    }
}
