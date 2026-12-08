<?php

namespace Glut\Classes\Front;

use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Rest\Controller;
use Glut\Classes\Service\BookingService;
use Glut\Classes\Service\Mailer;
use Glut\Classes\Service\Timetable;

defined('ABSPATH') || exit;

final class Shortcodes
{
    public function __construct(private Timetable $timetable, private BookingService $service)
    {
    }

    public function register(): void
    {
        add_shortcode('glut_timetable', [$this, 'timetable']);
        add_shortcode('glut_member', [$this, 'member']);
        add_shortcode('glut_plans', [$this, 'plans']);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('admin_post_glut_book', [$this, 'handleBook']);
        add_action('admin_post_glut_cancel', [$this, 'handleCancel']);
        add_action('admin_post_nopriv_glut_book', [$this, 'handleGuest']);
        add_action('admin_post_nopriv_glut_cancel', [$this, 'handleGuest']);
        add_filter('authenticate', [$this, 'loginFromMemberPage'], 99, 3);
    }

    public function loginFromMemberPage($user, $username, $password)
    {
        if (empty($_POST['glut_member_login']) || !is_wp_error($user)) {
            return $user;
        }
        $reason = in_array($user->get_error_code(), ['empty_username', 'empty_password'], true) ? 'empty' : 'failed';
        if ($reason === 'failed') {
            do_action('wp_login_failed', is_string($username) ? $username : '', $user);
        }
        $redirect = isset($_POST['redirect_to']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect_to'])), '') : '';
        wp_safe_redirect(add_query_arg(array_filter([
            'login' => $reason,
            'user' => is_string($username) ? rawurlencode(sanitize_user($username)) : '',
            'redirect_to' => $redirect && $redirect !== Mailer::memberUrl() ? rawurlencode($redirect) : '',
        ]), Mailer::memberUrl()));
        exit;
    }

    public function assets(): void
    {
        wp_register_script('glut-timetable', GLUT_CLASSES_URL . 'assets/timetable.js', [], GLUT_CLASSES_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
        wp_localize_script('glut-timetable', 'glutClasses', [
            'root' => esc_url_raw(rest_url(Controller::NS)),
            'nonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : '',
            'loggedIn' => is_user_logged_in(),
            'loginUrl' => esc_url_raw(add_query_arg('redirect_to', rawurlencode($this->currentUrl()), Mailer::memberUrl())),
            'passesUrl' => esc_url_raw(home_url('/passes/')),
            'i18n' => [
                'book' => __('Book', 'glut-classes'),
                'join' => __('Join waitlist', 'glut-classes'),
                'cancel' => __('Cancel', 'glut-classes'),
                'leave' => __('Leave waitlist', 'glut-classes'),
                'booked' => __('Booked', 'glut-classes'),
                'waitlist' => __('Waitlist #%d', 'glut-classes'),
                'login' => __('Log in to book', 'glut-classes'),
                'started' => __('Started', 'glut-classes'),
                'left' => __('%1$d of %2$d left', 'glut-classes'),
                'full' => __('Full, %d waiting', 'glut-classes'),
                'fullNone' => __('Full', 'glut-classes'),
                'credits' => __('%d credits left.', 'glut-classes'),
                'credit' => __('1 credit left.', 'glut-classes'),
                'member' => __('Membership active until %s.', 'glut-classes'),
                'confirmCancel' => __('Cancel this booking? Your credit comes back. Press the button again to confirm.', 'glut-classes'),
                'confirmLate' => __('Free cancellation has closed, so the credit will not come back. Press the button again to confirm.', 'glut-classes'),
                'confirmLeave' => __('Leave the waitlist for this session? Press the button again to confirm.', 'glut-classes'),
                'yesCancel' => __('Yes, cancel', 'glut-classes'),
                'yesLate' => __('Yes, cancel without refund', 'glut-classes'),
                'yesLeave' => __('Yes, leave', 'glut-classes'),
                'keep' => __('Keep it', 'glut-classes'),
                'error' => __('Something went wrong. Please try again.', 'glut-classes'),
                'buy' => __('Buy a class pack', 'glut-classes'),
                'pay' => __('Book, %s', 'glut-classes'),
                'payWait' => __('Join waitlist, %s', 'glut-classes'),
                'none' => __('Nothing on the timetable this day.', 'glut-classes'),
            ],
        ]);
    }

    public function timetable($atts = []): string
    {
        $atts = shortcode_atts(['days' => 7, 'class' => 0, 'level' => 3], $atts, 'glut_timetable');
        $classId = absint($atts['class']);
        $level = max(2, min(5, absint($atts['level'])));
        $days = max(1, min(14, absint($atts['days'])));
        $from = isset($_GET['tt_from']) ? sanitize_text_field(wp_unslash($_GET['tt_from'])) : wp_date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || $from < wp_date('Y-m-d')) {
            $from = wp_date('Y-m-d');
        }
        wp_enqueue_script('glut-timetable');
        $userId = get_current_user_id();
        $data = $this->timetable->days($from, $days, $userId, $classId);
        $account = $userId ? $this->timetable->account($userId) : null;
        $initial = 0;
        foreach ($data as $i => $day) {
            if (array_filter($day['sessions'], static fn($s) => !$s['past'])) {
                $initial = $i;
                break;
            }
        }
        $prev = gmdate('Y-m-d', strtotime($from . ' -' . $days . ' days'));
        $next = gmdate('Y-m-d', strtotime($from . ' +' . $days . ' days'));
        ob_start();
        ?>
        <div class="glut-tt" data-glut-timetable data-from="<?php echo esc_attr($from); ?>" data-days="<?php echo esc_attr((string) $days); ?>" data-class="<?php echo esc_attr((string) $classId); ?>">
            <?php echo $this->flash(); ?>
            <div class="glut-tt__bar">
                <p class="glut-tt__account" data-glut-account>
                    <?php if ($account) : ?>
                        <?php echo esc_html($this->accountLine($account)); ?>
                        <a href="<?php echo esc_url(Mailer::memberUrl()); ?>"><?php esc_html_e('Your bookings', 'glut-classes'); ?></a>
                    <?php else : ?>
                        <?php esc_html_e('First time? Press Book, pay for the session at checkout and you are in.', 'glut-classes'); ?>
                        <a href="<?php echo esc_url(home_url('/visit/')); ?>"><?php esc_html_e('What to bring', 'glut-classes'); ?></a>
                        <?php esc_html_e('Have credits?', 'glut-classes'); ?>
                        <a href="<?php echo esc_url(add_query_arg('redirect_to', rawurlencode($this->currentUrl()), Mailer::memberUrl())); ?>"><?php esc_html_e('Log in', 'glut-classes'); ?></a>
                    <?php endif; ?>
                </p>
                <nav class="glut-tt__weeks" aria-label="<?php esc_attr_e('Other weeks', 'glut-classes'); ?>">
                    <?php if ($from > wp_date('Y-m-d')) : ?>
                        <a href="<?php echo esc_url(add_query_arg('tt_from', $prev)); ?>"><?php esc_html_e('Earlier', 'glut-classes'); ?></a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(add_query_arg('tt_from', $next)); ?>"><?php esc_html_e('Next week', 'glut-classes'); ?></a>
                </nav>
            </div>
            <div class="glut-tt__days" role="tablist" aria-label="<?php esc_attr_e('Days', 'glut-classes'); ?>">
                <?php foreach ($data as $i => $day) : ?>
                    <button type="button" role="tab" class="glut-tt__day-tab" id="glut-tab-<?php echo esc_attr($day['date']); ?>" aria-controls="glut-day-<?php echo esc_attr($day['date']); ?>" aria-selected="<?php echo $i === $initial ? 'true' : 'false'; ?>" tabindex="<?php echo $i === $initial ? '0' : '-1'; ?>">
                        <span><?php echo esc_html($day['short']); ?></span>
                        <strong><?php echo esc_html($day['number']); ?></strong>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php foreach ($data as $i => $day) : ?>
                <section class="glut-tt__day" id="glut-day-<?php echo esc_attr($day['date']); ?>" role="tabpanel" aria-labelledby="glut-tab-<?php echo esc_attr($day['date']); ?>" data-day="<?php echo esc_attr($day['date']); ?>"<?php echo $i === $initial ? ' data-initial' : ''; ?>>
                    <h<?php echo (int) $level; ?> class="glut-tt__date"><?php echo esc_html($day['label']); ?></h<?php echo (int) $level; ?>>
                    <?php if (!$day['sessions']) : ?>
                        <p class="glut-tt__empty"><?php esc_html_e('Nothing on the timetable this day.', 'glut-classes'); ?></p>
                    <?php else : ?>
                        <ol class="glut-tt__list">
                            <?php foreach ($day['sessions'] as $session) : ?>
                                <?php echo $this->row($session, $level + 1); ?>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
            <p class="glut-tt__status" role="status" aria-live="polite" data-glut-status></p>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function row(array $s, int $level = 4): string
    {
        $classes = ['glut-tt__row'];
        if ($s['mine']) {
            $classes[] = 'is-' . $s['mine']['status'];
        }
        if ($s['left'] === 0) {
            $classes[] = 'is-full';
        }
        if ($s['past']) {
            $classes[] = 'is-past';
        }
        ob_start();
        ?>
        <li class="<?php echo esc_attr(implode(' ', $classes)); ?>" data-session="<?php echo esc_attr((string) $s['id']); ?>">
            <p class="glut-tt__time"><time datetime="<?php echo esc_attr($s['starts']); ?>"><?php echo esc_html($s['time']); ?></time><span><?php echo esc_html(sprintf(__('%d min', 'glut-classes'), $s['minutes'])); ?></span></p>
            <div class="glut-tt__what">
                <h<?php echo (int) $level; ?> class="glut-tt__class"><a href="<?php echo esc_url($s['class_url']); ?>"><?php echo esc_html($s['class']); ?></a></h<?php echo (int) $level; ?>>
                <p class="glut-tt__meta"><?php echo esc_html(implode(', ', array_filter([$s['host'], $s['room'], $s['credits'] === 1 ? __('1 credit', 'glut-classes') : sprintf(__('%d credits', 'glut-classes'), $s['credits'])]))); ?></p>
            </div>
            <p class="glut-tt__spots" data-spots><?php echo esc_html($this->spots($s)); ?></p>
            <div class="glut-tt__action" data-action><?php echo $this->action($s); ?></div>
        </li>
        <?php
        return (string) ob_get_clean();
    }

    private function spots(array $s): string
    {
        if ($s['left'] > 0) {
            return sprintf(__('%1$d of %2$d left', 'glut-classes'), $s['left'], $s['capacity']);
        }
        return $s['waiting'] > 0 ? sprintf(__('Full, %d waiting', 'glut-classes'), $s['waiting']) : __('Full', 'glut-classes');
    }

    private function action(array $s): string
    {
        if ($s['past']) {
            return '<span class="glut-tt__note">' . esc_html__('Started', 'glut-classes') . '</span>';
        }
        if ($s['mine']) {
            $label = $s['mine']['status'] === Policy::WAITLIST
                ? sprintf(__('Waitlist #%d', 'glut-classes'), (int) $s['mine']['position'])
                : __('Booked', 'glut-classes');
            $button = $s['mine']['status'] === Policy::WAITLIST ? __('Leave waitlist', 'glut-classes') : __('Cancel', 'glut-classes');
            if (!in_array($s['mine']['status'], [Policy::BOOKED, Policy::WAITLIST], true)) {
                return '<span class="glut-tt__note">' . esc_html($label) . '</span>';
            }
            $late = $s['mine']['status'] === Policy::BOOKED && !$s['refundable_now'] ? ' is-late' : '';
            return '<span class="glut-tt__note">' . esc_html($label) . '</span>' . $this->form('glut_cancel', 'booking', $s['mine']['booking_id'], $button, 'glut-btn--ghost' . $late);
        }
        if (!empty($s['offer'])) {
            return sprintf(
                '<a class="glut-btn%s" href="%s" rel="nofollow">%s</a>',
                $s['left'] > 0 ? '' : ' glut-btn--ghost',
                esc_url($s['offer']['url']),
                esc_html(sprintf($s['left'] > 0 ? __('Book, %s', 'glut-classes') : __('Join waitlist, %s', 'glut-classes'), $s['offer']['price']))
            );
        }
        if (!is_user_logged_in()) {
            return sprintf(
                '<a class="glut-btn glut-btn--ghost" href="%s">%s</a>',
                esc_url(add_query_arg('redirect_to', rawurlencode($this->currentUrl()), Mailer::memberUrl())),
                esc_html__('Log in to book', 'glut-classes')
            );
        }
        return $this->form('glut_book', 'session', $s['id'], $s['left'] > 0 ? __('Book', 'glut-classes') : __('Join waitlist', 'glut-classes'), $s['left'] > 0 ? '' : 'glut-btn--ghost');
    }

    private function form(string $action, string $field, int $id, string $label, string $modifier): string
    {
        return sprintf(
            '<form method="post" action="%1$s" data-glut-form="%2$s"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="%3$s" value="%4$d">%5$s<input type="hidden" name="redirect_to" value="%6$s"><button type="submit" class="glut-btn %7$s">%8$s</button></form>',
            esc_url(admin_url('admin-post.php')),
            esc_attr($action),
            esc_attr($field),
            $id,
            wp_nonce_field($action . '_' . $id, '_glut_nonce', false, false),
            esc_attr($this->currentUrl()),
            esc_attr($modifier),
            esc_html($label)
        );
    }

    public function member(): string
    {
        wp_enqueue_script('glut-timetable');
        if (!is_user_logged_in()) {
            $redirect = isset($_GET['redirect_to']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_GET['redirect_to'])), Mailer::memberUrl()) : Mailer::memberUrl();
            $register = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_registration_url();
            ob_start();
            ?>
            <div class="glut-member glut-member--guest">
                <div class="glut-member__login">
                    <h2><?php esc_html_e('Log in', 'glut-classes'); ?></h2>
                    <?php echo $this->loginNotice(); ?>
                    <?php
                    $marker = static fn() => '<input type="hidden" name="glut_member_login" value="1">';
                    add_filter('login_form_middle', $marker);
                    wp_login_form([
                        'redirect' => $redirect,
                        'label_username' => __('Email or username', 'glut-classes'),
                        'label_remember' => __('Keep me logged in', 'glut-classes'),
                        'label_log_in' => __('Log in', 'glut-classes'),
                        'value_username' => isset($_GET['user']) ? sanitize_user(wp_unslash($_GET['user'])) : '',
                        'remember' => true,
                        'required_username' => true,
                        'required_password' => true,
                    ]);
                    remove_filter('login_form_middle', $marker);
                    ?>
                    <p class="glut-member__lost"><a class="glut-link" href="<?php echo esc_url(wp_lostpassword_url(Mailer::memberUrl())); ?>"><?php esc_html_e('Forgot your password?', 'glut-classes'); ?></a></p>
                </div>
                <div class="glut-member__new">
                    <h2><?php esc_html_e('New here?', 'glut-classes'); ?></h2>
                    <p><?php esc_html_e('Buy a class pack or a membership and your account is made at checkout. Or make one now and buy later.', 'glut-classes'); ?></p>
                    <p><a class="glut-btn" href="<?php echo esc_url(home_url('/passes/')); ?>"><?php esc_html_e('See passes', 'glut-classes'); ?></a> <a class="glut-link" href="<?php echo esc_url($register); ?>"><?php esc_html_e('Make an account', 'glut-classes'); ?></a></p>
                </div>
            </div>
            <?php
            return (string) ob_get_clean();
        }
        $account = $this->timetable->account(get_current_user_id());
        $user = wp_get_current_user();
        ob_start();
        ?>
        <div class="glut-member" data-glut-member>
            <?php echo $this->flash(); ?>
            <div class="glut-member__summary">
                <p class="glut-member__figure"><strong data-glut-credits><?php echo esc_html((string) $account['credits']); ?></strong> <span><?php echo esc_html(_n('credit left', 'credits left', $account['credits'], 'glut-classes')); ?></span></p>
                <p class="glut-member__plan">
                    <?php if ($account['member']) : ?>
                        <?php echo esc_html(sprintf(__('%1$s, active until %2$s.', 'glut-classes'), $account['member_plan'] ?: __('Membership', 'glut-classes'), $account['member_until'])); ?>
                    <?php elseif ($account['member_until']) : ?>
                        <?php echo esc_html(sprintf(__('Your membership ended on %s.', 'glut-classes'), $account['member_until'])); ?>
                    <?php else : ?>
                        <?php esc_html_e('No membership. Each booking uses credits from a pack.', 'glut-classes'); ?>
                    <?php endif; ?>
                    <a class="glut-link" href="<?php echo esc_url(home_url('/passes/')); ?>"><?php esc_html_e('Top up', 'glut-classes'); ?></a>
                </p>
                <p class="glut-member__who"><?php echo esc_html(sprintf(__('Logged in as %s.', 'glut-classes'), $user->display_name)); ?> <a class="glut-link" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php esc_html_e('Log out', 'glut-classes'); ?></a></p>
            </div>
            <div class="glut-member__upcoming">
                <h2><?php esc_html_e('Coming up', 'glut-classes'); ?></h2>
                <?php if (!$account['upcoming']) : ?>
                    <p><?php esc_html_e('No sessions booked yet.', 'glut-classes'); ?> <a class="glut-link" href="<?php echo esc_url(home_url('/timetable/')); ?>"><?php esc_html_e('Open the timetable', 'glut-classes'); ?></a></p>
                <?php else : ?>
                    <ol class="glut-member__list">
                        <?php foreach ($account['upcoming'] as $s) : ?>
                            <li class="glut-member__item is-<?php echo esc_attr($s['mine']['status']); ?>">
                                <p class="glut-member__when"><?php echo esc_html($s['day_label'] . ', ' . $s['time']); ?></p>
                                <h3><?php echo esc_html($s['class']); ?></h3>
                                <p class="glut-member__meta">
                                    <?php
                                    if ($s['mine']['status'] === Policy::WAITLIST) {
                                        echo esc_html(sprintf(__('Number %d on the waitlist. No credit taken yet.', 'glut-classes'), (int) $s['mine']['position']));
                                    } elseif ($s['refundable']) {
                                        echo esc_html(sprintf(__('Free cancellation until %s.', 'glut-classes'), $s['free_cancel_until']));
                                    } else {
                                        esc_html_e('Free cancellation has closed. Cancelling now keeps the credit.', 'glut-classes');
                                    }
                                    ?>
                                </p>
                                <?php if (in_array($s['mine']['status'], [Policy::BOOKED, Policy::WAITLIST], true)) : ?>
                                    <?php echo $this->form('glut_cancel', 'booking', $s['mine']['booking_id'], $s['mine']['status'] === Policy::WAITLIST ? __('Leave waitlist', 'glut-classes') : __('Cancel', 'glut-classes'), 'glut-btn--ghost' . ($s['refundable'] ? '' : ' is-late')); ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
            <div class="glut-member__history">
                <h2><?php esc_html_e('Credits', 'glut-classes'); ?></h2>
                <?php if ($account['history']) : ?>
                    <table class="glut-member__ledger">
                        <thead><tr><th scope="col"><?php esc_html_e('Date', 'glut-classes'); ?></th><th scope="col"><?php esc_html_e('What', 'glut-classes'); ?></th><th scope="col"><?php esc_html_e('Credits', 'glut-classes'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($account['history'] as $entry) : ?>
                            <tr><td><?php echo esc_html($entry['when']); ?></td><td><?php echo esc_html($entry['note'] ? $entry['reason'] . ': ' . $entry['note'] : $entry['reason']); ?></td><td><?php echo esc_html(($entry['delta'] > 0 ? '+' : '') . $entry['delta']); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p><?php esc_html_e('No credits yet.', 'glut-classes'); ?></p>
                <?php endif; ?>
                <?php if ($account['past']) : ?>
                    <h2><?php esc_html_e('Past sessions', 'glut-classes'); ?></h2>
                    <ul class="glut-member__past">
                        <?php foreach ($account['past'] as $p) : ?>
                            <li><span><?php echo esc_html($p['when']); ?></span> <?php echo esc_html($p['class']); ?> <em><?php echo esc_html($p['status_label']); ?></em></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <p class="glut-tt__status" role="status" aria-live="polite" data-glut-status></p>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public function plans($atts = []): string
    {
        if (!function_exists('wc_get_products')) {
            return '';
        }
        $products = wc_get_products([
            'status' => 'publish',
            'limit' => 20,
            'orderby' => 'menu_order',
            'order' => 'ASC',
            'meta_query' => [
                'relation' => 'OR',
                ['key' => '_glut_credits', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'],
                ['key' => '_glut_membership_days', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'],
            ],
        ]);
        $groups = ['packs' => [], 'members' => []];
        foreach ($products as $product) {
            $groups[(int) $product->get_meta('_glut_membership_days') > 0 ? 'members' : 'packs'][] = $product;
        }
        $titles = [
            'packs' => __('Class packs', 'glut-classes'),
            'members' => __('Membership', 'glut-classes'),
        ];
        ob_start();
        ?>
        <div class="glut-plans">
            <?php foreach ($groups as $key => $items) : ?>
                <?php if (!$items) {
                    continue;
                } ?>
                <section class="glut-plans__group">
                    <h3 class="glut-plans__title"><?php echo esc_html($titles[$key]); ?></h3>
                    <ul class="glut-plans__list">
                        <?php foreach ($items as $product) : ?>
                            <li class="glut-plans__item">
                                <p class="glut-plans__name"><?php echo esc_html($product->get_name()); ?></p>
                                <p class="glut-plans__price"><?php echo wp_kses_post(wc_price((float) $product->get_price())); ?></p>
                                <p class="glut-plans__desc"><?php echo esc_html(wp_strip_all_tags($product->get_short_description())); ?></p>
                                <a class="glut-btn" href="<?php echo esc_url(add_query_arg('add-to-cart', $product->get_id(), wc_get_checkout_url())); ?>" rel="nofollow"><?php echo esc_html(sprintf(__('Buy %s', 'glut-classes'), $product->get_name())); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public function handleBook(): void
    {
        $sessionId = isset($_POST['session']) ? absint($_POST['session']) : 0;
        $this->verify('glut_book_' . $sessionId);
        try {
            $booking = $this->service->book(get_current_user_id(), $sessionId);
            $code = $booking->status === Policy::WAITLIST ? 'waitlisted' : 'booked';
        } catch (BookingError $error) {
            $code = $error->reason;
        }
        $this->back($code);
    }

    public function handleCancel(): void
    {
        $bookingId = isset($_POST['booking']) ? absint($_POST['booking']) : 0;
        $this->verify('glut_cancel_' . $bookingId);
        try {
            $result = $this->service->cancel($bookingId, get_current_user_id());
            $code = $result->refunded > 0 ? 'refunded' : 'cancelled';
        } catch (BookingError $error) {
            $code = $error->reason;
        }
        $this->back($code);
    }

    public function handleGuest(): void
    {
        wp_safe_redirect(add_query_arg('redirect_to', rawurlencode($this->redirectTarget()), Mailer::memberUrl()));
        exit;
    }

    private function verify(string $action): void
    {
        $nonce = isset($_POST['_glut_nonce']) ? sanitize_text_field(wp_unslash($_POST['_glut_nonce'])) : '';
        if (!wp_verify_nonce($nonce, $action)) {
            wp_die(esc_html__('This form has expired. Go back and try again.', 'glut-classes'), '', ['response' => 403, 'back_link' => true]);
        }
    }

    private function back(string $code): void
    {
        wp_safe_redirect(add_query_arg('glut_msg', sanitize_key($code), $this->redirectTarget()));
        exit;
    }

    private function redirectTarget(): string
    {
        $target = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash($_POST['redirect_to'])) : '';
        return remove_query_arg('glut_msg', wp_validate_redirect($target, home_url('/timetable/')));
    }

    private function flash(): string
    {
        $code = isset($_GET['glut_msg']) ? sanitize_key(wp_unslash($_GET['glut_msg'])) : '';
        $messages = [
            'booked' => __('Booked. A confirmation is on its way to your inbox.', 'glut-classes'),
            'waitlisted' => __('This session is full, so you are on the waitlist. If a place opens we book you in, take the credits and email you.', 'glut-classes'),
            'refunded' => __('Cancelled. Your credit is back in your account.', 'glut-classes'),
            'cancelled' => __('Cancelled.', 'glut-classes'),
            'no_credits' => __('You need a class pack or a membership to book this session.', 'glut-classes'),
            'duplicate' => __('You already have a place or a waitlist spot in this session.', 'glut-classes'),
            'closed' => __('This session is no longer open for booking.', 'glut-classes'),
            'not_cancellable' => __('This booking can no longer be cancelled.', 'glut-classes'),
            'not_found' => __('That session or booking does not exist.', 'glut-classes'),
        ];
        if (!isset($messages[$code])) {
            return '';
        }
        $extra = $code === 'no_credits' ? ' <a href="' . esc_url(home_url('/passes/')) . '">' . esc_html__('Buy a class pack', 'glut-classes') . '</a>' : '';
        return '<p class="glut-notice" role="status">' . esc_html($messages[$code]) . $extra . '</p>';
    }

    private function loginNotice(): string
    {
        $code = isset($_GET['login']) ? sanitize_key(wp_unslash($_GET['login'])) : '';
        $messages = [
            'failed' => __('That email and password do not match. Check them and try again, or reset your password below.', 'glut-classes'),
            'empty' => __('Fill in your email and your password to log in.', 'glut-classes'),
        ];
        return isset($messages[$code]) ? '<p class="glut-notice glut-notice--error" role="alert">' . esc_html($messages[$code]) . '</p>' : '';
    }

        private function accountLine(array $account): string
    {
        if ($account['member']) {
            return sprintf(__('Membership active until %s.', 'glut-classes'), $account['member_until']);
        }
        return sprintf(_n('%d credit left.', '%d credits left.', $account['credits'], 'glut-classes'), $account['credits']);
    }

    private function currentUrl(): string
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        return remove_query_arg('glut_msg', home_url($uri));
    }
}
