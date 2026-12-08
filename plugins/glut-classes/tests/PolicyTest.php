<?php

use Glut\Classes\Domain\Policy;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase
{
    private Policy $policy;

    protected function setUp(): void
    {
        $this->policy = new Policy(6);
    }

    public function test_free_cancellation_ends_exactly_at_the_cutoff(): void
    {
        $start = Policy::utc('2026-12-10 18:00:00');
        $this->assertTrue($this->policy->refundsOnCancel(Policy::utc('2026-12-10 12:00:00'), $start));
        $this->assertFalse($this->policy->refundsOnCancel(Policy::utc('2026-12-10 12:00:01'), $start));
    }

    public function test_booked_place_can_be_cancelled_until_the_start_but_not_after(): void
    {
        $start = Policy::utc('2026-12-10 18:00:00');
        $this->assertTrue($this->policy->canCancel(Policy::utc('2026-12-10 17:59:59'), $start, Policy::BOOKED));
        $this->assertFalse($this->policy->canCancel(Policy::utc('2026-12-10 18:00:00'), $start, Policy::BOOKED));
        $this->assertTrue($this->policy->canCancel(Policy::utc('2026-12-10 19:00:00'), $start, Policy::WAITLIST));
        $this->assertFalse($this->policy->canCancel(Policy::utc('2026-12-10 10:00:00'), $start, Policy::CANCELLED));
    }

    public function test_entitlement_prefers_membership_then_credits(): void
    {
        $this->assertSame('membership', $this->policy->entitlement(true, 0, 2));
        $this->assertSame('credits', $this->policy->entitlement(false, 2, 2));
        $this->assertNull($this->policy->entitlement(false, 1, 2));
    }

    public function test_capacity_counts_the_last_place(): void
    {
        $this->assertTrue($this->policy->hasRoom(2, 1));
        $this->assertFalse($this->policy->hasRoom(2, 2));
    }

    public function test_sessions_close_for_booking_at_the_start_or_when_cancelled(): void
    {
        $start = Policy::utc('2026-12-10 18:00:00');
        $this->assertTrue($this->policy->isOpenForBooking(Policy::utc('2026-12-10 17:59:00'), $start, 'scheduled'));
        $this->assertFalse($this->policy->isOpenForBooking(Policy::utc('2026-12-10 18:00:00'), $start, 'scheduled'));
        $this->assertFalse($this->policy->isOpenForBooking(Policy::utc('2026-12-09 18:00:00'), $start, 'cancelled'));
    }
}
