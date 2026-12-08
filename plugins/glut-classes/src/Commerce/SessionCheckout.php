<?php

namespace Glut\Classes\Commerce;

defined('ABSPATH') || exit;

final class SessionCheckout
{
    public const FIELD = 'glut_session';
    public const ITEM_META = '_glut_session';

    private static ?int $singleProduct = null;

    public static function singleProductId(): int
    {
        if (self::$singleProduct !== null) {
            return self::$singleProduct;
        }
        self::$singleProduct = 0;
        if (!function_exists('wc_get_products')) {
            return 0;
        }
        foreach (wc_get_products(['status' => 'publish', 'limit' => 50, 'orderby' => 'menu_order', 'order' => 'ASC']) as $product) {
            if ((int) $product->get_meta('_glut_credits') === 1 && (int) $product->get_meta('_glut_membership_days') === 0) {
                self::$singleProduct = $product->get_id();
                break;
            }
        }
        return self::$singleProduct;
    }

    public static function offer(int $sessionId, int $creditsNeeded): ?array
    {
        $productId = self::singleProductId();
        $product = $productId ? wc_get_product($productId) : null;
        if (!$product || $creditsNeeded < 1) {
            return null;
        }
        $price = (float) $product->get_price() * $creditsNeeded;
        return [
            'url' => add_query_arg([
                'add-to-cart' => $productId,
                'quantity' => $creditsNeeded,
                self::FIELD => $sessionId,
            ], wc_get_checkout_url()),
            'price' => html_entity_decode(wp_strip_all_tags(wc_price($price)), ENT_QUOTES, 'UTF-8'),
        ];
    }
}
