<?php

namespace Glut\Classes\Commerce;

use Glut\Classes\Data\Ledger;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Service\BookingService;
use Glut\Classes\Service\Memberships;
use WC_Order;

defined('ABSPATH') || exit;

final class WooCommerce
{
    public const GRANTED = '_glut_granted';
    public const BOOKED = '_glut_booked';

    public function __construct(
        private Ledger $ledger,
        private Memberships $memberships,
        private BookingService $booking,
        private Sessions $sessions
    ) {
    }

    public function register(): void
    {
        add_action('before_woocommerce_init', [$this, 'declareCompatibility']);
        if (!class_exists('WooCommerce')) {
            return;
        }
        add_action('woocommerce_product_options_general_product_data', [$this, 'productFields']);
        add_action('woocommerce_admin_process_product_object', [$this, 'saveProduct']);
        add_action('woocommerce_order_status_processing', [$this, 'grant']);
        add_action('woocommerce_order_status_completed', [$this, 'grant']);
        add_action('woocommerce_order_status_refunded', [$this, 'revoke']);
        add_action('woocommerce_order_status_cancelled', [$this, 'revoke']);
        add_filter('woocommerce_checkout_registration_required', [$this, 'requireAccount']);
        add_filter('woocommerce_add_to_cart_validation', [$this, 'oneMembershipAtATime'], 10, 3);
        add_action('woocommerce_thankyou', [$this, 'thankYou'], 5);
        add_filter('woocommerce_checkout_fields', [$this, 'leanCheckout']);
        add_filter('woocommerce_enable_order_notes_field', [$this, 'orderNotes']);
        add_filter('woocommerce_add_to_cart_validation', [$this, 'oneLinePerSession'], 10, 3);
        add_filter('woocommerce_add_cart_item_data', [$this, 'cartSession'], 10, 2);
        add_filter('woocommerce_get_item_data', [$this, 'showCartSession'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'orderSession'], 10, 3);
    }

    public function requestedSession(int $productId): int
    {
        if ($productId !== SessionCheckout::singleProductId() || !isset($_REQUEST[SessionCheckout::FIELD])) {
            return 0;
        }
        $sessionId = absint(wp_unslash($_REQUEST[SessionCheckout::FIELD]));
        $session = $sessionId ? $this->sessions->find($sessionId) : null;
        if (!$session || $session->status !== 'scheduled' || $session->starts_at <= current_time('mysql', true)) {
            return 0;
        }
        return $sessionId;
    }

    public function oneLinePerSession(bool $valid, int $productId, int $quantity): bool
    {
        $sessionId = $valid ? $this->requestedSession($productId) : 0;
        if (!$sessionId) {
            return $valid;
        }
        foreach (WC()->cart->get_cart() as $key => $line) {
            if ((int) ($line[SessionCheckout::FIELD] ?? 0) === $sessionId) {
                WC()->cart->remove_cart_item($key);
            }
        }
        return $valid;
    }

    public function cartSession(array $data, int $productId): array
    {
        $sessionId = $this->requestedSession($productId);
        if ($sessionId) {
            $data[SessionCheckout::FIELD] = $sessionId;
        }
        return $data;
    }

    public function showCartSession(array $rows, array $line): array
    {
        $sessionId = (int) ($line[SessionCheckout::FIELD] ?? 0);
        $label = $sessionId ? $this->sessionLabel($sessionId) : '';
        if ($label) {
            $rows[] = ['key' => __('Books you into', 'glut-classes'), 'value' => $label];
        }
        return $rows;
    }

    public function orderSession(\WC_Order_Item_Product $item, string $key, array $line): void
    {
        $sessionId = (int) ($line[SessionCheckout::FIELD] ?? 0);
        if ($sessionId) {
            $item->add_meta_data(SessionCheckout::ITEM_META, $sessionId, true);
            $item->add_meta_data(__('Books you into', 'glut-classes'), $this->sessionLabel($sessionId), true);
        }
    }

    private function sessionLabel(int $sessionId): string
    {
        $session = $this->sessions->find($sessionId);
        if (!$session) {
            return '';
        }
        return sprintf(
            '%s, %s',
            html_entity_decode(get_the_title((int) $session->class_id), ENT_QUOTES, 'UTF-8'),
            wp_date('l j F, ' . (get_option('time_format') ?: 'H:i'), strtotime($session->starts_at . ' UTC'))
        );
    }

