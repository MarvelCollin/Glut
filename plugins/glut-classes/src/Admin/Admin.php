<?php

namespace Glut\Classes\Admin;

use Glut\Classes\Content\PostTypes;
use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Ledger;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Data\Slots;
use Glut\Classes\Domain\BookingError;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Install\Schema;
use Glut\Classes\Service\BookingService;
use Glut\Classes\Service\Memberships;
use Glut\Classes\Service\Presenter;
use Glut\Classes\Service\Scheduler;
use Glut\Classes\Settings;

defined('ABSPATH') || exit;

final class Admin
{
    private const CAP = Schema::CAPABILITY;

    public function __construct(
        private Slots $slots,
        private Sessions $sessions,
        private Bookings $bookings,
        private Ledger $ledger,
        private Memberships $memberships,
        private BookingService $service,
        private Scheduler $scheduler,
        private Presenter $presenter
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_menu', [$this, 'tidyMenu'], 999);
        add_action('admin_init', [$this, 'settings']);
        foreach (['glut_save_slot', 'glut_delete_slot', 'glut_generate', 'glut_attendance', 'glut_staff_cancel', 'glut_cancel_session', 'glut_adjust_credits', 'glut_staff_book', 'glut_update_session'] as $action) {
            add_action('admin_post_' . $action, [$this, str_replace('glut_', 'handle_', $action)]);
        }
        add_action('admin_enqueue_scripts', [$this, 'styles']);
        add_action('wp_dashboard_setup', [$this, 'dashboard'], 99);
    }

    public function dashboard(): void
    {
        if (current_user_can(self::CAP)) {
            wp_add_dashboard_widget('glut_today', __('Today at Glut', 'glut-classes'), [$this, 'todayWidget'], null, null, 'normal', 'high');
            global $wp_meta_boxes;
            $high = $wp_meta_boxes['dashboard']['normal']['high'] ?? [];
            $wp_meta_boxes['dashboard']['normal']['high'] = ['glut_today' => $high['glut_today']] + $high;
        }
        remove_action('welcome_panel', 'wp_welcome_panel');
        foreach (['dashboard_quick_press' => 'side', 'dashboard_primary' => 'side', 'dashboard_activity' => 'normal', 'dashboard_site_health' => 'normal', 'woocommerce_dashboard_recent_reviews' => 'normal'] as $box => $context) {
            remove_meta_box($box, 'dashboard', $context);
        }
    }

    public function todayWidget(): void
    {
        $zone = wp_timezone();
        $start = new \DateTimeImmutable('today', $zone);
        $utc = new \DateTimeZone('UTC');
        $rows = $this->sessions->between(
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
            true
        );
        echo '<div class="glut-admin">';
        if (!$rows) {
            echo '<p>' . esc_html__('No sessions today.', 'glut-classes') . '</p>';
        } else {
            echo '<table class="widefat striped glut-today"><thead><tr><th scope="col">' . esc_html__('Time', 'glut-classes') . '</th><th scope="col">' . esc_html__('Class', 'glut-classes') . '</th><th scope="col">' . esc_html__('Booked', 'glut-classes') . '</th></tr></thead><tbody>';
            $now = current_time('mysql', true);
            foreach ($rows as $row) {
                $s = $this->presenter->session($row);
                $state = $row->status !== 'scheduled' ? __('cancelled', 'glut-classes') : ($row->ends_at <= $now ? __('done', 'glut-classes') : ($row->starts_at <= $now ? __('running now', 'glut-classes') : ''));
                printf(
                    '<tr%1$s><td><a href="%2$s"><strong>%3$s</strong></a>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
                    $row->starts_at <= $now && $row->ends_at > $now ? ' class="is-now"' : '',
                    esc_url(add_query_arg(['page' => 'glut', 'session' => (int) $row->id], admin_url('admin.php'))),
                    esc_html($s['time']),
                    $state ? ' <span class="description">' . esc_html($state) . '</span>' : '',
                    esc_html($s['class']),
                    esc_html(sprintf(__('%1$d of %2$d, %3$d waiting', 'glut-classes'), $s['taken'], $s['capacity'], $s['waiting']))
                );
            }
            echo '</tbody></table>';
        }
        printf('<p><a href="%s">%s</a></p></div>', esc_url(admin_url('admin.php?page=glut')), esc_html__('All sessions and rosters', 'glut-classes'));
    }

    public function styles(string $hook): void
    {
        if (str_contains($hook, 'glut') || $hook === 'index.php') {
            wp_enqueue_style('glut-admin', GLUT_CLASSES_URL . 'assets/admin.css', [], GLUT_CLASSES_VERSION);
        }
    }

