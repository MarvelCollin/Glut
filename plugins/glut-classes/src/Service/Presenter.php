<?php

namespace Glut\Classes\Service;

use Glut\Classes\Content\PostTypes;
use Glut\Classes\Domain\Policy;

defined('ABSPATH') || exit;

final class Presenter
{
    private array $titles = [];

    public function __construct(private Policy $policy)
    {
    }

    public function session(object $session, ?object $mine = null, ?int $position = null): array
    {
        $starts = strtotime($session->starts_at . ' UTC');
        $ends = strtotime($session->ends_at . ' UTC');
        $capacity = (int) $session->capacity;
        $taken = (int) ($session->taken ?? 0);
        $room = $session->room_id ? get_term((int) $session->room_id, PostTypes::ROOM) : null;
        $freeUntil = $this->policy->freeCancellationUntil(Policy::utc($session->starts_at))->getTimestamp();
        return [
            'id' => (int) $session->id,
            'class' => $this->title((int) $session->class_id),
            'class_id' => (int) $session->class_id,
            'class_url' => get_permalink((int) $session->class_id),
            'summary' => wp_strip_all_tags(get_the_excerpt((int) $session->class_id)),
            'host' => $session->instructor_id ? $this->title((int) $session->instructor_id) : '',
            'room' => $room && !is_wp_error($room) ? ($room->description ? sprintf('%s (%s)', $room->name, $room->description) : $room->name) : '',
            'starts' => gmdate('c', $starts),
            'day' => wp_date('Y-m-d', $starts),
            'day_label' => wp_date(_x('l j F', 'timetable day heading', 'glut-classes'), $starts),
            'time' => wp_date(get_option('time_format') ?: 'H:i', $starts),
            'ends_time' => wp_date(get_option('time_format') ?: 'H:i', $ends),
            'minutes' => (int) round(($ends - $starts) / 60),
            'capacity' => $capacity,
            'taken' => $taken,
            'left' => max(0, $capacity - $taken),
            'waiting' => (int) ($session->waiting ?? 0),
            'credits' => (int) $session->credits,
            'status' => $session->status,
            'refundable_now' => time() <= $freeUntil,
            'free_cancel_until' => wp_date('D j M, ' . (get_option('time_format') ?: 'H:i'), $freeUntil),
            'mine' => $mine ? [
                'booking_id' => (int) $mine->id,
                'status' => $mine->status,
                'position' => $position,
            ] : null,
        ];
    }

    public function title(int $postId): string
    {
        if (!isset($this->titles[$postId])) {
            $this->titles[$postId] = html_entity_decode(get_the_title($postId), ENT_QUOTES, 'UTF-8');
        }
        return $this->titles[$postId];
    }

    public function statusLabel(string $status): string
    {
        $labels = [
            Policy::BOOKED => __('Booked', 'glut-classes'),
            Policy::WAITLIST => __('Waitlist', 'glut-classes'),
            Policy::CANCELLED => __('Cancelled', 'glut-classes'),
            Policy::LATE_CANCEL => __('Late cancel', 'glut-classes'),
            Policy::ATTENDED => __('Attended', 'glut-classes'),
            Policy::NO_SHOW => __('No show', 'glut-classes'),
        ];
        return $labels[$status] ?? $status;
    }

    public function reasonLabel(string $reason): string
    {
        $labels = [
            'purchase' => __('Bought', 'glut-classes'),
            'booking' => __('Booked a session', 'glut-classes'),
            'promotion' => __('Moved up from the waitlist', 'glut-classes'),
            'refund' => __('Returned on cancellation', 'glut-classes'),
            'adjustment' => __('Adjusted by the desk', 'glut-classes'),
            'desk' => __('Paid at the desk', 'glut-classes'),
            'revoke' => __('Order refunded', 'glut-classes'),
        ];
        return $labels[$reason] ?? $reason;
    }
}
