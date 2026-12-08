<?php

namespace Glut\Classes\Service;

use DateTimeImmutable;
use DateTimeZone;
use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Ledger;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Throwable;

defined('ABSPATH') || exit;

final class BookingService
{
    private array $outbox = [];

    public function __construct(
        private Sessions $sessions,
        private Bookings $bookings,
        private Ledger $ledger,
        private Memberships $memberships,
        private Policy $policy,
        private Mailer $mailer
    ) {
    }

    public function policy(): Policy
    {
        return $this->policy;
    }

    public function book(int $userId, int $sessionId): object
    {
        return $this->place($userId, $sessionId, false);
    }

    public function bookAtDesk(int $userId, int $sessionId, bool $paidAtDesk): object
    {
        return $this->place($userId, $sessionId, $paidAtDesk);
    }

    public function updateSession(int $sessionId, int $capacity, int $instructorId): int
    {
        $promoted = $this->transaction(function () use ($sessionId, $capacity, $instructorId) {
            $session = $this->sessions->lock($sessionId);
            if (!$session || $session->status !== 'scheduled') {
                throw new BookingError('invalid', __('This session cannot be changed.', 'glut-classes'), 400);
            }
            if ($capacity < 1 || $capacity < $this->sessions->taken($sessionId)) {
                throw new BookingError('over_capacity', __('More people are booked than that. Cancel bookings first.', 'glut-classes'), 400);
            }
            $this->sessions->update($sessionId, ['capacity' => $capacity, 'instructor_id' => $instructorId]);
            $session = $this->sessions->lock($sessionId);
            $count = 0;
            while ($this->promoteNext($session) !== null) {
                $count++;
            }
            return $count;
        });
        $this->flush();
        return $promoted;
    }

    private function place(int $userId, int $sessionId, bool $topUpAtDesk): object
    {
        if ($userId <= 0) {
            throw new BookingError('not_logged_in', __('Log in to book a session.', 'glut-classes'), 401);
        }
        $booking = $this->transaction(function () use ($userId, $sessionId, $topUpAtDesk) {
            $session = $this->sessions->lock($sessionId);
            if (!$session) {
                throw new BookingError('not_found', __('That session does not exist.', 'glut-classes'), 404);
            }
            if (!$this->policy->isOpenForBooking($this->now(), Policy::utc($session->starts_at), $session->status)) {
                throw new BookingError('closed', __('This session is no longer open for booking.', 'glut-classes'));
            }
            $existing = $this->bookings->lockFor($sessionId, $userId);
            if ($existing && in_array($existing->status, Policy::ACTIVE, true)) {
                throw new BookingError('duplicate', __('You already have a place or a waitlist spot in this session.', 'glut-classes'));
            }
            $cost = (int) $session->credits;
            $member = $this->memberships->isActive($userId);
            $balance = $this->ledger->balance($userId, true);
            $hasRoom = $this->policy->hasRoom((int) $session->capacity, $this->sessions->taken($sessionId));
            if ($topUpAtDesk && $hasRoom && !$member && $balance < $cost) {
                $this->ledger->add($userId, $cost - max(0, $balance), 'desk', null, $this->label($session));
                $balance = $this->ledger->balance($userId, true);
            }
            $source = $this->policy->entitlement($member, $balance, $cost);
            if ($source === null) {
                throw new BookingError('no_credits', __('You need a class pack or a membership to book this session.', 'glut-classes'), 402);
            }
            if ($hasRoom) {
                $credits = $source === 'credits' ? $cost : 0;
                $id = $this->bookings->save($sessionId, $userId, Policy::BOOKED, $credits, $source, $existing);
                if ($credits > 0) {
                    $this->ledger->add($userId, -$credits, 'booking', $id, $this->label($session));
                }
                $this->queue('booked', $id);
                return $this->bookings->find($id);
            }
            $id = $this->bookings->save($sessionId, $userId, Policy::WAITLIST, 0, $source, $existing);
            $this->queue('waitlisted', $id);
            return $this->bookings->find($id);
        });
        $this->flush();
        return $booking;
    }

    public function cancel(int $bookingId, int $actingUserId, bool $asStaff = false, ?bool $staffRefund = null, bool $orderRefunded = false): object
    {
        $result = $this->transaction(function () use ($bookingId, $actingUserId, $asStaff, $staffRefund, $orderRefunded) {
            $peek = $this->bookings->find($bookingId);
            if (!$peek || (!$asStaff && (int) $peek->user_id !== $actingUserId)) {
                throw $this->bookingNotFound();
            }
            $session = $this->sessions->lock((int) $peek->session_id);
            $booking = $this->bookings->lock($bookingId);
            if (!$session || !$booking) {
                throw $this->bookingNotFound();
            }
            $startsAt = Policy::utc($session->starts_at);
            $now = $this->now();
            if (!$asStaff && !$this->policy->canCancel($now, $startsAt, $booking->status)) {
                throw new BookingError('not_cancellable', __('This booking can no longer be cancelled.', 'glut-classes'));
            }
            if ($booking->status === Policy::WAITLIST) {
                $this->bookings->update($bookingId, ['status' => Policy::CANCELLED]);
                $this->queue('cancelled', $bookingId, ['refunded' => 0, 'waitlist' => true, 'order' => $orderRefunded]);
                return (object) ['booking' => $this->bookings->find($bookingId), 'refunded' => 0, 'promoted' => null];
            }
            if (!in_array($booking->status, Policy::HOLDS_SPOT, true)) {
                throw new BookingError('not_cancellable', __('This booking is already cancelled.', 'glut-classes'));
            }
            $inTime = $this->policy->refundsOnCancel($now, $startsAt);
            $refund = $asStaff && $staffRefund !== null ? $staffRefund : $inTime;
            $credits = $refund ? (int) $booking->credits_used : 0;
            $this->bookings->update($bookingId, ['status' => $refund || $inTime ? Policy::CANCELLED : Policy::LATE_CANCEL]);
            if ($credits > 0) {
                $this->ledger->add((int) $booking->user_id, $credits, 'refund', $bookingId, $this->label($session));
            }
            $this->queue('cancelled', $bookingId, ['refunded' => $credits, 'waitlist' => false, 'late' => !$refund, 'order' => $orderRefunded]);
            $promoted = $this->promoteNext($session);
            return (object) ['booking' => $this->bookings->find($bookingId), 'refunded' => $credits, 'promoted' => $promoted];
        });
        $this->flush();
        return $result;
    }

