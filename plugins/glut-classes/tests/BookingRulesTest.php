<?php

use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Install\Schema;
use Glut\Classes\Plugin;
use PHPUnit\Framework\TestCase;

final class BookingRulesTest extends TestCase
{
    private array $users = [];
    private array $sessions = [];
    private array $orders = [];
    private int $classId = 0;

    protected function setUp(): void
    {
        $GLOBALS['glut_test_mail'] = [];
        $class = get_page_by_path('aufguss-ritual', OBJECT, 'glut_class');
        $this->classId = $class ? (int) $class->ID : 1;
        update_option('glut_classes_settings', array_merge(get_option('glut_classes_settings', []), ['cutoff_hours' => 6]));
    }

    protected function tearDown(): void
    {
        global $wpdb;
        $t = Schema::tables();
        foreach ($this->sessions as $id) {
            $wpdb->delete($t['bookings'], ['session_id' => $id]);
            $wpdb->delete($t['sessions'], ['id' => $id]);
        }
        foreach ($this->orders as $id) {
            $order = wc_get_order($id);
            if ($order) {
                $order->delete(true);
            }
        }
        foreach ($this->users as $id) {
            $wpdb->delete($t['ledger'], ['user_id' => $id]);
            wp_delete_user($id);
        }
        wp_set_current_user(0);
    }

    private function member(int $credits = 0, bool $membership = false): int
    {
        $id = wp_insert_user([
            'user_login' => 'glut_test_' . wp_generate_password(8, false),
            'user_email' => 'test_' . wp_generate_password(8, false) . '@glut.test',
            'user_pass' => wp_generate_password(),
            'display_name' => 'Test member',
            'role' => 'customer',
        ]);
        $this->users[] = $id;
        if ($credits) {
            Plugin::instance()->ledger()->add($id, $credits, 'adjustment', null, 'test');
        }
        if ($membership) {
            Plugin::instance()->memberships()->extend($id, 30, 'Glut month');
        }
        return $id;
    }

    private function session(int $capacity, float $hoursAhead = 48, int $credits = 1): int
    {
        $start = time() + (int) ($hoursAhead * HOUR_IN_SECONDS);
        $id = Plugin::instance()->sessions()->insert([
            'class_id' => $this->classId,
            'instructor_id' => 0,
            'room_id' => 0,
            'starts_at' => gmdate('Y-m-d H:i:s', $start),
            'ends_at' => gmdate('Y-m-d H:i:s', $start + 2700),
            'capacity' => $capacity,
            'credits' => $credits,
            'status' => 'scheduled',
        ]);
        $this->sessions[] = $id;
        return $id;
    }

    private function assertRefused(string $reason, callable $attempt): void
    {
        try {
            $attempt();
        } catch (BookingError $error) {
            $this->assertSame($reason, $error->reason);
            return;
        }
        $this->fail('Expected the booking rules to refuse with ' . $reason);
    }

    private function balance(int $userId): int
    {
        return Plugin::instance()->ledger()->balance($userId);
    }

    private function subjects(): array
    {
        return array_map(static fn($mail) => $mail['subject'], $GLOBALS['glut_test_mail']);
    }

    public function test_booking_takes_the_session_credits_and_holds_a_place(): void
    {
        $member = $this->member(5);
        $session = $this->session(4, 48, 2);
        $booking = Plugin::instance()->booking()->book($member, $session);
        $this->assertSame(Policy::BOOKED, $booking->status);
        $this->assertSame(3, $this->balance($member));
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
        $this->assertStringStartsWith('Booked:', $this->subjects()[0]);
    }

    public function test_booking_without_enough_credits_is_refused_and_nothing_is_taken(): void
    {
        $member = $this->member(1);
        $session = $this->session(4, 48, 2);
        try {
            Plugin::instance()->booking()->book($member, $session);
            $this->fail('Booking should have been refused');
        } catch (BookingError $error) {
            $this->assertSame('no_credits', $error->reason);
        }
        $this->assertSame(1, $this->balance($member));
        $this->assertSame(0, Plugin::instance()->sessions()->taken($session));
    }

