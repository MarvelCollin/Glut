<?php

use Glut\Classes\Domain\Policy;
use Glut\Classes\Plugin;
use PHPUnit\Framework\TestCase;

final class RestApiTest extends TestCase
{
    use GlutFixtures;

    private function call(string $method, string $route, array $query = []): WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/glut/v1' . $route);
        $request->set_query_params($query);
        return rest_ensure_response(rest_do_request($request));
    }

    public function test_a_guest_gets_401_on_book_cancel_and_me_and_nothing_changes(): void
    {
        $owner = $this->member(1);
        $session = $this->session(4);
        $booking = Plugin::instance()->booking()->book($owner, $session);
        wp_set_current_user(0);
        foreach (["/sessions/$session/book", "/bookings/{$booking->id}/cancel"] as $route) {
            $response = $this->call('POST', $route);
            $this->assertSame(401, $response->get_status(), $route);
            $this->assertSame('glut_login', $response->get_data()['code']);
        }
        $this->assertSame(401, $this->call('GET', '/me')->get_status());
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $booking->id)->status);
        $this->assertSame(1, Plugin::instance()->sessions()->taken($session));
    }

    public function test_cancelling_someone_elses_booking_answers_exactly_like_a_missing_id(): void
    {
        global $wpdb;
        $owner = $this->member(1);
        $booking = Plugin::instance()->booking()->book($owner, $this->session(4));
        $missingId = 1000 + (int) $wpdb->get_var('SELECT MAX(id) FROM ' . \Glut\Classes\Install\Schema::tables()['bookings']);
        wp_set_current_user($this->member(1));
        $foreign = $this->call('POST', "/bookings/{$booking->id}/cancel");
        $missing = $this->call('POST', "/bookings/$missingId/cancel");
        $this->assertSame(404, $foreign->get_status());
        $this->assertSame($missing->get_status(), $foreign->get_status());
        $this->assertSame($missing->get_data(), $foreign->get_data());
        $this->assertSame(Policy::BOOKED, Plugin::instance()->bookings()->find((int) $booking->id)->status);
    }

    public function test_the_public_timetable_is_cached_briefly_for_guests_and_never_for_members(): void
    {
        $guest = $this->call('GET', '/sessions');
        $this->assertSame(200, $guest->get_status());
        $this->assertSame('public, max-age=30', $guest->get_headers()['Cache-Control']);
        $this->assertSame('Cookie', $guest->get_headers()['Vary']);
        wp_set_current_user($this->member());
        $member = $this->call('GET', '/sessions');
        $this->assertSame('no-store', $member->get_headers()['Cache-Control']);
        $this->assertSame('Cookie', $member->get_headers()['Vary']);
    }

    public function test_impossible_calendar_dates_are_rejected_with_400(): void
    {
        foreach (['2026-13-45', '2026-02-30', '2026-1-5', 'today', "2026-12-08'"] as $from) {
            $this->assertSame(400, $this->call('GET', '/sessions', ['from' => $from])->get_status(), $from);
        }
        $ok = $this->call('GET', '/sessions', ['from' => '2028-02-29', 'days' => 1]);
        $this->assertSame(200, $ok->get_status());
        $this->assertSame('2028-02-29', $ok->get_data()['days'][0]['date']);
    }

    public function test_days_and_class_outside_their_range_are_rejected(): void
    {
        foreach ([['days' => 0], ['days' => 15], ['days' => -3], ['days' => 'seven'], ['class' => -1]] as $query) {
            $this->assertSame(400, $this->call('GET', '/sessions', $query)->get_status(), wp_json_encode($query));
        }
        $this->assertCount(14, $this->call('GET', '/sessions', ['days' => 14])->get_data()['days']);
    }

    public function test_a_huge_or_zero_session_id_is_refused_without_booking_anything(): void
    {
        $member = $this->member(2);
        wp_set_current_user($member);
        $huge = $this->call('POST', '/sessions/99999999999999999999/book');
        $this->assertSame(404, $huge->get_status());
        $this->assertSame('glut_not_found', $huge->get_data()['code']);
        $this->assertSame(400, $this->call('POST', '/sessions/0/book')->get_status());
        $this->assertSame(2, $this->balance($member));
    }

    public function test_a_member_books_and_cancels_through_the_api_with_no_store_responses(): void
    {
        $member = $this->member(2);
        $session = $this->session(4);
        wp_set_current_user($member);
        $booked = $this->call('POST', "/sessions/$session/book");
        $this->assertSame(200, $booked->get_status());
        $this->assertSame(Policy::BOOKED, $booked->get_data()['status']);
        $this->assertSame(1, $booked->get_data()['credits']);
        $this->assertSame('no-store', $booked->get_headers()['Cache-Control']);
        $cancelled = $this->call('POST', '/bookings/' . $booked->get_data()['booking_id'] . '/cancel');
        $this->assertSame(1, $cancelled->get_data()['refunded']);
        $this->assertSame(2, $cancelled->get_data()['credits']);
    }

    public function test_me_shows_only_the_callers_own_bookings(): void
    {
        $session = $this->session(4);
        Plugin::instance()->booking()->book($this->member(1), $session);
        $member = $this->member(3);
        wp_set_current_user($member);
        $me = $this->call('GET', '/me');
        $this->assertSame(200, $me->get_status());
        $this->assertSame('no-store', $me->get_headers()['Cache-Control']);
        $this->assertSame(3, $me->get_data()['credits']);
        $this->assertSame([], array_filter($me->get_data()['upcoming'], fn($s) => $s['id'] === $session));
    }
}
