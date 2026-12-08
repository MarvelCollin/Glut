<?php

namespace Glut\Classes\Service;

defined('ABSPATH') || exit;

final class Memberships
{
    public const UNTIL = 'glut_member_until';
    public const PLAN = 'glut_member_plan';
    public const NOTICE = 'glut_member_notice_for';

    public function until(int $userId): ?string
    {
        $until = get_user_meta($userId, self::UNTIL, true);
        return is_string($until) && $until !== '' ? $until : null;
    }

    public function isActive(int $userId, ?string $nowUtc = null): bool
    {
        $until = $this->until($userId);
        return $until !== null && $until > ($nowUtc ?? current_time('mysql', true));
    }

    public function extend(int $userId, int $days, string $plan): string
    {
        $now = current_time('mysql', true);
        $base = $this->isActive($userId, $now) ? $this->until($userId) : $now;
        $until = gmdate('Y-m-d H:i:s', strtotime($base . ' UTC') + $days * DAY_IN_SECONDS);
        update_user_meta($userId, self::UNTIL, $until);
        update_user_meta($userId, self::PLAN, sanitize_text_field($plan));
        delete_user_meta($userId, self::NOTICE);
        return $until;
    }

    public function shorten(int $userId, int $days): void
    {
        $until = $this->until($userId);
        if ($until === null) {
            return;
        }
        update_user_meta($userId, self::UNTIL, gmdate('Y-m-d H:i:s', strtotime($until . ' UTC') - $days * DAY_IN_SECONDS));
    }

    public function plan(int $userId): string
    {
        return (string) get_user_meta($userId, self::PLAN, true);
    }

    public function endingBetween(string $fromUtc, string $toUtc): array
    {
        return get_users([
            'meta_query' => [[
                'key' => self::UNTIL,
                'value' => [$fromUtc, $toUtc],
                'compare' => 'BETWEEN',
                'type' => 'DATETIME',
            ]],
            'fields' => ['ID'],
            'number' => 500,
        ]);
    }
}
