<?php
/**
 * Calendar REST API Controller
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\API;

use WP_REST_Request;
use WP_Error;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Core\Status;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Services\Calendar_Service;
use NemtlyBooking\Services\Staff_Service;

/**
 * Calendar Controller class
 *
 * Feeds the wp-admin calendar with the events and bookings inside a date window.
 *
 * @since PBOOKING_SINCE
 */
class Calendar_Controller extends Nemtly_API {

	/**
	 * Rest base for the current object
	 *
	 * @var string
	 */
	protected $rest_base = 'calendar';

	/**
	 * Dependency injection container
	 *
	 * @var Container
	 */
	private $container;

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Container $container Dependency injection container.
	 */
	public function __construct( Container $container ) {
		parent::__construct();
		$this->container = $container;
	}

	/**
	 * Register the routes for the controller.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public function register_routes() {
		$date_arg = [
			'type'              => 'string',
			'required'          => true,
			'validate_callback' => function ( $value ) {
				return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value );
			},
			'sanitize_callback' => 'sanitize_text_field',
		];

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => [ $this, 'permission_check' ],
					'args'                => [
						'start'      => array_merge( $date_arg, [ 'description' => __( 'First day of the window (Y-m-d).', 'nemtly-booking' ) ] ),
						'end'        => array_merge( $date_arg, [ 'description' => __( 'Last day of the window (Y-m-d).', 'nemtly-booking' ) ] ),
						'show'       => [
							'type'        => 'string',
							'default'     => 'bookings',
							'enum'        => [ 'bookings', 'events' ],
							'description' => __( 'Whether to return bookings or events.', 'nemtly-booking' ),
						],
						'event_type' => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'status'     => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'staff_id'   => [
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						],
					],
				],
			]
		);
	}

	/**
	 * Check permissions for the calendar.
	 *
	 * Extends the admin-only base check with read access for staff members,
	 * who are then limited to their own bookings.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return bool
	 */
	public function permission_check() {
		if ( parent::permission_check() ) {
			return true;
		}

		return is_user_logged_in() && current_user_can( Staff_Service::CAP_VIEW_OWN );
	}

	/**
	 * Get the bookings or events inside a date window.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$service = new Calendar_Service();
		$start   = (string) $request->get_param( 'start' );
		$end     = (string) $request->get_param( 'end' );

		if ( ! $service->is_valid_range( $start, $end ) ) {
			return new WP_Error(
				'nemtly_booking_invalid_date_range',
				sprintf(
					/* translators: %d: maximum number of days */
					__( 'The window must run from an earlier to a later date, and cover at most %d days.', 'nemtly-booking' ),
					Calendar_Service::MAX_RANGE_DAYS
				),
				[ 'status' => 400 ]
			);
		}

		$is_admin = current_user_can( 'manage_options' );
		$show     = (string) $request->get_param( 'show' );

		if ( 'events' === $show ) {
			// Events are not tied to a staff member, so staff never see them.
			if ( ! $is_admin ) {
				return rest_ensure_response(
                    [
						'success' => true,
						'result'  => [],
					]
                );
			}

			return rest_ensure_response(
				[
					'success' => true,
					'result'  => $this->get_event_items( $service, $start, $end, (string) $request->get_param( 'event_type' ) ),
				]
			);
		}

		// A staff member's own id always wins over whatever the request asked for.
		$staff_id = $is_admin ? (int) $request->get_param( 'staff_id' ) : get_current_user_id();

		return rest_ensure_response(
			[
				'success' => true,
				'result'  => $this->get_booking_items(
					$service,
					$start,
					$end,
					(string) $request->get_param( 'status' ),
					(string) $request->get_param( 'event_type' ),
					$staff_id
				),
			]
		);
	}

	/**
	 * Build the booking items for a window.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Calendar_Service $service    Calendar service.
	 * @param string           $start      First day (Y-m-d).
	 * @param string           $end        Last day (Y-m-d).
	 * @param string           $status     Booking status filter, empty for the default view.
	 * @param string           $event_type Event type filter, empty for all.
	 * @param int              $staff_id   Staff user to limit to, 0 for everyone.
	 *
	 * @return array
	 */
	private function get_booking_items( Calendar_Service $service, string $start, string $end, string $status, string $event_type, int $staff_id ): array {
		$bookings = ( new Booking_Repository() )->find_all(
			[
				// ponytail: hard cap, silently drops bookings past 1000 in one window; paginate if a site gets that busy.
				'per_page'  => 1000,
				'orderby'   => 'booking_date',
				'order'     => 'ASC',
				'status'    => $status,
				'staff_id'  => $staff_id,
				'date_from' => $start,
				'date_to'   => $end,
			]
		);

		$timezone = wp_timezone_string();
		$items    = [];
		$events   = [];

		foreach ( $bookings as $booking ) {
			if ( ! $service->status_visible( $booking->get_booking_status(), $status ) ) {
				continue;
			}

			$event_id = $booking->get_event_id();
			if ( ! isset( $events[ $event_id ] ) ) {
				$events[ $event_id ] = [
					'title' => get_the_title( $event_id ),
					'type'  => (string) get_post_meta( $event_id, 'nemtly_event_type', true ),
				];
			}

			if ( '' !== $event_type && $events[ $event_id ]['type'] !== $event_type ) {
				continue;
			}

			$items[] = $service->booking_to_item(
				$booking->to_array(),
				$events[ $event_id ]['title'],
				admin_url( 'admin.php?page=nemtly-booking-bookings#/bookings/' . $booking->get_id() ),
				$timezone
			);
		}

		return $items;
	}

	/**
	 * Build the event items for a window, reusing the public events calendar feed.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Calendar_Service $service    Calendar service.
	 * @param string           $start      First day (Y-m-d).
	 * @param string           $end        Last day (Y-m-d).
	 * @param string           $event_type Event type filter, empty for all.
	 *
	 * @return array
	 */
	private function get_event_items( Calendar_Service $service, string $start, string $end, string $event_type ): array {
		$feed = new WP_REST_Request( 'GET', '/' . $this->namespace . '/events/calendar' );
		$feed->set_param( 'date_from', $start );
		$feed->set_param( 'date_to', $end );
		if ( '' !== $event_type ) {
			$feed->set_param( 'event_type', $event_type );
		}

		$response = $this->container->get( 'events_controller' )->get_calendar_events( $feed );
		if ( is_wp_error( $response ) ) {
			return [];
		}

		$data  = $response->get_data();
		$items = [];
		foreach ( $data['data'] ?? [] as $event ) {
			$master_id = (int) ( $event['master_event_id'] ?? $event['id'] );
			$items[]   = $service->event_to_item( $event, admin_url( 'admin.php?page=nemtly-booking#/events/' . $master_id ) );
		}

		return $items;
	}
}
