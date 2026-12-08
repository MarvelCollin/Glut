<?php

$cat = term_exists('passes', 'product_cat') ?: wp_insert_term('Passes', 'product_cat', ['slug' => 'passes']);
$products = [
    'single-session' => ['Single session', '24', 1, 0, 'One credit. Books any one-credit session; two-credit sessions take two.', 1],
    'five-sessions' => ['Five sessions', '110', 5, 0, 'Five credits, 22 euros a session. Share them with nobody, keep them as long as you like.', 2],
    'ten-sessions' => ['Ten sessions', '200', 10, 0, 'Ten credits, 20 euros a session. The one most regulars buy.', 3],
    'glut-month' => ['Glut month', '95', 0, 30, 'Thirty days of unlimited booking. We email you five days before it ends; it never renews by itself.', 4],
];
$membership = 0;
foreach ($products as $slug => [$name, $price, $credits, $days, $desc, $order]) {
    $existing = get_page_by_path($slug, OBJECT, 'product');
    $product = $existing ? wc_get_product($existing->ID) : new WC_Product_Simple();
    $product->set_name($name);
    $product->set_slug($slug);
    $product->set_status('publish');
    $product->set_regular_price($price);
    $product->set_virtual(true);
    $product->set_sold_individually($days > 0);
    $product->set_catalog_visibility('hidden');
    $product->set_short_description($desc);
    $product->set_menu_order($order);
    $product->set_category_ids([(int) $cat['term_id']]);
    $product->update_meta_data('_glut_credits', $credits);
    $product->update_meta_data('_glut_membership_days', $days);
    $id = $product->save();
    if ($days > 0) {
        $membership = $id;
    }
}
update_option('glut_membership_product', $membership);
WP_CLI::success(count($products) . ' passes.');
