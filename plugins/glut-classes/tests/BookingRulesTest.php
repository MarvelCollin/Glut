<?php

use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Install\Schema;
use Glut\Classes\Plugin;
use Glut\Classes\Service\Memberships;
use PHPUnit\Framework\TestCase;

final class BookingRulesTest extends TestCase
{
    use GlutFixtures;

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
        $this->assertRefused('not_found', fn() => Plugin::instance()->booking()->cancel((int) $booking->id, $other));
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

    public function test_a_waitlisted_member_skipped_for_lack_of_credits_is_emailed_once(): void
    {
        $session = $this->session(1);
        $first = $this->member(1);
        $broke = $this->member(1);
        $held = Plugin::instance()->booking()->book($first, $session);
        Plugin::instance()->booking()->book($broke, $session);
        Plugin::instance()->ledger()->add($broke, -1, 'adjustment', null, 'test spend');
        $GLOBALS['glut_test_mail'] = [];
        Plugin::instance()->booking()->cancel((int) $held->id, $first);
        $again = Plugin::instance()->booking()->book($this->member(1), $session);
        Plugin::instance()->booking()->cancel((int) $again->id, (int) $again->user_id);
        $email = get_userdata($broke)->user_email;
        $told = array_filter($GLOBALS['glut_test_mail'], fn($m) => $m['to'] === $email && str_starts_with($m['subject'], 'A place opened, but you had no credits'));
        $this->assertCount(1, $told);
    }

    public function test_the_ledger_names_the_session_a_credit_was_spent_on(): void
    {
        $member = $this->member(1);
        Plugin::instance()->booking()->book($member, $this->session(4));
        $entry = Plugin::instance()->ledger()->history($member)[0];
        $this->assertSame('booking', $entry->reason);
        $this->assertStringStartsWith(get_the_title($this->classId) . ',', $entry->note);
    }

    public function test_a_guest_is_offered_to_pay_for_the_session_in_one_step(): void
    {
        $session = $this->session(4, 48, 2);
        $day = wp_date('Y-m-d', time() + 48 * HOUR_IN_SECONDS);
        $rows = Plugin::instance()->timetable()->days($day, 1, 0);
        $match = array_values(array_filter($rows[0]['sessions'], fn($s) => $s['id'] === $session));
        $this->assertFalse($match[0]['covered']);
        $this->assertStringContainsString('glut_session=' . $session, $match[0]['offer']['url']);
        $this->assertStringContainsString('quantity=2', $match[0]['offer']['url']);
        $single = get_page_by_path('single-session', OBJECT, 'product');
        $this->assertStringContainsString('add-to-cart=' . $single->ID . '&', $match[0]['offer']['url']);
        $this->assertSame(html_entity_decode(wp_strip_all_tags(wc_price(2 * (float) wc_get_product($single->ID)->get_price())), ENT_QUOTES, 'UTF-8'), $match[0]['offer']['price']);
    }

    public function test_a_member_with_enough_credits_gets_no_pay_offer(): void
    {
        $member = $this->member(3);
        $session = $this->session(4);
        $day = wp_date('Y-m-d', time() + 48 * HOUR_IN_SECONDS);
        $rows = Plugin::instance()->timetable()->days($day, 1, $member);
        $match = array_values(array_filter($rows[0]['sessions'], fn($s) => $s['id'] === $session));
        $this->assertTrue($match[0]['covered']);
        $this->assertNull($match[0]['offer']);
    }

    public function test_paying_for_a_session_at_checkout_books_it_when_the_order_is_paid(): void
    {
        $member = $this->member();
        $session = $this->session(4);
        $order = $this->sessionOrder($member, $session);
        $GLOBALS['glut_test_mail'] = [];
        $order->update_status('processing');
        $booking = Plugin::instance()->bookings()->lockFor($session, $member);
        $this->assertSame(Policy::BOOKED, $booking->status);
        $this->assertSame(0, $this->balance($member));
        $this->assertContains(true, array_map(static fn($s) => str_starts_with($s, 'Booked:'), $this->subjects()));
        $this->assertSame(Policy::BOOKED, wc_get_order($order->get_id())->get_meta('_glut_booked')[0]['status']);
    }

    public function test_paying_for_a_session_that_filled_up_waitlists_and_keeps_the_credits(): void
    {
        $session = $this->session(1);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $member = $this->member();
        $order = $this->sessionOrder($member, $session);
        $order->update_status('processing');
        $this->assertSame(Policy::WAITLIST, Plugin::instance()->bookings()->lockFor($session, $member)->status);
        $this->assertSame(1, $this->balance($member));
    }

    public function test_a_paid_session_order_books_only_once_when_completed_after_processing(): void
    {
        $member = $this->member();
        $session = $this->session(4);
        $order = $this->sessionOrder($member, $session);
        $order->update_status('processing');
        $order->update_status('completed');
        $this->assertSame(0, $this->balance($member));
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
    }

