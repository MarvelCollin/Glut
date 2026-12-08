<?php

$options = [
    'woocommerce_default_country' => 'DE:DE-HH',
    'woocommerce_store_address' => 'Grosse Elbstrasse 212',
    'woocommerce_store_city' => 'Hamburg',
    'woocommerce_store_postcode' => '22767',
    'woocommerce_currency' => 'EUR',
    'woocommerce_currency_pos' => 'right_space',
    'woocommerce_price_thousand_sep' => '.',
    'woocommerce_price_decimal_sep' => ',',
    'woocommerce_price_num_decimals' => '2',
    'woocommerce_calc_taxes' => 'no',
    'woocommerce_prices_include_tax' => 'yes',
    'woocommerce_enable_guest_checkout' => 'no',
    'woocommerce_enable_checkout_login_reminder' => 'yes',
    'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
    'woocommerce_enable_myaccount_registration' => 'yes',
    'woocommerce_registration_generate_username' => 'yes',
    'woocommerce_registration_generate_password' => 'no',
    'woocommerce_ship_to_countries' => 'disabled',
    'woocommerce_cart_redirect_after_add' => 'yes',
    'woocommerce_enable_ajax_add_to_cart' => 'no',
    'woocommerce_allow_tracking' => 'no',
    'woocommerce_show_marketplace_suggestions' => 'no',
    'woocommerce_analytics_enabled' => 'no',
    'woocommerce_feature_order_attribution_enabled' => 'no',
    'woocommerce_coming_soon' => 'no',
    'woocommerce_store_pages_only' => 'no',
    'woocommerce_onboarding_profile' => ['skipped' => true],
    'woocommerce_task_list_hidden' => 'yes',
    'woocommerce_checkout_phone_field' => 'hidden',
    'woocommerce_checkout_company_field' => 'hidden',
    'woocommerce_checkout_address_2_field' => 'hidden',
    'woocommerce_email_from_name' => 'Glut Sauna & Kaltbad',
    'woocommerce_email_from_address' => 'hello@glut.test',
    'woocommerce_email_footer_text' => 'Glut Sauna & Kaltbad, Grosse Elbstrasse 212, 22767 Hamburg',
    'woocommerce_email_base_color' => '#13100e',
    'woocommerce_email_background_color' => '#13100e',
    'woocommerce_email_body_background_color' => '#f3eee8',
    'woocommerce_email_text_color' => '#13100e',
    'woocommerce_email_footer_text_color' => '#f3eee8',
    'woocommerce_enable_reviews' => 'no',
];
foreach ($options as $key => $value) {
    update_option($key, $value);
}

update_option('woocommerce_cod_settings', [
    'enabled' => 'yes',
    'title' => 'Pay at the front desk',
    'description' => 'Pay by card or cash on your first visit. Your place and credits are confirmed as soon as the order is placed.',
    'instructions' => 'Pay at the front desk on your first visit. Bring this order number.',
    'enable_for_methods' => [],
    'enable_for_virtual' => 'yes',
]);
update_option('woocommerce_bacs_settings', ['enabled' => 'no']);
update_option('woocommerce_cheque_settings', ['enabled' => 'no']);

$stripe = get_option('woocommerce_stripe_settings', []);
update_option('woocommerce_stripe_settings', array_merge(is_array($stripe) ? $stripe : [], [
    'enabled' => 'no',
    'title' => 'Card, Apple Pay or Google Pay',
    'testmode' => 'yes',
    'test_publishable_key' => '',
    'test_secret_key' => '',
    'test_webhook_secret' => '',
    'capture' => 'yes',
    'payment_request' => 'yes',
    'statement_descriptor' => 'GLUT SAUNA',
]));
$paypal = get_option('woocommerce_ppcp-gateway_settings', []);
update_option('woocommerce_ppcp-gateway_settings', array_merge(is_array($paypal) ? $paypal : [], [
    'enabled' => 'no',
    'title' => 'PayPal',
]));
update_option('woocommerce-ppcp-settings', array_merge((array) get_option('woocommerce-ppcp-settings', []), ['sandbox_on' => true]));

update_option('limit_login_allowed_retries', 4);
update_option('limit_login_lockout_duration', 1200);
update_option('limit_login_allowed_lockouts', 3);
update_option('limit_login_long_duration', 86400);
update_option('limit_login_lockout_notify', '');
update_option('limit_login_onboarding_popup_shown', 1);
update_option('limit_login_hide_dashboard_widget', 1);

update_option('cache-enabler', array_merge((array) get_option('cache-enabler', []), [
    'cache_expires' => 1,
    'cache_expiry_time' => 12,
    'clear_site_cache_on_saved_post' => 1,
    'convert_image_urls_to_webp' => 0,
    'mobile_cache' => 0,
    'compress_cache' => 1,
    'minify_html' => 1,
    'minify_inline_css_js' => 0,
    'excluded_page_paths' => '/^\/(timetable|members|cart|checkout|account|classes)\/?/',
    'excluded_query_strings' => '/^(?!(fbclid|ref|mc_(cid|eid)|utm_(source|medium|campaign|term|content|expid)|gclid|fb_(action_ids|action_types|source)|age-verified|usqp|cn-reloaded|_ga|_ke)).+$/',
    'excluded_cookies' => '/^(wp-postpass|wordpress_logged_in|comment_author|woocommerce_items_in_cart|wp_woocommerce_session)_?/',
]));

update_option('glut_classes_settings', ['cutoff_hours' => 6, 'reminder_hours' => 24, 'horizon_days' => 21, 'renewal_notice_days' => 5]);
WP_CLI::success('Store, payments, login limits and cache configured.');
