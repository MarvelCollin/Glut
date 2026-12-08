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
        $note = '';
        $button = [__('Your bookings', 'glut-classes'), self::memberUrl()];
        $headlines = [
            'booked' => __('You are booked', 'glut-classes'),
            'waitlisted' => __('On the waitlist', 'glut-classes'),
            'skipped' => __('A place opened', 'glut-classes'),
            'promoted' => __('A place opened for you', 'glut-classes'),
            'cancelled' => __('Cancelled', 'glut-classes'),
            'session_cancelled' => __('Session cancelled', 'glut-classes'),
            'reminder' => __('See you soon', 'glut-classes'),
        ];
        switch ($type) {
            case 'booked':
                $subject = sprintf(__('Booked: %1$s, %2$s', 'glut-classes'), $s['class'], $when);
                $lines[] = sprintf(__('Your place in %1$s on %2$s is confirmed.', 'glut-classes'), $s['class'], $when);
                $lines[] = (int) $booking->credits_used > 0
                    ? sprintf(_n('%d credit was used.', '%d credits were used.', (int) $booking->credits_used, 'glut-classes'), (int) $booking->credits_used)
                    : __('Included in your membership.', 'glut-classes');
                $lines[] = sprintf(__('Free cancellation until %s.', 'glut-classes'), $s['free_cancel_until']);
                $note = self::bring();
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
                $note = self::bring();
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
                $note = self::bring();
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
        return $this->send($user->user_email, $user->display_name, $subject, $lines, $details, $button, $headlines[$type] ?? '', $note);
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
        ], [], [__('Renew in one step', 'glut-classes'), $renewUrl], __('Your month is ending', 'glut-classes'));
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

    private function send(string $to, string $name, string $subject, array $lines, array $details = [], ?array $button = null, string $headline = '', string $note = ''): bool
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $address = (string) get_option('glut_house_address', $site);
        $ink = '#13100e';
        $muted = '#5a514a';
        $paper = '#f3eee8';
        $serif = "Georgia,'Times New Roman',serif";
        $display = "Impact,'Arial Narrow Bold','Arial Narrow',sans-serif";
        $paragraphs = '';
        foreach ($lines as $line) {
            $paragraphs .= sprintf('<p style="margin:0 0 14px;font:17px/1.55 %s;color:%s;">%s</p>', $serif, $ink, esc_html($line));
        }
        $rows = '';
        foreach ($details as $label => $value) {
            $rows .= sprintf(
                '<tr><td style="padding:9px 16px 9px 0;font:12px/1.4 Arial,sans-serif;letter-spacing:.1em;text-transform:uppercase;color:%1$s;vertical-align:top;white-space:nowrap;border-top:1px solid #ddd3c8;">%2$s</td><td style="padding:9px 0;font:16px/1.45 %3$s;color:%4$s;border-top:1px solid #ddd3c8;">%5$s</td></tr>',
                $muted,
                esc_html($label),
                $serif,
                $ink,
                esc_html($value)
            );
        }
        $table = $rows ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:10px 0 24px;border-bottom:1px solid #ddd3c8;">' . $rows . '</table>' : '';
        $callout = $note ? sprintf(
            '<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;"><tr><td style="background:#d6e2e4;padding:16px 18px;"><p style="margin:0 0 4px;font:12px/1.4 Arial,sans-serif;letter-spacing:.1em;text-transform:uppercase;color:#0d2730;">%s</p><p style="margin:0;font:16px/1.5 %s;color:#0d2730;">%s</p></td></tr></table>',
            esc_html__('Before you come', 'glut-classes'),
            $serif,
            esc_html($note)
        ) : '';
        $cta = $button ? sprintf(
            '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 8px;"><tr><td style="background:%1$s;"><a href="%2$s" style="display:inline-block;padding:15px 24px;font:600 15px/1 Arial,sans-serif;letter-spacing:.04em;color:%3$s;text-decoration:none;">%4$s &rarr;</a></td></tr></table>',
            $ink,
            esc_url($button[1]),
            $paper,
            esc_html($button[0])
        ) : '';
        $title = $headline ? sprintf('<h1 style="margin:0 0 20px;font:400 40px/1 %s;letter-spacing:.01em;text-transform:uppercase;color:%s;">%s</h1>', $display, $ink, esc_html($headline)) : '';
        $preheader = sprintf('<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">%s</div>', esc_html($lines[0] ?? $subject));
        $body = sprintf(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>%1$s</title></head><body style="margin:0;padding:0;background:%2$s;">%3$s'
            . '<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="background:%2$s;"><tr><td align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="max-width:560px;background:%4$s;">'
            . '<tr><td style="height:6px;line-height:6px;font-size:0;background:#ff5b24;">&nbsp;</td></tr>'
            . '<tr><td style="padding:28px 28px 8px;"><p style="margin:0 0 28px;font:400 22px/1 %5$s;letter-spacing:.06em;color:%2$s;">GLUT</p>%6$s'
            . '<p style="margin:0 0 14px;font:17px/1.55 %7$s;color:%2$s;">%8$s</p>%9$s%10$s%11$s%12$s</td></tr>'
            . '<tr><td style="padding:18px 28px 26px;border-top:1px solid #ddd3c8;"><p style="margin:0 0 6px;font:13px/1.5 Arial,sans-serif;color:%13$s;">%14$s</p><p style="margin:0;font:13px/1.5 Arial,sans-serif;color:%13$s;">%15$s <a href="%16$s" style="color:%2$s;">%17$s</a></p></td></tr>'
            . '</table></td></tr></table></body></html>',
            esc_html($subject),
            $ink,
            $preheader,
            $paper,
            $display,
            $title,
            $serif,
            esc_html(sprintf(__('Hello %s,', 'glut-classes'), $name)),
            $paragraphs,
            $table,
            $callout,
            $cta,
            $muted,
            esc_html($address),
            esc_html__('You get this email because you have an account at Glut.', 'glut-classes'),
            esc_url(self::memberUrl()),
            esc_html__('Your bookings', 'glut-classes')
        );
        return wp_mail($to, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
    }
}