    public function menu(): void
    {
        add_menu_page(__('Glut classes', 'glut-classes'), __('Classes', 'glut-classes'), self::CAP, 'glut', [$this, 'sessionsPage'], 'dashicons-calendar-alt', 26);
        add_submenu_page('glut', __('Sessions and attendance', 'glut-classes'), __('Sessions', 'glut-classes'), self::CAP, 'glut', [$this, 'sessionsPage']);
        add_submenu_page('glut', __('Weekly timetable', 'glut-classes'), __('Weekly timetable', 'glut-classes'), self::CAP, 'glut-timetable', [$this, 'timetablePage']);
        add_submenu_page('glut', __('Members', 'glut-classes'), __('Members', 'glut-classes'), self::CAP, 'glut-members', [$this, 'membersPage']);
        add_submenu_page('glut', __('Rooms', 'glut-classes'), __('Rooms', 'glut-classes'), self::CAP, 'edit-tags.php?taxonomy=' . PostTypes::ROOM . '&post_type=' . PostTypes::CLASS_TYPE);
        add_submenu_page('glut', __('Booking settings', 'glut-classes'), __('Settings', 'glut-classes'), 'manage_options', 'glut-settings', [$this, 'settingsPage']);
    }

    public function tidyMenu(): void
    {
        global $submenu;
        $first = ['glut', 'glut-timetable', 'glut-members'];
        $items = $submenu['glut'] ?? [];
        usort($items, function (array $a, array $b) use ($first) {
            $rank = fn(array $item) => ($found = array_search($item[2], $first, true)) === false ? count($first) : $found;
            return $rank($a) <=> $rank($b);
        });
        $submenu['glut'] = $items;
        remove_menu_page('woocommerce-marketing');
    }

    public function settings(): void
    {
        register_setting('glut_settings', Settings::OPTION, ['type' => 'array', 'sanitize_callback' => [Settings::class, 'sanitize'], 'default' => Settings::defaults()]);
    }

