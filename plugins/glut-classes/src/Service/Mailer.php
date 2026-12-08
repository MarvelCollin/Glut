<?php

namespace Glut\Classes\Service;

use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Sessions;

defined('ABSPATH') || exit;

final class Mailer
{
    public function __construct(private Bookings $bookings, private Sessions $sessions, private Presenter $presenter)
    {
    }

    public function bookingEvent(string $type, int $bookingId, array $context = []): bool
    {
        $booking = $this->bookings->find($bookingId);
        $session = $booking ? $this->sessions->find((int) $booking->session_id) : null;
        $user = $booking ? get_userdata((int) $booking->user_id) : null;
        if (!$booking || !$session || !$user) {
            return false;
        }
        $s = $this->presenter->session($session);
        $when = sprintf('%s, %s', $s['day_label'], $s['time']);
        $lines = [];
        $button = [__('Your bookings', 'glut-classes'), self::memberUrl()];
        switch ($type) {
            case 'booked':
                $subject = sprintf(__('Booked: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(__('Your place in %1$s on %2$s is confirmed.', 'glut-classes'), $s['class'], $when);
                $lines[] = (int) $booking->credits_used > 0
                    ? sprintf(_n('%d credit was used.', '%d credits were used.', (int) $booking->credits_used, 'glut-classes'), (int) $booking->credits_used)
                    : __('Included in your membership.', 'glut-classes');
                $lines[] = sprintf(__('Free cancellation until %s.', 'glut-classes'), $s['free_cancel_until']);
                $lines[] = self::bring();
                break;
            case 'waitlisted':
                $position = $this->bookings->waitlistPosition($booking);
                $subject = sprintf(__('Waitlist: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(__('%1$s on %2$s is full. You are number %3$d on the waitlist.', 'glut-classes'), $s['class'], $when, $position);
                $lines[] = __('No credit is taken now. If a place opens, we book you in, take the credit and email you straight away.', 'glut-classes');
                $lines[] = __('If you can no longer come, leave the waitlist in your member area so you are not charged.', 'glut-classes');
                break;
            case 'skipped':
                $subject = sprintf(__('A place opened, but you had no credits: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(_n('A place opened in %1$s on %2$s, but your account did not have the %3$d credit it costs, so it went to the next person.', 'A place opened in %1$s on %2$s, but your account did not have the %3$d credits it costs, so it went to the next person.', (int) ($context['cost'] ?? 1), 'glut-classes'), $s['class'], $when, (int) ($context['cost'] ?? 1));
                $lines[] = __('You are still on the waitlist. Top up now and you are in line for the next place that opens.', 'glut-classes');
                $button = [__('Top up credits', 'glut-classes'), home_url('/passes/')];
                break;
            case 'promoted':
                $subject = sprintf(__('A place opened: you are in %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(__('Someone cancelled, so you moved up from the waitlist. Your place in %1$s on %2$s is confirmed.', 'glut-classes'), $s['class'], $when);
                $lines[] = (int) $booking->credits_used > 0
                    ? sprintf(_n('%d credit was used.', '%d credits were used.', (int) $booking->credits_used, 'glut-classes'), (int) $booking->credits_used)
                    : __('Included in your membership.', 'glut-classes');
                $lines[] = __('Cannot make it any more? Cancel in your member area so the next person gets the place.', 'glut-classes');
                $lines[] = self::bring();
                break;
            case 'cancelled':
                $subject = sprintf(__('Cancelled: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                if (!empty($context['order'])) {
                    $lines[] = sprintf(__('Your order for %1$s on %2$s was refunded or cancelled, so the place is released for someone else.', 'glut-classes'), $s['class'], $when);
                    $lines[] = __('Want to come after all? Book again on the timetable.', 'glut-classes');
                    $button = [__('Open the timetable', 'glut-classes'), home_url('/timetable/')];
                } elseif (!empty($context['waitlist'])) {
                    $lines[] = sprintf(__('You left the waitlist for %1$s on %2$s.', 'glut-classes'), $s['class'], $when);
                } elseif (!empty($context['refunded'])) {
                    $lines[] = sprintf(_n('Your booking is cancelled and %d credit is back in your account.', 'Your booking is cancelled and %d credits are back in your account.', (int) $context['refunded'], 'glut-classes'), (int) $context['refunded']);
                } elseif (!empty($context['late'])) {
                    $lines[] = __('Your booking is cancelled. The free cancellation window had closed, so the credit is not returned.', 'glut-classes');
                } else {
                    $lines[] = __('Your booking is cancelled.', 'glut-classes');
                }
                break;
            case 'session_cancelled':
                $subject = sprintf(__('We had to cancel %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = __('We are sorry: this session will not run. Any credit you used is back in your account.', 'glut-classes');
                break;
            case 'reminder':
                $subject = sprintf(__('Coming up: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(__('A reminder of your place in %1$s on %2$s with %3$s in the %4$s.', 'glut-classes'), $s['class'], $when, $s['host'], $s['room']);
                $lines[] = self::bring();
                break;
            default:
                return false;
        }
        $details = array_filter([
            __('Session', 'glut-classes') => $s['class'],
            __('When', 'glut-classes') => sprintf('%s, %s to %s', $s['day_label'], $s['time'], $s['ends_time']),
            __('Room', 'glut-classes') => $s['room'],
            __('Host', 'glut-classes') => $s['host'],
            __('Where', 'glut-classes') => (string) get_option('glut_house_address', ''),
        ]);
        return $this->send($user->user_email, $user->display_name, $subject, $lines, $details, $button);
    }

    public function renewalNotice(int $userId, string $untilUtc, string $renewUrl): bool
    {
        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }
        $until = wp_date(get_option('date_format') ?: 'j F Y', strtotime($untilUtc . ' UTC'));
        return $this->send($user->user_email, $user->display_name, sprintf(__('Your membership ends on %s', 'glut-classes'), $until), [
            sprintf(__('Your membership runs until %s. Renew before then and the new month starts the day the current one ends.', 'glut-classes'), $until),
        ], [], [__('Renew in one step', 'glut-classes'), $renewUrl]);
    }

    public static function memberUrl(): string
    {
        $page = get_page_by_path('members');
        return $page ? get_permalink($page) : home_url('/');
    }

    private static function bring(): string
    {
        return __('Bring two towels, flip-flops and a water bottle. Arrive fifteen minutes early to shower and warm up.', 'glut-classes');
    }

    private function send(string $to, string $name, string $subject, array $lines, array $details = [], ?array $button = null): bool
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $paragraphs = '';
        foreach ($lines as $line) {
            $paragraphs .= '<p style="margin:0 0 14px;font-size:17px;line-height:1.5;">' . esc_html($line) . '</p>';
        }
        $rows = '';
        foreach ($details as $label => $value) {
            $rows .= sprintf(
                '<tr><td style="padding:6px 16px 6px 0;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#5a514a;vertical-align:top;white-space:nowrap;">%s</td><td style="padding:6px 0;font-size:16px;line-height:1.4;">%s</td></tr>',
                esc_html($label),
                esc_html($value)
            );
        }
        $table = $rows ? '<table role="presentation" style="border-collapse:collapse;margin:8px 0 24px;border-top:1px solid #d8cfc5;border-bottom:1px solid #d8cfc5;width:100%;">' . $rows . '</table>' : '';
        $cta = $button ? sprintf(
            '<p style="margin:8px 0 0;"><a href="%s" style="display:inline-block;background:#120f0d;color:#f3eee8;padding:14px 22px;text-decoration:none;font-family:Arial,sans-serif;font-size:15px;letter-spacing:.04em;">%s</a></p>',
            esc_url($button[1]),
            esc_html($button[0])
        ) : '';
        $body = sprintf(
            '<div style="background:#120f0d;padding:32px 16px;"><div style="max-width:560px;margin:0 auto;background:#f3eee8;color:#120f0d;padding:32px;font-family:Georgia,serif;"><p style="margin:0 0 24px;font-size:28px;letter-spacing:.02em;font-family:Impact,\'Arial Narrow\',sans-serif;">%s</p><p style="margin:0 0 14px;font-size:17px;">%s</p>%s%s%s<p style="margin:24px 0 0;font-size:14px;color:#5a514a;">%s</p></div></div>',
            esc_html(strtoupper($site)),
            esc_html(sprintf(__('Hello %s,', 'glut-classes'), $name)),
            $paragraphs,
            $table,
            $cta,
            esc_html((string) get_option('glut_house_address', $site))
        );
        return wp_mail($to, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
    }
}
