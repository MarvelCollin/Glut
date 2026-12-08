<?php

use Glut\Classes\Commerce\SessionCheckout;
use Glut\Classes\Domain\BookingError;
use Glut\Classes\Install\Schema;
use Glut\Classes\Plugin;

trait GlutFixtures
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
        unset($_REQUEST[SessionCheckout::FIELD]);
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

    private function sessionOrder(int $userId, int $sessionId, int $quantity = 1): \WC_Order
    {
        $product = get_page_by_path('single-session', OBJECT, 'product');
        $this->assertNotNull($product, 'Run the setup scripts first: the single-session pass is missing');
        $order = wc_create_order(['customer_id' => $userId]);
        $itemId = $order->add_product(wc_get_product($product->ID), $quantity);
        wc_add_order_item_meta($itemId, SessionCheckout::ITEM_META, $sessionId);
        $order->set_payment_method('cod');
        $order->calculate_totals();
        $order->save();
        $this->orders[] = $order->get_id();
        return wc_get_order($order->get_id());
    }
}