    public function sessionsPage(): void
    {
        $this->guard();
        $sessionId = isset($_GET['session']) ? absint($_GET['session']) : 0;
        if ($sessionId) {
            $this->rosterPage($sessionId);
            return;
        }
        $from = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $to = gmdate('Y-m-d H:i:s', time() + 14 * DAY_IN_SECONDS);
        $rows = $this->sessions->between($from, $to, true);
        echo '<div class="wrap glut-admin"><h1>' . esc_html__('Sessions and attendance', 'glut-classes') . '</h1>';
        $this->notice();
        echo '<p>' . esc_html__('Yesterday and the next 14 days. Open a session to see who is booked, mark attendance or cancel.', 'glut-classes') . '</p>';
        if (!$rows) {
            echo '<p>' . esc_html__('No sessions. Add weekly slots and generate sessions under Weekly timetable.', 'glut-classes') . '</p></div>';
            return;
        }
        $today = wp_date('Y-m-d');
        $days = [];
        foreach ($rows as $row) {
            $s = $this->presenter->session($row);
            $days[$s['day']][] = [$row, $s];
        }
        foreach ($days as $day => $items) {
            $label = $items[0][1]['day_label'];
            if ($day === $today) {
                $label = sprintf(__('Today, %s', 'glut-classes'), $label);
            } elseif ($day < $today) {
                $label = sprintf(__('Yesterday, %s', 'glut-classes'), $label);
            }
            printf('<h2 class="glut-admin__day%s">%s</h2>', $day === $today ? ' is-today' : '', esc_html($label));
            echo '<table class="widefat striped glut-admin__sessions"><thead><tr>';
            foreach ([__('Time', 'glut-classes'), __('Class', 'glut-classes'), __('Host', 'glut-classes'), __('Room', 'glut-classes'), __('Booked', 'glut-classes'), __('Waitlist', 'glut-classes'), __('Status', 'glut-classes')] as $head) {
                echo '<th scope="col">' . esc_html($head) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach ($items as [$row, $s]) {
                $url = add_query_arg(['page' => 'glut', 'session' => (int) $row->id], admin_url('admin.php'));
                printf(
                    '<tr><td><a href="%1$s"><strong>%2$s</strong></a></td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$d / %7$d</td><td>%8$d</td><td>%9$s</td></tr>',
                    esc_url($url),
                    esc_html($s['time'] . ' to ' . $s['ends_time']),
                    esc_html($s['class']),
                    esc_html($s['host']),
                    esc_html($s['room']),
                    (int) $s['taken'],
                    (int) $s['capacity'],
                    (int) $s['waiting'],
                    esc_html($row->status === 'scheduled' ? __('Scheduled', 'glut-classes') : __('Cancelled', 'glut-classes'))
                );
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    private function rosterPage(int $sessionId): void
    {
        $row = $this->sessions->find($sessionId);
        if (!$row) {
            echo '<div class="wrap"><p>' . esc_html__('Session not found.', 'glut-classes') . '</p></div>';
            return;
        }
        $row->taken = $this->sessions->taken($sessionId);
        $s = $this->presenter->session($row);
        $bookings = $this->bookings->forSession($sessionId);
        echo '<div class="wrap glut-admin">';
        printf('<p><a href="%s">&larr; %s</a></p>', esc_url(admin_url('admin.php?page=glut')), esc_html__('All sessions', 'glut-classes'));
        printf('<h1>%s</h1>', esc_html(sprintf('%s, %s %s', $s['class'], $s['day_label'], $s['time'])));
        $this->notice();
        printf(
            '<p>%s</p>',
            esc_html(sprintf(__('%1$s in the %2$s. %3$d of %4$d places taken, %5$d waiting. Free cancellation until %6$s.', 'glut-classes'), $s['host'], $s['room'], $s['taken'], $s['capacity'], count(array_filter($bookings, static fn($b) => $b->status === Policy::WAITLIST)), $s['free_cancel_until']))
        );
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('glut_attendance_' . $sessionId);
        echo '<input type="hidden" name="action" value="glut_attendance"><input type="hidden" name="session" value="' . esc_attr((string) $sessionId) . '">';
        $cancelForms = [];
        echo '<table class="widefat striped glut-roster"><thead><tr>';
        foreach ([__('Member', 'glut-classes'), __('Email', 'glut-classes'), __('Status', 'glut-classes'), __('Paid with', 'glut-classes'), __('Attendance', 'glut-classes'), ''] as $head) {
            echo '<th scope="col">' . esc_html($head) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$bookings) {
            echo '<tr><td colspan="6">' . esc_html__('Nobody has booked yet.', 'glut-classes') . '</td></tr>';
        }
        foreach ($bookings as $booking) {
            $holds = in_array($booking->status, Policy::HOLDS_SPOT, true);
            echo '<tr>';
            printf('<td>%s</td><td>%s</td>', esc_html($booking->display_name ?: '#' . $booking->user_id), esc_html($booking->user_email));
            $label = $this->presenter->statusLabel($booking->status);
            if ($booking->status === Policy::WAITLIST) {
                $label = sprintf(__('Waitlist #%d', 'glut-classes'), $this->bookings->waitlistPosition($booking));
            }
            printf('<td><span class="glut-status glut-status--%s">%s</span></td>', esc_attr($booking->status), esc_html($label));
            printf('<td>%s</td>', esc_html($booking->source === 'membership' ? __('Membership', 'glut-classes') : sprintf(_n('%d credit', '%d credits', (int) $booking->credits_used, 'glut-classes'), (int) $booking->credits_used)));
            echo '<td>';
            if ($holds) {
                printf('<label class="screen-reader-text" for="att-%1$d">%2$s</label><select id="att-%1$d" name="attendance[%1$d]">', (int) $booking->id, esc_html__('Attendance', 'glut-classes'));
                foreach ([Policy::BOOKED => __('Not marked', 'glut-classes'), Policy::ATTENDED => __('Attended', 'glut-classes'), Policy::NO_SHOW => __('No show', 'glut-classes')] as $value => $text) {
                    printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($booking->status, $value, false), esc_html($text));
                }
                echo '</select>';
            }
            echo '</td><td>';
            if ($booking->status === Policy::BOOKED || $booking->status === Policy::WAITLIST) {
                $cancelForms[] = (int) $booking->id;
                printf(
                    '<button type="submit" class="button-link button-link-delete" form="glut-cancel-%d" onclick="return confirm(\'%s\');">%s</button>',
                    (int) $booking->id,
                    esc_js(__('Cancel this booking and return the credit?', 'glut-classes')),
                    esc_html__('Cancel and return credit', 'glut-classes')
                );
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ($bookings) {
            submit_button(__('Save attendance', 'glut-classes'));
        }
        echo '</form>';
        foreach ($cancelForms as $bookingId) {
            printf('<form id="glut-cancel-%1$d" method="post" action="%2$s" hidden><input type="hidden" name="action" value="glut_staff_cancel"><input type="hidden" name="booking" value="%1$d"><input type="hidden" name="refund" value="1">', $bookingId, esc_url(admin_url('admin-post.php')));
            wp_nonce_field('glut_staff_cancel_' . $bookingId);
            echo '</form>';
        }
        if ($row->status === 'scheduled' && strtotime($row->starts_at . ' UTC') > time()) {
            $this->deskForms($sessionId, $row, $s);
        }
        if ($row->status === 'scheduled') {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="glut-danger">';
            wp_nonce_field('glut_cancel_session_' . $sessionId);
            echo '<input type="hidden" name="action" value="glut_cancel_session"><input type="hidden" name="session" value="' . esc_attr((string) $sessionId) . '">';
            submit_button(__('Cancel this session for everyone', 'glut-classes'), 'delete', 'submit', false, ['onclick' => "return confirm('" . esc_js(__('Cancel the session, return every credit and email everyone booked?', 'glut-classes')) . "');"]);
            echo '</form>';
        }
        echo '</div>';
    }

    private function deskForms(int $sessionId, object $row, array $s): void
    {
        $members = get_users(['role__in' => ['customer', 'subscriber'], 'orderby' => 'display_name', 'number' => 300, 'fields' => ['display_name', 'user_email']]);
        echo '<div class="glut-desk">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="glut-desk__card">';
        wp_nonce_field('glut_staff_book_' . $sessionId);
        printf('<input type="hidden" name="action" value="glut_staff_book"><input type="hidden" name="session" value="%d">', $sessionId);
        echo '<h2>' . esc_html__('Book someone in', 'glut-classes') . '</h2>';
        echo '<p class="description">' . esc_html__('For a phone call or someone at the desk. Type their email; a new email makes a new account and sends them a login.', 'glut-classes') . '</p>';
        echo '<p><label for="glut-desk-email">' . esc_html__('Email', 'glut-classes') . '</label><br><input type="email" id="glut-desk-email" name="email" class="regular-text" list="glut-members" required autocomplete="off"></p>';
        echo '<datalist id="glut-members">';
        foreach ($members as $member) {
            printf('<option value="%s">%s</option>', esc_attr($member->user_email), esc_html($member->display_name));
        }
        echo '</datalist>';
        echo '<p><label for="glut-desk-name">' . esc_html__('Name (only for someone new)', 'glut-classes') . '</label><br><input type="text" id="glut-desk-name" name="name" class="regular-text" autocomplete="off"></p>';
        printf(
            '<p><label><input type="checkbox" name="paid" value="1" checked> %s</label></p>',
            esc_html(sprintf(_n('They paid at the desk (adds the %d credit this session costs if they are short)', 'They paid at the desk (adds the %d credits this session costs if they are short)', $s['credits'], 'glut-classes'), $s['credits']))
        );
        submit_button(__('Book them in', 'glut-classes'), 'primary', 'submit', false);
        echo '</form>';
        $hosts = get_posts(['post_type' => PostTypes::INSTRUCTOR, 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC']);
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="glut-desk__card">';
        wp_nonce_field('glut_update_session_' . $sessionId);
        printf('<input type="hidden" name="action" value="glut_update_session"><input type="hidden" name="session" value="%d">', $sessionId);
        echo '<h2>' . esc_html__('Change this session only', 'glut-classes') . '</h2>';
        echo '<p class="description">' . esc_html__('A host off sick, or room for more people today. The weekly timetable stays as it is. Extra places go to the waitlist first.', 'glut-classes') . '</p>';
        echo '<p><label for="glut-session-host">' . esc_html__('Host', 'glut-classes') . '</label><br><select id="glut-session-host" name="instructor_id"><option value="0">' . esc_html__('None', 'glut-classes') . '</option>';
        foreach ($hosts as $host) {
            printf('<option value="%d"%s>%s</option>', (int) $host->ID, selected((int) $row->instructor_id, $host->ID, false), esc_html($host->post_title));
        }
        echo '</select></p>';
        printf('<p><label for="glut-session-cap">%s</label><br><input type="number" id="glut-session-cap" name="capacity" min="%d" max="200" value="%d" class="small-text" required></p>', esc_html__('Places', 'glut-classes'), max(1, (int) $s['taken']), (int) $row->capacity);
        submit_button(__('Save this session', 'glut-classes'), 'secondary', 'submit', false);
        echo '</form></div>';
    }

    public function timetablePage(): void
    {
        $this->guard();
        $editing = isset($_GET['slot']) ? $this->slots->find(absint($_GET['slot'])) : null;
        $classes = get_posts(['post_type' => PostTypes::CLASS_TYPE, 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC']);
        $hosts = get_posts(['post_type' => PostTypes::INSTRUCTOR, 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC']);
        $days = $this->weekdays();
        echo '<div class="wrap glut-admin"><h1>' . esc_html__('Weekly timetable', 'glut-classes') . '</h1>';
        $this->notice();
        echo '<p>' . esc_html(sprintf(__('Each slot repeats every week. Sessions are created %d days ahead every night; existing sessions keep their bookings when you change a slot.', 'glut-classes'), Settings::get('horizon_days'))) . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('Day', 'glut-classes'), __('Time', 'glut-classes'), __('Class', 'glut-classes'), __('Host', 'glut-classes'), __('Places', 'glut-classes'), __('Active', 'glut-classes'), ''] as $head) {
            echo '<th scope="col">' . esc_html($head) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $deleteForms = [];
        foreach ($this->slots->all() as $slot) {
            $edit = add_query_arg(['page' => 'glut-timetable', 'slot' => (int) $slot->id], admin_url('admin.php'));
            $deleteForms[] = (int) $slot->id;
            printf(
                '<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td><a href="%7$s">%8$s</a> | <button type="submit" class="button-link button-link-delete" form="glut-delete-slot-%9$d" onclick="return confirm(\'%10$s\');">%11$s</button></td></tr>',
                esc_html($days[(int) $slot->weekday]),
                esc_html(substr($slot->start_time, 0, 5)),
                esc_html($this->presenter->title((int) $slot->class_id)),
                esc_html($slot->instructor_id ? $this->presenter->title((int) $slot->instructor_id) : ''),
                esc_html($slot->capacity ? (string) $slot->capacity : (string) PostTypes::meta((int) $slot->class_id, 'glut_capacity')),
                esc_html($slot->active ? __('Yes', 'glut-classes') : __('Paused', 'glut-classes')),
                esc_url($edit),
                esc_html__('Edit', 'glut-classes'),
                (int) $slot->id,
                esc_js(__('Delete this weekly slot? Sessions already created stay.', 'glut-classes')),
                esc_html__('Delete', 'glut-classes')
            );
        }
        echo '</tbody></table>';
        foreach ($deleteForms as $slotId) {
            printf('<form id="glut-delete-slot-%1$d" method="post" action="%2$s" hidden><input type="hidden" name="action" value="glut_delete_slot"><input type="hidden" name="slot" value="%1$d">', $slotId, esc_url(admin_url('admin-post.php')));
            wp_nonce_field('glut_delete_slot_' . $slotId);
            echo '</form>';
        }
        echo '<h2>' . esc_html($editing ? __('Edit slot', 'glut-classes') : __('Add a weekly slot', 'glut-classes')) . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="glut_save_slot">';
        wp_nonce_field('glut_save_slot');
        if ($editing) {
            echo '<input type="hidden" name="slot" value="' . esc_attr((string) $editing->id) . '">';
        }
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="glut-class">' . esc_html__('Class', 'glut-classes') . '</label></th><td><select id="glut-class" name="class_id" required>';
        foreach ($classes as $class) {
            printf('<option value="%d"%s>%s</option>', (int) $class->ID, selected($editing->class_id ?? 0, $class->ID, false), esc_html($class->post_title));
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="glut-host">' . esc_html__('Host', 'glut-classes') . '</label></th><td><select id="glut-host" name="instructor_id"><option value="0">' . esc_html__('None', 'glut-classes') . '</option>';
        foreach ($hosts as $host) {
            printf('<option value="%d"%s>%s</option>', (int) $host->ID, selected($editing->instructor_id ?? 0, $host->ID, false), esc_html($host->post_title));
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="glut-day">' . esc_html__('Day', 'glut-classes') . '</label></th><td><select id="glut-day" name="weekday">';
        foreach ($days as $num => $name) {
            printf('<option value="%d"%s>%s</option>', $num, selected($editing->weekday ?? 1, $num, false), esc_html($name));
        }
        echo '</select></td></tr>';
        printf('<tr><th><label for="glut-time">%s</label></th><td><input type="time" id="glut-time" name="start_time" value="%s" required step="300"></td></tr>', esc_html__('Starts', 'glut-classes'), esc_attr(isset($editing->start_time) ? substr($editing->start_time, 0, 5) : '18:00'));
        printf('<tr><th><label for="glut-cap">%s</label></th><td><input type="number" id="glut-cap" name="capacity" min="1" max="200" value="%s" class="small-text"> <span class="description">%s</span></td></tr>', esc_html__('Places', 'glut-classes'), esc_attr((string) ($editing->capacity ?? '')), esc_html__('Leave empty to use the class default.', 'glut-classes'));
        printf('<tr><th>%s</th><td><label><input type="checkbox" name="active" value="1"%s> %s</label></td></tr>', esc_html__('Active', 'glut-classes'), checked($editing->active ?? 1, 1, false), esc_html__('Create sessions from this slot', 'glut-classes'));
        echo '</tbody></table>';
        submit_button($editing ? __('Save slot', 'glut-classes') : __('Add slot', 'glut-classes'));
        echo '</form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="glut_generate">';
        wp_nonce_field('glut_generate');
        submit_button(__('Create sessions now', 'glut-classes'), 'secondary');
        echo '</form></div>';
    }

    public function membersPage(): void
    {
        $this->guard();
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $ids = array_unique(array_merge($this->ledger->userIds(), array_map('intval', get_users(['meta_key' => Memberships::UNTIL, 'fields' => 'ID', 'number' => 500]))));
        $users = $ids ? get_users(['include' => $ids, 'search' => $search ? '*' . $search . '*' : '', 'orderby' => 'display_name', 'number' => 200]) : [];
        $balances = $this->ledger->balances($ids);
        $counts = $this->bookings->countsByUser($ids);
        echo '<div class="wrap glut-admin"><h1>' . esc_html__('Members', 'glut-classes') . '</h1>';
        $this->notice();
        echo '<form method="get"><input type="hidden" name="page" value="glut-members"><p class="search-box"><label class="screen-reader-text" for="glut-member-search">' . esc_html__('Search members', 'glut-classes') . '</label><input type="search" id="glut-member-search" name="s" value="' . esc_attr($search) . '"> ';
        submit_button(__('Search', 'glut-classes'), '', '', false);
        echo '</p></form>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('Member', 'glut-classes'), __('Email', 'glut-classes'), __('Credits', 'glut-classes'), __('Membership', 'glut-classes'), __('Open bookings', 'glut-classes'), __('Attended', 'glut-classes'), __('No shows', 'glut-classes'), __('Adjust credits', 'glut-classes')] as $head) {
            echo '<th scope="col">' . esc_html($head) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$users) {
            echo '<tr><td colspan="8">' . esc_html__('No members with credits or a membership yet.', 'glut-classes') . '</td></tr>';
        }
        foreach ($users as $user) {
            $until = $this->memberships->until($user->ID);
            $count = $counts[$user->ID] ?? null;
            echo '<tr>';
            printf('<td><a href="%s">%s</a></td><td>%s</td><td><strong>%d</strong></td>', esc_url(get_edit_user_link($user->ID)), esc_html($user->display_name), esc_html($user->user_email), (int) ($balances[$user->ID] ?? 0));
            printf('<td>%s</td>', esc_html($until ? ($this->memberships->isActive($user->ID) ? sprintf(__('Until %s', 'glut-classes'), wp_date('j M Y', strtotime($until . ' UTC'))) : sprintf(__('Ended %s', 'glut-classes'), wp_date('j M Y', strtotime($until . ' UTC')))) : '-'));
            printf('<td>%d</td><td>%d</td><td>%d</td>', (int) ($count->open ?? 0), (int) ($count->attended ?? 0), (int) ($count->no_show ?? 0));
            echo '<td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="glut-inline">';
            wp_nonce_field('glut_adjust_credits_' . $user->ID);
            printf('<input type="hidden" name="action" value="glut_adjust_credits"><input type="hidden" name="user" value="%1$d"><label class="screen-reader-text" for="adj-%1$d">%2$s</label><input type="number" id="adj-%1$d" name="delta" class="small-text" min="-50" max="50" required> <label class="screen-reader-text" for="note-%1$d">%3$s</label><input type="text" id="note-%1$d" name="note" placeholder="%3$s"> ', (int) $user->ID, esc_html__('Credits to add or remove', 'glut-classes'), esc_attr__('Reason', 'glut-classes'));
            submit_button(__('Apply', 'glut-classes'), 'small', '', false);
            echo '</form></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public function settingsPage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to change booking settings.', 'glut-classes'), '', ['response' => 403]);
        }
        $values = Settings::all();
        $fields = [
            'cutoff_hours' => __('Free cancellation closes this many hours before the start', 'glut-classes'),
            'reminder_hours' => __('Send the reminder email this many hours before the start', 'glut-classes'),
            'horizon_days' => __('Create sessions this many days ahead', 'glut-classes'),
            'renewal_notice_days' => __('Warn members this many days before their membership ends', 'glut-classes'),
        ];
        echo '<div class="wrap glut-admin"><h1>' . esc_html__('Booking settings', 'glut-classes') . '</h1><form method="post" action="options.php">';
        settings_fields('glut_settings');
        echo '<table class="form-table"><tbody>';
        foreach ($fields as $key => $label) {
            printf('<tr><th><label for="glut-%1$s">%2$s</label></th><td><input type="number" id="glut-%1$s" name="%3$s[%1$s]" value="%4$d" class="small-text" min="0"></td></tr>', esc_attr($key), esc_html($label), esc_attr(Settings::OPTION), (int) $values[$key]);
        }
        echo '</tbody></table>';
        submit_button();
        echo '</form></div>';
    }

    public function handle_save_slot(): void
    {
        $this->guard();
        check_admin_referer('glut_save_slot');
        $time = isset($_POST['start_time']) ? sanitize_text_field(wp_unslash($_POST['start_time'])) : '';
        $classId = isset($_POST['class_id']) ? absint($_POST['class_id']) : 0;
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) || get_post_type($classId) !== PostTypes::CLASS_TYPE) {
            $this->redirect('glut-timetable', 'invalid');
        }
        $this->slots->save([
            'class_id' => $classId,
            'instructor_id' => isset($_POST['instructor_id']) ? absint($_POST['instructor_id']) : 0,
            'weekday' => isset($_POST['weekday']) ? absint($_POST['weekday']) : 1,
            'start_time' => $time . ':00',
            'capacity' => isset($_POST['capacity']) ? absint($_POST['capacity']) : 0,
            'active' => !empty($_POST['active']),
        ], isset($_POST['slot']) ? absint($_POST['slot']) : 0);
        $this->scheduler->generate();
        $this->redirect('glut-timetable', 'saved');
    }

    public function handle_delete_slot(): void
    {
        $this->guard();
        $slotId = isset($_POST['slot']) ? absint($_POST['slot']) : 0;
        check_admin_referer('glut_delete_slot_' . $slotId);
        $this->slots->delete($slotId);
        $this->redirect('glut-timetable', 'deleted');
    }

    public function handle_generate(): void
    {
        $this->guard();
        check_admin_referer('glut_generate');
        $count = $this->scheduler->generate();
        $this->redirect('glut-timetable', 'generated', ['count' => $count]);
    }

    public function handle_attendance(): void
    {
        $this->guard();
        $sessionId = isset($_POST['session']) ? absint($_POST['session']) : 0;
        check_admin_referer('glut_attendance_' . $sessionId);
        $marks = isset($_POST['attendance']) && is_array($_POST['attendance']) ? wp_unslash($_POST['attendance']) : [];
        foreach ($marks as $bookingId => $status) {
            $booking = $this->bookings->find(absint($bookingId));
            if (!$booking || (int) $booking->session_id !== $sessionId || $booking->status === sanitize_key($status)) {
                continue;
            }
            try {
                $this->service->markAttendance((int) $booking->id, sanitize_key($status));
            } catch (BookingError) {
                continue;
            }
        }
        $this->redirect('glut', 'attendance', ['session' => $sessionId]);
    }

    public function handle_staff_cancel(): void
    {
        $this->guard();
        $bookingId = isset($_POST['booking']) ? absint($_POST['booking']) : 0;
        check_admin_referer('glut_staff_cancel_' . $bookingId);
        $booking = $this->bookings->find($bookingId);
        try {
            $this->service->cancel($bookingId, get_current_user_id(), true, !empty($_POST['refund']));
            $code = 'cancelled';
        } catch (BookingError) {
            $code = 'invalid';
        }
        $this->redirect('glut', $code, ['session' => $booking ? (int) $booking->session_id : 0]);
    }

    public function handle_cancel_session(): void
    {
        $this->guard();
        $sessionId = isset($_POST['session']) ? absint($_POST['session']) : 0;
        check_admin_referer('glut_cancel_session_' . $sessionId);
        try {
            $count = $this->service->cancelSession($sessionId);
            $this->redirect('glut', 'session_cancelled', ['session' => $sessionId, 'count' => $count]);
        } catch (BookingError) {
            $this->redirect('glut', 'invalid', ['session' => $sessionId]);
        }
    }

    public function handle_staff_book(): void
    {
        $this->guard();
        $sessionId = isset($_POST['session']) ? absint($_POST['session']) : 0;
        check_admin_referer('glut_staff_book_' . $sessionId);
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        if (!is_email($email)) {
            $this->redirect('glut', 'bad_email', ['session' => $sessionId]);
        }
        $user = get_user_by('email', $email);
        $created = false;
        if (!$user) {
            $userId = function_exists('wc_create_new_customer')
                ? wc_create_new_customer($email, '', '', ['first_name' => strtok($name, ' ') ?: '', 'last_name' => trim((string) strstr($name, ' ')), 'display_name' => $name ?: $email])
                : wp_insert_user(['user_login' => $email, 'user_email' => $email, 'user_pass' => wp_generate_password(), 'display_name' => $name ?: $email, 'role' => 'subscriber']);
            if (is_wp_error($userId)) {
                $this->redirect('glut', 'bad_email', ['session' => $sessionId]);
            }
            if ($name) {
                wp_update_user(['ID' => $userId, 'display_name' => $name]);
            }
            $user = get_userdata($userId);
            $created = true;
        }
        try {
            $booking = $this->service->bookAtDesk((int) $user->ID, $sessionId, !empty($_POST['paid']));
            $code = $booking->status === Policy::WAITLIST ? 'desk_waitlist' : ($created ? 'desk_new' : 'desk_booked');
        } catch (BookingError $error) {
            $code = 'desk_' . $error->reason;
        }
        $this->redirect('glut', $code, ['session' => $sessionId]);
    }

    public function handle_update_session(): void
    {
        $this->guard();
        $sessionId = isset($_POST['session']) ? absint($_POST['session']) : 0;
        check_admin_referer('glut_update_session_' . $sessionId);
        $instructorId = isset($_POST['instructor_id']) ? absint($_POST['instructor_id']) : 0;
        if ($instructorId && get_post_type($instructorId) !== PostTypes::INSTRUCTOR) {
            $instructorId = 0;
        }
        try {
            $count = $this->service->updateSession($sessionId, isset($_POST['capacity']) ? absint($_POST['capacity']) : 0, $instructorId);
            $this->redirect('glut', 'session_saved', ['session' => $sessionId, 'count' => $count]);
        } catch (BookingError $error) {
            $this->redirect('glut', $error->reason === 'over_capacity' ? 'over_capacity' : 'invalid', ['session' => $sessionId]);
        }
    }

    public function handle_adjust_credits(): void
    {
        $this->guard();
        $userId = isset($_POST['user']) ? absint($_POST['user']) : 0;
        check_admin_referer('glut_adjust_credits_' . $userId);
        $delta = isset($_POST['delta']) ? (int) wp_unslash($_POST['delta']) : 0;
        $delta = max(-50, min(50, $delta));
        if (!$userId || !get_userdata($userId) || $delta === 0) {
            $this->redirect('glut-members', 'invalid');
        }
        $note = isset($_POST['note']) ? sanitize_text_field(wp_unslash($_POST['note'])) : '';
        $this->ledger->add($userId, $delta, 'adjustment', null, $note ?: __('Adjusted by the desk', 'glut-classes'));
        $this->redirect('glut-members', 'adjusted');
    }

    private function guard(): void
    {
        if (!current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to manage classes.', 'glut-classes'), '', ['response' => 403]);
        }
    }

    private function redirect(string $page, string $code, array $args = []): void
    {
        wp_safe_redirect(add_query_arg(array_merge(['page' => $page, 'glut_notice' => $code], $args), admin_url('admin.php')));
        exit;
    }

    private function notice(): void
    {
        $code = isset($_GET['glut_notice']) ? sanitize_key(wp_unslash($_GET['glut_notice'])) : '';
        $count = isset($_GET['count']) ? absint($_GET['count']) : 0;
        $messages = [
            'saved' => __('Slot saved and sessions created.', 'glut-classes'),
            'deleted' => __('Slot deleted.', 'glut-classes'),
            'generated' => sprintf(_n('%d new session created.', '%d new sessions created.', $count, 'glut-classes'), $count),
            'attendance' => __('Attendance saved.', 'glut-classes'),
            'cancelled' => __('Booking cancelled and the member emailed.', 'glut-classes'),
            'session_cancelled' => sprintf(_n('Session cancelled. %d person was emailed.', 'Session cancelled. %d people were emailed.', $count, 'glut-classes'), $count),
            'adjusted' => __('Credits adjusted.', 'glut-classes'),
            'invalid' => __('That did not work. Check the values and try again.', 'glut-classes'),
            'desk_booked' => __('Booked in and emailed.', 'glut-classes'),
            'desk_new' => __('New account made, booked in and emailed, with a link to set a password.', 'glut-classes'),
            'desk_waitlist' => __('The session is full, so they are on the waitlist. Nothing was charged.', 'glut-classes'),
            'desk_no_credits' => __('Not booked: they have no credits or membership. Tick "They paid at the desk" if they paid, or sell them a pass.', 'glut-classes'),
            'desk_duplicate' => __('They already have a place or a waitlist spot in this session.', 'glut-classes'),
            'desk_closed' => __('This session has started or was cancelled, so it cannot be booked.', 'glut-classes'),
            'bad_email' => __('That email does not look right. Check it and try again.', 'glut-classes'),
            'session_saved' => $count
                ? sprintf(_n('Session saved. %d person moved up from the waitlist and was emailed.', 'Session saved. %d people moved up from the waitlist and were emailed.', $count, 'glut-classes'), $count)
                : __('Session saved.', 'glut-classes'),
            'over_capacity' => __('Not saved: more people are booked than that. Cancel bookings first.', 'glut-classes'),
        ];
        $errors = ['invalid', 'desk_no_credits', 'desk_duplicate', 'desk_closed', 'bad_email', 'over_capacity'];
        if (isset($messages[$code])) {
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', in_array($code, $errors, true) ? 'error' : ($code === 'desk_waitlist' ? 'warning' : 'success'), esc_html($messages[$code]));
        }
    }

    private function weekdays(): array
    {
        global $wp_locale;
        $days = [];
        for ($i = 1; $i <= 7; $i++) {
            $days[$i] = $wp_locale->get_weekday($i % 7);
        }
        return $days;
    }
}