    public function test_member_with_membership_books_without_spending_credits(): void
    {
        $member = $this->member(2, true);
        $booking = Plugin::instance()->booking()->book($member, $this->session(4));
        $this->assertSame('membership', $booking->source);
        $this->assertSame(0, (int) $booking->credits_used);
        $this->assertSame(2, $this->balance($member));
    }

    public function test_full_session_puts_the_next_member_on_the_waitlist_without_charging(): void
    {
        $session = $this->session(1);
        $first = $this->member(3);
        $second = $this->member(3);
        Plugin::instance()->booking()->book($first, $session);
        $waiting = Plugin::instance()->booking()->book($second, $session);
        $this->assertSame(Policy::WAITLIST, $waiting->status);
        $this->assertSame(3, $this->balance($second));
        $this->assertSame(1, Plugin::instance()->bookings()->waitlistPosition($waiting));
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
    }

    public function test_the_same_member_cannot_book_one_session_twice(): void
    {
        $member = $this->member(3);
        $session = $this->session(4);
        Plugin::instance()->booking()->book($member, $session);
        $this->assertRefused('duplicate', fn() => Plugin::instance()->booking()->book($member, $session));
        $this->assertSame(2, $this->balance($member));
    }

    public function test_cancelling_before_the_cutoff_returns_the_credits(): void
    {
        $member = $this->member(2);
        $booking = Plugin::instance()->booking()->book($member, $this->session(4, 7, 2));
        $result = Plugin::instance()->booking()->cancel((int) $booking->id, $member);
        $this->assertSame(Policy::CANCELLED, $result->booking->status);
        $this->assertSame(2, $result->refunded);
        $this->assertSame(2, $this->balance($member));
    }

    public function test_cancelling_after_the_cutoff_keeps_the_credit_and_marks_a_late_cancel(): void
    {
        $member = $this->member(2);
        $booking = Plugin::instance()->booking()->book($member, $this->session(4, 5));
        $result = Plugin::instance()->booking()->cancel((int) $booking->id, $member);
        $this->assertSame(Policy::LATE_CANCEL, $result->booking->status);
        $this->assertSame(0, $result->refunded);
        $this->assertSame(1, $this->balance($member));
    }

