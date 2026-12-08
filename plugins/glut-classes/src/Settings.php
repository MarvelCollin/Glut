<?php

namespace Glut\Classes;

defined('ABSPATH') || exit;

final class Settings
{
    public const OPTION = 'glut_classes_settings';

    public static function defaults(): array
    {
        return [
            'cutoff_hours' => 6,
            'reminder_hours' => 24,
            'horizon_days' => 21,
            'renewal_notice_days' => 5,
        ];
    }

    public static function all(): array
    {
        $saved = get_option(self::OPTION, []);
        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function get(string $key): int
    {
        return (int) (self::all()[$key] ?? 0);
    }

    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $limits = [
            'cutoff_hours' => [0, 168],
            'reminder_hours' => [1, 72],
            'horizon_days' => [7, 90],
            'renewal_notice_days' => [1, 30],
        ];
        $clean = [];
        foreach ($limits as $key => [$min, $max]) {
            $value = isset($input[$key]) ? absint($input[$key]) : self::defaults()[$key];
            $clean[$key] = max($min, min($max, $value));
        }
        return $clean;
    }
}
