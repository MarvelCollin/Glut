<?php

use Glut\Classes\Commerce\SessionCheckout;
use Glut\Classes\Commerce\WooCommerce;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Plugin;
use PHPUnit\Framework\TestCase;

final class CommerceTest extends TestCase
{
    use GlutFixtures;

    public function test_refunding_a_session_order_frees_the_place_promotes_the_waitlist_and_leaves_no_debt(): void
    {
        $session = $this->session(1);
        $buyer = $this->member();
        $order = $this->sessionOrder($buyer, $session);
        $order->update_status('processing');
        $waiting = Plugin::instance()->booking()->book($this->member(1), $session);
        $this->assertSame(Policy::WAITLIST, $waiting->status);
        wc_get_order($order->get_id())->update_status('refunded');
        $this->assertSame(Policy::CANCELLED, Plugin::instance()->bookings()->findFor($session, $buyer)->status);
        $this->assertSame(0, $this->balance($buyer));
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $waiting->id)->status);
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
    }

    public function test_the_member_is_told_the_refund_released_the_place_not_that_a_credit_came_back(): void
    {
        $session = $this->session(2);
        $buyer = $this->member();
        $order = $this->sessionOrder($buyer, $session);
        $order->update_status('processing');
        $GLOBALS['glut_test_mail'] = [];
        wc_get_order($order->get_id())->update_status('refunded');
        $bodies = implode(' ', array_map(static fn($m) => $m['message'], array_filter($GLOBALS['glut_test_mail'], static fn($m) => str_starts_with($m['subject'], 'Cancelled'))));
        $this->assertStringContainsString('was refunded or cancelled, so the place is released', $bodies);
        $this->assertStringNotContainsString('back in your account', $bodies);
    }

    public function test_cancelling_an_order_that_only_waitlisted_takes_the_buyer_off_the_list(): void
    {
        $session = $this->session(1);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $buyer = $this->member();
        $order = $this->sessionOrder($buyer, $session);
        $order->update_status('processing');
        wc_get_order($order->get_id())->update_status('cancelled');
        $this->assertSame(Policy::CANCELLED, Plugin::instance()->bookings()->findFor($session, $buyer)->status);
        $this->assertSame(0, $this->balance($buyer));
    }

    public function test_a_refund_after_the_member_cancelled_themselves_only_takes_the_credit_back(): void
    {
        $session = $this->session(4);
        $buyer = $this->member();
        $order = $this->sessionOrder($buyer, $session);
        $order->update_status('processing');
        $booking = Plugin::instance()->bookings()->findFor($session, $buyer);
        Plugin::instance()->booking()->cancel((int) $booking->id, $buyer);
        wc_get_order($order->get_id())->update_status('refunded');
        $this->assertSame(0, $this->balance($buyer));
        $this->assertSame(Policy::CANCELLED, Plugin::instance()->bookings()->find((int) $booking->id)->status);
    }

    public function test_a_crafted_add_to_cart_link_only_carries_an_open_session_on_the_single_session_product(): void
    {
        $commerce = new WooCommerce(Plugin::instance()->ledger(), Plugin::instance()->memberships(), Plugin::instance()->booking(), Plugin::instance()->sessions());
        $single = SessionCheckout::singleProductId();
        $pack = get_page_by_path('five-sessions', OBJECT, 'product')->ID;
        $open = $this->session(4);
        $past = $this->session(4, -1);
        $cancelled = $this->session(4);
        Plugin::instance()->booking()->cancelSession($cancelled);
        $cases = [
            [$single, $open, $open],
            [$single, $past, 0],
            [$single, $cancelled, 0],
            [$single, PHP_INT_MAX, 0],
            [$pack, $open, 0],
        ];
        foreach ($cases as [$product, $requested, $expected]) {
            $_REQUEST[SessionCheckout::FIELD] = (string) $requested;
            $this->assertSame($expected, $commerce->requestedSession((int) $product), "$product/$requested");
            $this->assertSame($expected ? [SessionCheckout::FIELD => $expected] : [], $commerce->cartSession([], (int) $product));
        }
    }
}