    public function releaseUnpaid(int $userId, int $sessionId): bool
    {
        $booking = $this->bookings->findFor($sessionId, $userId);
        $session = $this->sessions->find($sessionId);
        if (!$booking || !$session || !in_array($booking->status, [Policy::BOOKED, Policy::WAITLIST], true) || Policy::utc($session->starts_at) <= $this->now()) {
            return false;
        }
        $this->cancel((int) $booking->id, $userId, true, true, true);
        return true;
    }

    public function markAttendance(int $bookingId, string $status): void
    {
        if (!in_array($status, [Policy::ATTENDED, Policy::NO_SHOW, Policy::BOOKED], true)) {
            throw new BookingError('invalid', __('Unknown attendance status.', 'glut-classes'), 400);
        }
        $booking = $this->bookings->find($bookingId);
        if (!$booking || !in_array($booking->status, Policy::HOLDS_SPOT, true)) {
            throw new BookingError('invalid', __('Only confirmed bookings can be marked.', 'glut-classes'), 400);
        }
        $this->bookings->update($bookingId, ['status' => $status]);
    }

    public function cancelSession(int $sessionId): int
    {
        $count = $this->transaction(function () use ($sessionId) {
            $session = $this->sessions->lock($sessionId);
            if (!$session || $session->status !== 'scheduled') {
                throw new BookingError('invalid', __('This session cannot be cancelled.', 'glut-classes'), 400);
            }
            $this->sessions->setStatus($sessionId, 'cancelled');
            $count = 0;
            foreach ($this->bookings->forSession($sessionId) as $booking) {
                if (!in_array($booking->status, Policy::ACTIVE, true)) {
                    continue;
                }
                $this->bookings->update((int) $booking->id, ['status' => Policy::CANCELLED]);
                if ((int) $booking->credits_used > 0 && $booking->status !== Policy::WAITLIST) {
                    $this->ledger->add((int) $booking->user_id, (int) $booking->credits_used, 'refund', (int) $booking->id, sprintf(__('%s, cancelled by the house', 'glut-classes'), $this->label($session)));
                }
                $this->queue('session_cancelled', (int) $booking->id);
                $count++;
            }
            return $count;
        });
        $this->flush();
        return $count;
    }

    private function promoteNext(object $session): ?int
    {
        if (!$this->policy->canPromote($this->now(), Policy::utc($session->starts_at))) {
            return null;
        }
        if (!$this->policy->hasRoom((int) $session->capacity, $this->sessions->taken((int) $session->id))) {
            return null;
        }
        $cost = (int) $session->credits;
        foreach ($this->bookings->waitlist((int) $session->id, true) as $candidate) {
            $userId = (int) $candidate->user_id;
            $source = $this->policy->entitlement(
                $this->memberships->isActive($userId),
                $this->ledger->balance($userId, true),
                $cost
            );
            if ($source === null) {
                if (empty($candidate->skipped_at)) {
                    $this->bookings->update((int) $candidate->id, ['skipped_at' => current_time('mysql', true)]);
                    $this->queue('skipped', (int) $candidate->id, ['cost' => $cost]);
                }
                continue;
            }
            $credits = $source === 'credits' ? $cost : 0;
            $this->bookings->update((int) $candidate->id, [
                'status' => Policy::BOOKED,
                'credits_used' => $credits,
                'source' => $source,
            ]);
            if ($credits > 0) {
                $this->ledger->add($userId, -$credits, 'promotion', (int) $candidate->id, $this->label($session));
            }
            $this->queue('promoted', (int) $candidate->id);
            return (int) $candidate->id;
        }
        return null;
    }

    private function bookingNotFound(): BookingError
    {
        return new BookingError('not_found', __('That booking does not exist.', 'glut-classes'), 404);
    }

    private function label(object $session): string
    {
        return sprintf(
            '%s, %s',
            html_entity_decode(get_the_title((int) $session->class_id), ENT_QUOTES, 'UTF-8'),
            wp_date('D j M, ' . (get_option('time_format') ?: 'H:i'), strtotime($session->starts_at . ' UTC'))
        );
    }

    private function transaction(callable $work)
    {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        try {
            $result = $work();
            $wpdb->query('COMMIT');
            return $result;
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            $this->outbox = [];
            throw $error;
        }
    }

    private function queue(string $type, int $bookingId, array $context = []): void
    {
        $this->outbox[] = [$type, $bookingId, $context];
    }

    private function flush(): void
    {
        $outbox = $this->outbox;
        $this->outbox = [];
        foreach ($outbox as [$type, $bookingId, $context]) {
            $this->mailer->bookingEvent($type, $bookingId, $context);
        }
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
