<?php

namespace Glut\Classes\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Glut\Classes\Content\PostTypes;
use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Data\Slots;
use Glut\Classes\Settings;

defined('ABSPATH') || exit;

final class Scheduler
{
    public const GENERATE = 'glut_generate_sessions';
    public const REMIND = 'glut_send_reminders';
    public const RENEWALS = 'glut_renewal_notices';

    public function __construct(
        private Slots $slots,
        private Sessions $sessions,
        private Bookings $bookings,
        private Memberships $memberships,
        private Mailer $mailer
    ) {
    }

    public static function schedule(): void
    {
        if (!wp_next_scheduled(self::GENERATE)) {
            wp_schedule_event(time() + 60, 'daily', self::GENERATE);
        }
        if (!wp_next_scheduled(self::REMIND)) {
            wp_schedule_event(time() + 120, 'hourly', self::REMIND);
        }
        if (!wp_next_scheduled(self::RENEWALS)) {
            wp_schedule_event(time() + 180, 'daily', self::RENEWALS);
        }
    }

    public static function unschedule(): void
    {
        foreach ([self::GENERATE, self::REMIND, self::RENEWALS] as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }

    public function register(): void
    {
        add_action(self::GENERATE, [$this, 'generate']);
        add_action(self::REMIND, [$this, 'sendReminders']);
        add_action(self::RENEWALS, [$this, 'sendRenewalNotices']);
        add_action('init', [self::class, 'schedule']);
    }

    public function generate(?int $days = null): int
    {
        $days = $days ?? Settings::get('horizon_days');
        $zone = wp_timezone();
        $utc = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('today', $zone);
        $created = 0;
        $byDay = [];
        foreach ($this->slots->all(true) as $slot) {
            $byDay[(int) $slot->weekday][] = $slot;
        }
        for ($i = 0; $i < $days; $i++) {
            $date = $today->add(new DateInterval('P' . $i . 'D'));
            foreach ($byDay[(int) $date->format('N')] ?? [] as $slot) {
                $classId = (int) $slot->class_id;
                if (get_post_status($classId) !== 'publish') {
                    continue;
                }
                [$h, $m] = array_map('intval', explode(':', $slot->start_time));
                $start = $date->setTime($h, $m);
                $end = $start->add(new DateInterval('PT' . PostTypes::meta($classId, 'glut_duration') . 'M'));
                $inserted = $this->sessions->insertIgnore([
                    'slot_id' => (int) $slot->id,
                    'class_id' => $classId,
                    'instructor_id' => (int) $slot->instructor_id,
                    'room_id' => PostTypes::room($classId),
                    'starts_at' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
                    'ends_at' => $end->setTimezone($utc)->format('Y-m-d H:i:s'),
                    'capacity' => $slot->capacity ? (int) $slot->capacity : PostTypes::meta($classId, 'glut_capacity'),
                    'credits' => PostTypes::meta($classId, 'glut_credits'),
                ]);
                $created += $inserted ? 1 : 0;
            }
        }
        return $created;
    }

    public function sendReminders(): int
    {
        $now = time();
        $due = $this->bookings->dueReminders(
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + Settings::get('reminder_hours') * HOUR_IN_SECONDS)
        );
        $sent = 0;
        foreach ($due as $booking) {
            $this->bookings->update((int) $booking->id, ['reminded_at' => current_time('mysql', true)]);
            $sent += $this->mailer->bookingEvent('reminder', (int) $booking->id) ? 1 : 0;
        }
        return $sent;
    }

    public function sendRenewalNotices(): int
    {
        $now = time();
        $users = $this->memberships->endingBetween(
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + Settings::get('renewal_notice_days') * DAY_IN_SECONDS)
        );
        $sent = 0;
        foreach ($users as $user) {
            $userId = (int) $user->ID;
            $until = (string) $this->memberships->until($userId);
            if (get_user_meta($userId, Memberships::NOTICE, true) === $until) {
                continue;
            }
            update_user_meta($userId, Memberships::NOTICE, $until);
            $sent += $this->mailer->renewalNotice($userId, $until, $this->renewUrl()) ? 1 : 0;
        }
        return $sent;
    }

    private function renewUrl(): string
    {
        $productId = (int) apply_filters('glut_classes_renewal_product', (int) get_option('glut_membership_product', 0));
        if ($productId && function_exists('wc_get_checkout_url')) {
            return add_query_arg('add-to-cart', $productId, wc_get_checkout_url());
        }
        return Mailer::memberUrl();
    }
}
