<?php

wp_set_current_user(1);
kses_remove_filters();

function glut_page(string $slug, string $title, string $content, array $meta = [], string $template = ''): int
{
    $existing = get_page_by_path($slug);
    $data = ['post_type' => 'page', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content, 'post_status' => 'publish'];
    if ($existing) {
        $data['ID'] = $existing->ID;
        $id = (int) wp_update_post($data);
    } else {
        $id = (int) wp_insert_post($data);
    }
    foreach ($meta as $key => $value) {
        update_post_meta($id, $key, $value);
    }
    update_post_meta($id, '_wp_page_template', $template ?: 'default');
    return $id;
}

$faq = static function (array $items): string {
    $html = '<div class="faq">';
    foreach ($items as [$q, $a]) {
        $html .= '<details><summary>' . esc_html($q) . '</summary><p>' . esc_html($a) . '</p></details>';
    }
    return $html . '</div>';
};

$home = glut_page('home', 'Glut Sauna & Kaltbad', '', ['glut_description' => 'Wood-fired sauna and cold plunge on the Elbe in Hamburg-Altona. Aufguss rituals, plunge courses and silent evenings on a weekly timetable, booked with class packs or a membership.']);

glut_page('timetable', 'Timetable', '[glut_timetable days="7" level="2"]', [
    'glut_lead' => 'Every session for the next seven days, with the places left right now. One credit books most sessions; cancel up to six hours before and it comes back.',
    'glut_picture' => 'smoke-stove',
    'glut_description' => 'Weekly timetable for Glut in Hamburg-Altona: Aufguss rituals, Elbe plunge courses, breathwork and silent sauna evenings with live places and a waitlist.',
]);

glut_page('passes', 'Passes', "<h2>How credits work</h2><p>Every session on the timetable shows what it costs: one credit for most, two for the plunge course and the birch whisk ritual. Credits do not expire.</p><p>Cancel up to six hours before the start and the credit comes back to your account straight away. After that the place is held for you and the credit is used.</p><p>When a session is full you can join its waitlist without spending anything. If someone cancels, the first person on the list is booked in, the credit is taken and an email goes out at once.</p>[glut_plans]<h2>The month pass</h2><p>Thirty days of unlimited booking from the day you buy it. Five days before it ends we send an email with a one-step renewal link. Nothing is charged automatically.</p>", [
    'glut_lead' => 'Buy credits in packs, or a month of unlimited sessions. Credits are in your account the moment you order; pay at the front desk on your first visit.',
    'glut_picture' => 'ladle-bucket',
    'glut_description' => 'Class packs and the Glut month pass: prices, how credits work, cancellation and the waitlist.',
]);

glut_page('members', 'Your bookings', '[glut_member]', [
    'glut_lead' => 'Credits, membership and every session you have booked, with free cancellation until six hours before the start.',
    'glut_description' => 'Log in to see and cancel your Glut bookings.',
]);

glut_page('visit', 'Visit', '<h2>Getting here</h2><p>Grosse Elbstrasse 212, 22767 Hamburg-Altona, on the water between the fish market and Dockland. Ferry 62 from Landungsbrücken to Dockland, then six minutes west along the river. S-Bahn Königstrasse is twelve minutes on foot. Bike racks at the gate.</p><h2>Open</h2><p>Monday to Friday 07:00 to 22:00. Saturday and Sunday 09:00 to 22:00. The last session starts at 20:30.</p><h2>Questions</h2>' . $faq([
    ['What should I bring?', 'Two towels, a water bottle and flip-flops. Swimwear for the plunge course and Breath and cold. Robes are 5 euros to borrow.'],
    ['Is the sauna clothed or not?', 'In the Ofenraum you sit on your towel without swimwear, as in most German saunas. The plunge course and Breath and cold are in swimwear.'],
    ['How late can I cancel?', 'Up to six hours before the start, and the credit goes straight back to your account. After that the credit is used, because we hold the place for you.'],
    ['How does the waitlist work?', 'Join it when a session is full; nothing is taken from your credits. When someone cancels, the first person on the list who has credits or a membership is booked in and emailed.'],
    ['I have never done a cold plunge.', 'Book the Elbe plunge course first. The coach is beside you on the ladder and nobody is pushed further than they want to go.'],
    ['Does the month pass renew by itself?', 'No. Five days before it ends we email you a renewal link. If you do nothing, it simply ends and any credits you bought stay in your account.'],
    ['Who should not use the sauna?', 'Ask your doctor first if you are pregnant or have heart or blood pressure conditions. Do not come after alcohol.'],
]), [
    'glut_lead' => 'On the Elbe in Altona, six minutes from the ferry. Here is what to bring and what happens when you arrive.',
    'glut_picture' => 'barrel-sauna',
    'glut_description' => 'How to find Glut in Hamburg-Altona, opening hours and answers to common questions about the sauna, plunge and bookings.',
]);

glut_page('credits', 'Picture credits', '', [
    'glut_lead' => 'Every photograph on this site is an open-licence picture from Wikimedia Commons, shown with its creator and licence.',
    'glut_description' => 'Credits for the photographs used on the Glut site.',
], 'page-credits.php');

$privacy = glut_page('privacy', 'Privacy', '<p>Glut stores your name, email address, bookings and credit history to run your account and send booking emails. Payments made online are handled by the payment provider and never stored on this site. Ask at the front desk or by email to see or delete your data.</p>', ['glut_lead' => 'What we keep and why.']);
update_option('wp_page_for_privacy_policy', $privacy);

$shop = [
    'cart' => ['Basket', '[woocommerce_cart]', 'woocommerce_cart_page_id'],
    'checkout' => ['Checkout', '[woocommerce_checkout]', 'woocommerce_checkout_page_id'],
    'account' => ['Account', '[woocommerce_my_account]', 'woocommerce_myaccount_page_id'],
];
foreach ($shop as $slug => [$title, $content, $option]) {
    $old = (int) get_option($option);
    if ($old && get_post_field('post_name', $old) !== $slug) {
        wp_delete_post($old, true);
    }
    update_option($option, glut_page($slug, $title, $content));
}
$shopPage = get_page_by_path('shop');
if ($shopPage) {
    wp_delete_post($shopPage->ID, true);
}
foreach (['sample-page', 'refund_returns'] as $junk) {
    $page = get_page_by_path($junk);
    if ($page) {
        wp_delete_post($page->ID, true);
    }
}
$hello = get_page_by_path('hello-world', OBJECT, 'post');
if ($hello) {
    wp_delete_post($hello->ID, true);
}

update_option('show_on_front', 'page');
update_option('page_on_front', $home);
update_option('blog_public', 1);
WP_CLI::success('Pages ready.');