    private function bookOrderSessions(WC_Order $order, int $userId): array
    {
        $results = [];
        foreach ($order->get_items() as $item) {
            $sessionId = (int) $item->get_meta(SessionCheckout::ITEM_META);
            if (!$sessionId) {
                continue;
            }
            $label = $this->sessionLabel($sessionId);
            try {
                $booking = $this->booking->book($userId, $sessionId);
                $results[] = ['session' => $sessionId, 'label' => $label, 'status' => $booking->status];
                $order->add_order_note(sprintf(
                    $booking->status === Policy::WAITLIST ? __('Glut: %s was full, so the customer is on the waitlist with the credits kept.', 'glut-classes') : __('Glut: booked into %s.', 'glut-classes'),
                    $label
                ));
            } catch (BookingError $error) {
                $results[] = ['session' => $sessionId, 'label' => $label, 'status' => $error->reason];
                $order->add_order_note(sprintf(__('Glut: could not book %1$s (%2$s). The credits stay in the account.', 'glut-classes'), $label, $error->getMessage()));
            }
        }
        return $results;
    }

    public function declareCompatibility(): void
    {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', GLUT_CLASSES_FILE, true);
        }
    }

    public function productFields(): void
    {
        echo '<div class="options_group">';
        woocommerce_wp_text_input([
            'id' => '_glut_credits',
            'label' => __('Class credits', 'glut-classes'),
            'description' => __('Credits added to the buyer when the order is paid.', 'glut-classes'),
            'desc_tip' => true,
            'type' => 'number',
            'custom_attributes' => ['min' => 0, 'max' => 200, 'step' => 1],
        ]);
        woocommerce_wp_text_input([
            'id' => '_glut_membership_days',
            'label' => __('Membership days', 'glut-classes'),
            'description' => __('Days of unlimited booking added when the order is paid. Renewals extend from the current end date.', 'glut-classes'),
            'desc_tip' => true,
            'type' => 'number',
            'custom_attributes' => ['min' => 0, 'max' => 400, 'step' => 1],
        ]);
        echo '</div>';
    }

    public function saveProduct(\WC_Product $product): void
    {
        if (!current_user_can('edit_product', $product->get_id())) {
            return;
        }
        foreach (['_glut_credits' => 200, '_glut_membership_days' => 400] as $key => $max) {
            if (isset($_POST[$key])) {
                $product->update_meta_data($key, min($max, absint(wp_unslash($_POST[$key]))));
            }
        }
    }

    public function grant(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof WC_Order || $order->get_meta(self::GRANTED) === 'yes') {
            return;
        }
        $userId = (int) $order->get_customer_id();
        if (!$userId) {
            $order->add_order_note(__('Glut: no customer account on this order, so no credits were added.', 'glut-classes'));
            return;
        }
        $notes = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }
            $qty = max(1, (int) $item->get_quantity());
            $credits = (int) $product->get_meta('_glut_credits') * $qty;
            $days = (int) $product->get_meta('_glut_membership_days') * $qty;
            if ($credits > 0) {
                $this->ledger->add($userId, $credits, 'purchase', $orderId, sprintf(__('%1$s, order %2$s', 'glut-classes'), $product->get_name(), $order->get_order_number()));
                $notes[] = sprintf(_n('%d credit', '%d credits', $credits, 'glut-classes'), $credits);
            }
            if ($days > 0) {
                $until = $this->memberships->extend($userId, $days, $product->get_name());
                $notes[] = sprintf(__('membership until %s', 'glut-classes'), wp_date('j M Y', strtotime($until . ' UTC')));
            }
        }
        $order->update_meta_data(self::GRANTED, 'yes');
        $order->save();
        if ($notes) {
            $order->add_order_note(sprintf(__('Glut: added %s.', 'glut-classes'), implode(', ', $notes)));
        }
        $booked = $this->bookOrderSessions($order, $userId);
        if ($booked) {
            $order->update_meta_data(self::BOOKED, $booked);
            $order->save();
        }
    }

    public function revoke(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof WC_Order || $order->get_meta(self::GRANTED) !== 'yes') {
            return;
        }
        $userId = (int) $order->get_customer_id();
        if ($userId) {
            $this->releaseOrderSessions($order, $userId);
        }
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product || !$userId) {
                continue;
            }
            $qty = max(1, (int) $item->get_quantity());
            $credits = (int) $product->get_meta('_glut_credits') * $qty;
            $days = (int) $product->get_meta('_glut_membership_days') * $qty;
            if ($credits > 0) {
                $this->ledger->add($userId, -$credits, 'revoke', $orderId, sprintf(__('Order %s refunded or cancelled', 'glut-classes'), $order->get_order_number()));
            }
            if ($days > 0) {
                $this->memberships->shorten($userId, $days);
            }
        }
        $order->update_meta_data(self::GRANTED, 'revoked');
        $order->save();
        $order->add_order_note(__('Glut: credits and membership days from this order were taken back.', 'glut-classes'));
    }

    private function releaseOrderSessions(WC_Order $order, int $userId): void
    {
        foreach ($order->get_items() as $item) {
            $sessionId = (int) $item->get_meta(SessionCheckout::ITEM_META);
            if (!$sessionId) {
                continue;
            }
            try {
                if ($this->booking->releaseUnpaid($userId, $sessionId)) {
                    $order->add_order_note(sprintf(__('Glut: the place in %s was released because the order was refunded or cancelled.', 'glut-classes'), $this->sessionLabel($sessionId)));
                }
            } catch (BookingError $error) {
                $order->add_order_note(sprintf(__('Glut: could not release %1$s (%2$s).', 'glut-classes'), $this->sessionLabel($sessionId), $error->getMessage()));
            }
        }
    }

    public function requireAccount(bool $required): bool
    {
        if (!function_exists('WC') || !WC()->cart) {
            return $required;
        }
        foreach (WC()->cart->get_cart() as $line) {
            $product = $line['data'] ?? null;
            if ($product && ((int) $product->get_meta('_glut_credits') > 0 || (int) $product->get_meta('_glut_membership_days') > 0)) {
                return true;
            }
        }
        return $required;
    }

    public function leanCheckout(array $fields): array
    {
        if (!function_exists('WC') || !WC()->cart || WC()->cart->needs_shipping() || !$this->requireAccount(false)) {
            return $fields;
        }
        foreach (['billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_postcode', 'billing_state', 'billing_phone'] as $key) {
            unset($fields['billing'][$key]);
        }
        return $fields;
    }

    public function orderNotes(bool $enabled): bool
    {
        if (!function_exists('WC') || !WC()->cart || WC()->cart->needs_shipping()) {
            return $enabled;
        }
        return $this->requireAccount(false) ? false : $enabled;
    }

    public function oneMembershipAtATime(bool $valid, int $productId, int $quantity): bool
    {
        $product = wc_get_product($productId);
        if (!$valid || !$product || (int) $product->get_meta('_glut_membership_days') === 0) {
            return $valid;
        }
        foreach (WC()->cart->get_cart() as $key => $line) {
            if ((int) $line['product_id'] === $productId) {
                WC()->cart->remove_cart_item($key);
            }
        }
        return $valid;
    }

    public function thankYou(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order || !$order->get_customer_id()) {
            return;
        }
        $hasGlut = false;
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product && ((int) $product->get_meta('_glut_credits') > 0 || (int) $product->get_meta('_glut_membership_days') > 0)) {
                $hasGlut = true;
            }
        }
        if (!$hasGlut) {
            return;
        }
        $booked = $order->get_meta(self::BOOKED);
        if (is_array($booked) && $booked) {
            foreach ($booked as $row) {
                if ($row['status'] === Policy::BOOKED) {
                    $message = sprintf(__('You are booked into %s. The confirmation with what to bring is on its way to your inbox.', 'glut-classes'), $row['label']);
                } elseif ($row['status'] === Policy::WAITLIST) {
                    $message = sprintf(__('%s filled up while you paid, so you are on the waitlist. Your credits are kept: if a place opens we book you in and email you.', 'glut-classes'), $row['label']);
                } else {
                    $message = sprintf(__('We could not book %s, so your credits are in your account for another session.', 'glut-classes'), $row['label']);
                }
                printf(
                    '<p class="glut-notice">%s <a href="%s">%s</a></p>',
                    esc_html($message),
                    esc_url(\Glut\Classes\Service\Mailer::memberUrl()),
                    esc_html__('Your bookings', 'glut-classes')
                );
            }
            return;
        }
        $wantsSession = false;
        foreach ($order->get_items() as $item) {
            $wantsSession = $wantsSession || (int) $item->get_meta(SessionCheckout::ITEM_META) > 0;
        }
        if ($order->get_meta(self::GRANTED) === 'yes') {
            $message = __('Your credits are in your account. Pick a session on the timetable.', 'glut-classes');
        } elseif ($wantsSession) {
            $message = __('We book your session as soon as the payment is confirmed and email you.', 'glut-classes');
        } else {
            $message = __('Your credits are added as soon as the payment is confirmed.', 'glut-classes');
        }
        printf(
            '<p class="glut-notice">%s <a href="%s">%s</a></p>',
            esc_html($message),
            esc_url(home_url('/timetable/')),
            esc_html__('Open the timetable', 'glut-classes')
        );
    }
}
