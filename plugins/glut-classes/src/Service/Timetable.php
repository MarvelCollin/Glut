<?php

namespace Glut\Classes\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Glut\Classes\Commerce\SessionCheckout;
use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Ledger;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Domain\Policy;

defined('ABSPATH') || exit;

final class Timetable
{
    public function __construct(
        private Sessions $sessions,
        private Bookings $bookings,
        private Ledger $ledger,
        private Memberships $memberships,
        private Presenter $presenter,
        private Policy $policy
    ) {
    }

    public static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public function days(string $from, int $days, int $userId = 0, int $classId = 0): array
    {
        $zone = wp_timezone();
        $start = self::isDate($from) ? DateTimeImmutable::createFromFormat('!Y-m-d', $from, $zone) : new DateTimeImmutable('today', $zone);
        $days = max(1, min(14, $days));
        $end = $start->add(new DateInterval('P' . $days . 'D'));
        $utc = new DateTimeZone('UTC');
        $rows = $this->sessions->between(
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $end->setTimezone($utc)->format('Y-m-d H:i:s')
        );
        $mine = $userId ? $this->bookings->statusesFor($userId, array_map(static fn($r) => (int) $r->id, $rows)) : [];
        $grouped = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->add(new DateInterval('P' . $i . 'D'));
            $grouped[$date->format('Y-m-d')] = [
                'date' => $date->format('Y-m-d'),
                'label' => wp_date(_x('l j F', 'timetable day heading', 'glut-classes'), $date->getTimestamp()),
                'short' => wp_date(_x('D', 'short weekday', 'glut-classes'), $date->getTimestamp()),
                'number' => $date->format('j'),
                'sessions' => [],
            ];
        }
        $nowUtc = current_time('mysql', true);
        $member = $userId && $this->memberships->isActive($userId);
        $balance = $userId ? $this->ledger->balance($userId) : 0;
        foreach ($rows as $row) {
            if ($classId && (int) $row->class_id !== $classId) {
                continue;
            }
            $booking = $mine[(int) $row->id] ?? null;
            if ($booking && !in_array($booking->status, Policy::ACTIVE, true)) {
                $booking = null;
            }
            $position = $booking && $booking->status === Policy::WAITLIST ? $this->bookings->waitlistPosition($booking) : null;
            $item = $this->presenter->session($row, $booking, $position);
            $item['past'] = $row->starts_at <= $nowUtc;
            $item['covered'] = $member || $balance >= $item['credits'];
            $item['offer'] = $item['covered'] || $item['past'] ? null : SessionCheckout::offer($item['id'], $item['credits'] - max(0, $balance));
            if (isset($grouped[$item['day']])) {
                $grouped[$item['day']]['sessions'][] = $item;
            }
        }
        return array_values($grouped);
    }

    public function account(int $userId): array
    {
        $member = $this->memberships->isActive($userId);
        $upcoming = [];
        foreach ($this->bookings->forUser($userId, 'upcoming') as $row) {
            $position = $row->status === Policy::WAITLIST ? $this->bookings->waitlistPosition($row) : null;
            $session = (object) [
                'id' => $row->session_id,
                'class_id' => $row->class_id,
                'instructor_id' => $row->instructor_id,
                'room_id' => $row->room_id,
                'starts_at' => $row->starts_at,
                'ends_at' => $row->ends_at,
                'capacity' => 0,
                'credits' => $row->credits_used,
                'status' => $row->session_status,
            ];
            $item = $this->presenter->session($session, $row, $position);
            $item['refundable'] = $row->status === Policy::BOOKED
                && $this->policy->refundsOnCancel(new DateTimeImmutable('now', new DateTimeZone('UTC')), Policy::utc($row->starts_at));
            $upcoming[] = $item;
        }
        $past = [];
        foreach ($this->bookings->forUser($userId, 'past', 10) as $row) {
            $past[] = [
                'class' => $this->presenter->title((int) $row->class_id),
                'when' => wp_date('D j M, ' . (get_option('time_format') ?: 'H:i'), strtotime($row->starts_at . ' UTC')),
                'status' => $row->status,
                'status_label' => $this->presenter->statusLabel($row->status),
            ];
        }
        $history = [];
        foreach ($this->ledger->history($userId) as $entry) {
            $history[] = [
                'delta' => (int) $entry->delta,
                'reason' => $this->presenter->reasonLabel($entry->reason),
                'when' => wp_date(wp_date('Y', strtotime($entry->created_at . ' UTC')) === wp_date('Y') ? 'j M' : 'j M Y', strtotime($entry->created_at . ' UTC')),
                'note' => $entry->note,
            ];
        }
        $until = $this->memberships->until($userId);
        return [
            'credits' => $this->ledger->balance($userId),
            'member' => $member,
            'member_until' => $until ? wp_date(get_option('date_format') ?: 'j F Y', strtotime($until . ' UTC')) : null,
            'member_plan' => $this->memberships->plan($userId),
            'upcoming' => $upcoming,
            'past' => $past,
            'history' => $history,
        ];
    }
}