    public function test_leaving_the_waitlist_costs_nothing_and_moves_the_next_member_up(): void
    {
        $session = $this->session(1);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $leaver = $this->member(1);
        $leaving = Plugin::instance()->booking()->book($leaver, $session);
        $next = Plugin::instance()->booking()->book($this->member(1), $session);
        $this->assertSame(2, Plugin::instance()->bookings()->waitlistPosition($next));
        $result = Plugin::instance()->booking()->cancel((int) $leaving->id, $leaver);
        $this->assertSame(Policy::CANCELLED, $result->booking->status);
        $this->assertSame(0, $result->refunded);
        $this->assertNull($result->promoted);
        $this->assertSame(1, $this->balance($leaver));
        $this->assertSame(1, Plugin::instance()->bookings()->waitlistPosition(Plugin::instance()->bookings()->find((int) $next->id)));
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
    }

    public function test_cancelling_the_same_booking_twice_refunds_once(): void
    {
        $member = $this->member(1);
        $booking = Plugin::instance()->booking()->book($member, $this->session(4));
        Plugin::instance()->booking()->cancel((int) $booking->id, $member);
        $this->assertRefused('not_cancellable', fn() => Plugin::instance()->booking()->cancel((int) $booking->id, $member));
        $this->assertRefused('not_cancellable', fn() => Plugin::instance()->booking()->cancel((int) $booking->id, 0, true, true));
        $this->assertSame(1, $this->balance($member));
    }

    public function test_cancelling_a_cancelled_session_again_is_refused_and_refunds_once(): void
    {
        $session = $this->session(4, 48, 2);
        $member = $this->member(2);
        Plugin::instance()->booking()->book($member, $session);
        $this->assertSame(1, Plugin::instance()->booking()->cancelSession($session));
        $this->assertRefused('invalid', fn() => Plugin::instance()->booking()->cancelSession($session));
        $this->assertSame(2, $this->balance($member));
        $this->assertRefused('closed', fn() => Plugin::instance()->booking()->book($member, $session));
    }

    public function test_an_expired_membership_falls_back_to_credits_and_is_refused_without_them(): void
    {
        $withCredits = $this->member(1, true);
        $without = $this->member(0, true);
        foreach ([$withCredits, $without] as $id) {
            update_user_meta($id, Memberships::UNTIL, gmdate('Y-m-d H:i:s', time() - 60));
        }
        $session = $this->session(4);
        $booking = Plugin::instance()->booking()->book($withCredits, $session);
        $this->assertSame('credits', $booking->source);
        $this->assertSame(0, $this->balance($withCredits));
        $this->assertRefused('no_credits', fn() => Plugin::instance()->booking()->book($without, $session));
    }

    public function test_a_waitlisted_member_with_a_membership_is_promoted_without_spending_credits(): void
    {
        $session = $this->session(1, 48, 2);
        $first = $this->member(2);
        $held = Plugin::instance()->booking()->book($first, $session);
        $member = $this->member(0, true);
        $waiting = Plugin::instance()->booking()->book($member, $session);
        $result = Plugin::instance()->booking()->cancel((int) $held->id, $first);
        $promoted = Plugin::instance()->bookings()->find((int) $waiting->id);
        $this->assertSame((int) $waiting->id, $result->promoted);
        $this->assertSame('membership', $promoted->source);
        $this->assertSame(0, (int) $promoted->credits_used);
        $this->assertSame(0, $this->balance($member));
    }

    public function test_a_late_cancel_still_hands_the_place_to_the_waitlist(): void
    {
        $session = $this->session(1, 3);
        $late = $this->member(1);
        $held = Plugin::instance()->booking()->book($late, $session);
        $waiting = Plugin::instance()->booking()->book($this->member(1), $session);
        $result = Plugin::instance()->booking()->cancel((int) $held->id, $late);
        $this->assertSame(Policy::LATE_CANCEL, $result->booking->status);
        $this->assertSame(0, $this->balance($late));
        $this->assertSame((int) $waiting->id, $result->promoted);
    }

    public function test_a_place_freed_after_the_start_is_not_given_to_the_waitlist(): void
    {
        $session = $this->session(1);
        $first = $this->member(1);
        $held = Plugin::instance()->booking()->book($first, $session);
        $waiter = $this->member(1);
        $waiting = Plugin::instance()->booking()->book($waiter, $session);
        global $wpdb;
        $wpdb->update(Schema::tables()['sessions'], ['starts_at' => gmdate('Y-m-d H:i:s', time() - 600)], ['id' => $session]);
        $this->assertRefused('not_cancellable', fn() => Plugin::instance()->booking()->cancel((int) $held->id, $first));
        $result = Plugin::instance()->booking()->cancel((int) $held->id, 0, true, false);
        $this->assertNull($result->promoted);
        $this->assertSame(Policy::WAITLIST, Plugin::instance()->bookings()->find((int) $waiting->id)->status);
        $this->assertSame(1, $this->balance($waiter));
    }

    public function test_the_timetable_falls_back_to_today_for_an_impossible_date(): void
    {
        $rows = Plugin::instance()->timetable()->days('2026-13-45', 1);
        $this->assertSame(wp_date('Y-m-d'), $rows[0]['date']);
    }
}