    public function test_a_cancellation_promotes_the_first_waitlisted_member_and_charges_them(): void
    {
        $session = $this->session(1);
        $first = $this->member(1);
        $second = $this->member(1);
        $third = $this->member(1);
        $held = Plugin::instance()->booking()->book($first, $session);
        $waiting = Plugin::instance()->booking()->book($second, $session);
        Plugin::instance()->booking()->book($third, $session);
        $GLOBALS['glut_test_mail'] = [];
        $result = Plugin::instance()->booking()->cancel((int) $held->id, $first);
        $this->assertSame((int) $waiting->id, $result->promoted);
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $waiting->id)->status);
        $this->assertSame(0, $this->balance($second));
        $this->assertSame(1, $this->balance($third));
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
        $this->assertContains(true, array_map(static fn($s) => str_starts_with($s, 'A place opened'), $this->subjects()));
    }

    public function test_promotion_skips_a_waitlisted_member_who_has_no_credits_left(): void
    {
        $session = $this->session(1);
        $first = $this->member(1);
        $broke = $this->member(1);
        $next = $this->member(1);
        $held = Plugin::instance()->booking()->book($first, $session);
        $skipped = Plugin::instance()->booking()->book($broke, $session);
        $promoted = Plugin::instance()->booking()->book($next, $session);
        Plugin::instance()->ledger()->add($broke, -1, 'adjustment', null, 'test spend');
        $result = Plugin::instance()->booking()->cancel((int) $held->id, $first);
        $this->assertSame((int) $promoted->id, $result->promoted);
        $this->assertSame(Policy::WAITLIST, Plugin::instance()->bookings()->find((int) $skipped->id)->status);
    }

    public function test_a_session_that_has_started_cannot_be_booked(): void
    {
        $member = $this->member(2);
        $session = $this->session(4, -0.2);
        $this->assertRefused('closed', fn() => Plugin::instance()->booking()->book($member, $session));
        $this->assertSame(2, $this->balance($member));
    }

    public function test_a_member_cannot_cancel_someone_elses_booking(): void
    {
        $owner = $this->member(1);
        $other = $this->member(1);
        $booking = Plugin::instance()->booking()->book($owner, $this->session(4));
        $this->assertRefused('forbidden', fn() => Plugin::instance()->booking()->cancel((int) $booking->id, $other));
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $booking->id)->status);
    }

    public function test_booking_again_after_cancelling_reuses_the_place_and_charges_again(): void
    {
        $member = $this->member(2);
        $session = $this->session(4);
        $booking = Plugin::instance()->booking()->book($member, $session);
        Plugin::instance()->booking()->cancel((int) $booking->id, $member);
        $again = Plugin::instance()->booking()->book($member, $session);
        $this->assertSame((int) $booking->id, (int) $again->id);
        $this->assertSame(Policy::BOOKED, $again->status);
        $this->assertSame(1, $this->balance($member));
    }

    public function test_cancelling_a_session_refunds_and_emails_everyone_booked(): void
    {
        $session = $this->session(1);
        $first = $this->member(1);
        $second = $this->member(1);
        Plugin::instance()->booking()->book($first, $session);
        Plugin::instance()->booking()->book($second, $session);
        $GLOBALS['glut_test_mail'] = [];
        $count = Plugin::instance()->booking()->cancelSession($session);
        $this->assertSame(2, $count);
        $this->assertSame(1, $this->balance($first));
        $this->assertSame(1, $this->balance($second));
        $this->assertCount(2, $GLOBALS['glut_test_mail']);
    }

    public function test_reminder_goes_out_once_for_a_session_inside_the_window(): void
    {
        $member = $this->member(1);
        Plugin::instance()->booking()->book($member, $this->session(4, 3));
        $GLOBALS['glut_test_mail'] = [];
        Plugin::instance()->scheduler()->sendReminders();
        Plugin::instance()->scheduler()->sendReminders();
        $mine = array_filter($GLOBALS['glut_test_mail'], fn($m) => str_starts_with($m['subject'], 'Coming up:') && $m['to'] === get_userdata($member)->user_email);
        $this->assertCount(1, $mine);
    }

    public function test_a_paid_order_adds_credits_once_and_a_refund_takes_them_back(): void
    {
        $member = $this->member();
        $product = get_page_by_path('five-sessions', OBJECT, 'product');
        $this->assertNotNull($product, 'Run the setup scripts first: the five-sessions pass is missing');
        $order = wc_create_order(['customer_id' => $member]);
        $order->add_product(wc_get_product($product->ID), 1);
        $order->set_payment_method('cod');
        $order->calculate_totals();
        $order->save();
        $this->orders[] = $order->get_id();
        $order->update_status('processing');
        $order->update_status('completed');
        $this->assertSame(5, $this->balance($member));
        $order->update_status('refunded');
        $this->assertSame(0, $this->balance($member));
    }

    public function test_a_membership_order_extends_from_the_current_end_date(): void
    {
        $member = $this->member();
        $product = get_page_by_path('glut-month', OBJECT, 'product');
        foreach ([1, 2] as $round) {
            $order = wc_create_order(['customer_id' => $member]);
            $order->add_product(wc_get_product($product->ID), 1);
            $order->calculate_totals();
            $order->save();
            $this->orders[] = $order->get_id();
            $order->update_status('processing');
        }
        $until = strtotime(Plugin::instance()->memberships()->until($member) . ' UTC');
        $this->assertEqualsWithDelta(time() + 60 * DAY_IN_SECONDS, $until, 120);
        $this->assertTrue(Plugin::instance()->memberships()->isActive($member));
    }
}
