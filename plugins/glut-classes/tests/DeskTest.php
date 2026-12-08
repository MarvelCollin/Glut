<?php

use Glut\Classes\Domain\Policy;
use Glut\Classes\Plugin;
use PHPUnit\Framework\TestCase;

final class DeskTest extends TestCase
{
    use GlutFixtures;

    public function test_the_desk_books_a_walk_in_who_paid_at_the_desk_without_leaving_credit_behind(): void
    {
        $session = $this->session(4, 48, 2);
        $guest = $this->member();
        $booking = Plugin::instance()->booking()->bookAtDesk($guest, $session, true);
        $this->assertSame(Policy::BOOKED, $booking->status);
        $this->assertSame(2, (int) $booking->credits_used);
        $this->assertSame(0, $this->balance($guest));
    }

    public function test_the_desk_tops_up_only_what_is_missing(): void
    {
        $session = $this->session(4, 48, 2);
        $regular = $this->member(1);
        Plugin::instance()->booking()->bookAtDesk($regular, $session, true);
        $history = Plugin::instance()->ledger()->history($regular);
        $this->assertSame(1, (int) array_values(array_filter($history, static fn($e) => $e->reason === 'desk'))[0]->delta);
        $this->assertSame(0, $this->balance($regular));
    }

    public function test_the_desk_without_payment_still_needs_credits(): void
    {
        $session = $this->session(4);
        $guest = $this->member();
        $this->assertRefused('no_credits', fn() => Plugin::instance()->booking()->bookAtDesk($guest, $session, false));
        $this->assertSame(0, $this->balance($guest));
    }

    public function test_the_desk_never_charges_for_a_waitlist_place(): void
    {
        $session = $this->session(1);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $guest = $this->member();
        $this->assertRefused('no_credits', fn() => Plugin::instance()->booking()->bookAtDesk($guest, $session, true));
        $this->assertSame(0, $this->balance($guest));
    }

    public function test_adding_places_moves_the_waitlist_up_in_order(): void
    {
        $session = $this->session(1);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $first = Plugin::instance()->booking()->book($this->member(1), $session);
        $second = Plugin::instance()->booking()->book($this->member(1), $session);
        $third = Plugin::instance()->booking()->book($this->member(1), $session);
        $promoted = Plugin::instance()->booking()->updateSession($session, 3, 0);
        $this->assertSame(2, $promoted);
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $first->id)->status);
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $second->id)->status);
        $this->assertSame(Policy::WAITLIST, Plugin::instance()->bookings()->find((int) $third->id)->status);
    }

    public function test_places_cannot_drop_below_the_people_already_booked(): void
    {
        $session = $this->session(3);
        Plugin::instance()->booking()->book($this->member(1), $session);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $this->assertRefused('over_capacity', fn() => Plugin::instance()->booking()->updateSession($session, 1, 0));
        $this->assertSame(3, (int) Plugin::instance()->sessions()->find($session)->capacity);
    }

    public function test_changing_the_host_keeps_every_booking(): void
    {
        $session = $this->session(2);
        $held = Plugin::instance()->booking()->book($this->member(1), $session);
        Plugin::instance()->booking()->updateSession($session, 2, 4242);
        $this->assertSame(4242, (int) Plugin::instance()->sessions()->find($session)->instructor_id);
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $held->id)->status);
    }
}
