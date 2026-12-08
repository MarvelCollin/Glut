<?php

namespace Glut\Classes\Rest;

use Glut\Classes\Domain\BookingError;
use Glut\Classes\Service\BookingService;
use Glut\Classes\Service\Timetable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

final class Controller
{
    public const NS = 'glut/v1';

    public function __construct(private BookingService $service, private Timetable $timetable)
    {
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'routes']);
    }

    public function routes(): void
    {
        register_rest_route(self::NS, '/sessions', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'sessions'],
            'permission_callback' => '__return_true',
            'args' => [
                'from' => [
                    'type' => 'string',
                    'default' => wp_date('Y-m-d'),
                    'validate_callback' => [$this, 'validDate'],
                ],
                'class' => [
                    'type' => 'integer',
                    'default' => 0,
                    'minimum' => 0,
                ],
                'days' => [
                    'type' => 'integer',
                    'default' => 7,
                    'minimum' => 1,
                    'maximum' => 14,
                ],
            ],
        ]);
        register_rest_route(self::NS, '/sessions/(?P<id>\d+)/book', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'book'],
            'permission_callback' => [$this, 'loggedIn'],
            'args' => ['id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]],
        ]);
        register_rest_route(self::NS, '/bookings/(?P<id>\d+)/cancel', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'cancel'],
            'permission_callback' => [$this, 'loggedIn'],
            'args' => ['id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]],
        ]);
        register_rest_route(self::NS, '/me', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'me'],
            'permission_callback' => [$this, 'loggedIn'],
        ]);
    }

    public function validDate($value): bool|WP_Error
    {
        if (is_string($value) && Timetable::isDate($value)) {
            return true;
        }
        return new WP_Error('rest_invalid_param', __('Use a real calendar date as YYYY-MM-DD.', 'glut-classes'), ['status' => 400]);
    }

    public function loggedIn(): bool|WP_Error
    {
        if (is_user_logged_in()) {
            return true;
        }
        return new WP_Error('glut_login', __('Log in to book a session.', 'glut-classes'), ['status' => 401]);
    }

    public function sessions(WP_REST_Request $request): WP_REST_Response
    {
        $response = new WP_REST_Response([
            'days' => $this->timetable->days((string) $request['from'], (int) $request['days'], get_current_user_id(), (int) $request['class']),
        ]);
        $response->header('Cache-Control', is_user_logged_in() ? 'no-store' : 'public, max-age=30');
        $response->header('Vary', 'Cookie');
        return $response;
    }

    public function book(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $booking = $this->service->book(get_current_user_id(), (int) $request['id']);
        } catch (BookingError $error) {
            return new WP_Error('glut_' . $error->reason, $error->getMessage(), ['status' => $error->status]);
        }
        return $this->withAccount([
            'status' => $booking->status,
            'booking_id' => (int) $booking->id,
            'message' => $booking->status === 'waitlist'
                ? __('This session is full, so you are on the waitlist. If a place opens we book you in, take the credits and email you.', 'glut-classes')
                : __('Booked. A confirmation is on its way to your inbox.', 'glut-classes'),
        ]);
    }

    public function cancel(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $result = $this->service->cancel((int) $request['id'], get_current_user_id());
        } catch (BookingError $error) {
            return new WP_Error('glut_' . $error->reason, $error->getMessage(), ['status' => $error->status]);
        }
        $message = $result->refunded > 0
            ? sprintf(_n('Cancelled. %d credit is back in your account.', 'Cancelled. %d credits are back in your account.', $result->refunded, 'glut-classes'), $result->refunded)
            : __('Cancelled.', 'glut-classes');
        return $this->withAccount([
            'status' => $result->booking->status,
            'refunded' => $result->refunded,
            'message' => $message,
        ]);
    }

    public function me(): WP_REST_Response
    {
        $response = new WP_REST_Response($this->timetable->account(get_current_user_id()));
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    private function withAccount(array $data): WP_REST_Response
    {
        $account = $this->timetable->account(get_current_user_id());
        $data['credits'] = $account['credits'];
        $data['member'] = $account['member'];
        $data['member_until'] = $account['member_until'];
        $response = new WP_REST_Response($data);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }
}
