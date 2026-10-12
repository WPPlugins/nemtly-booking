<?php
/**
 * Staff REST API Controller
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\API;

use WP_REST_Server;
use WP_Error;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Services\Staff_Service;

/**
 * Staff Controller class
 *
 * Exposes the staff bookable for an event (public, for the booking form) and
 * staff schedule management (admin only).
 *
 * @since PBOOKING_SINCE
 */
class Staff_Controller extends Nemtly_API {

	/**
	 * Rest base for the current object
	 *
	 * @var string
	 */
	protected $rest_base = 'staff';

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
		// Staff bookable for an event — read by the booking form, so public.
		register_rest_route(
			$this->namespace,
			'/events/(?P<id>[\d]+)/staff',
			[
				'args' => [
					'id' => [
						'description'       => __( 'Unique identifier for the event.', 'nemtly-booking' ),
						'type'              => 'integer',
						'validate_callback' => 'rest_validate_request_arg',
					],
				],
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_event_staff' ],
					'permission_callback' => '__return_true',
				],
			]
		);

		// Every bookable staff member, for the event editor.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_staff' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
			]
		);

		// A single staff member's working hours.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<user_id>[\d]+)',
			[
				'args' => [
					'user_id' => [
						'description'       => __( 'WordPress user ID.', 'nemtly-booking' ),
						'type'              => 'integer',
						'validate_callback' => 'rest_validate_request_arg',
					],
				],
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_staff_member' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_staff_member' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
			]
		);
	}

	/**
	 * Get the staff bookable for an event.
	 *
	 * Deliberately omits email addresses: this endpoint is public so the
	 * booking form can render the picker.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_event_staff( $request ) {
		$event_id = (int) $request->get_param( 'id' );

		$event = $this->container->get( 'event_repository' )->find( $event_id );
		if ( ! $event ) {
			return new WP_Error( 'not_found', __( 'Event not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
		}

		$staff_service = $this->container->get( 'staff_service' );

		$staff = [];
		foreach ( $staff_service->get_event_staff( $event ) as $row ) {
			$staff[] = [
				'user_id'  => $row['user_id'],
				'name'     => $row['name'],
				'avatar'   => get_avatar_url( $row['user_id'], [ 'size' => 96 ] ),
				'price'    => $staff_service->resolve_price( $event, $row ),
				'duration' => $staff_service->resolve_duration( $event, $row ),
			];
		}

		return rest_ensure_response(
			[
				'success' => true,
				'result'  => [
					'event_id' => $event_id,
					'staff'    => $staff,
				],
			]
		);
	}

	/**
	 * Get every bookable staff member.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return \WP_REST_Response
	 */
	public function get_staff() {
		$staff_service = $this->container->get( 'staff_service' );

		$users = get_users(
			[
				'meta_key'   => Staff_Service::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Staff lists are small and admin-only.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Staff lists are small and admin-only.
				'orderby'    => 'display_name',
				'order'      => 'ASC',
			]
		);

		$staff = [];
		foreach ( $users as $user ) {
			$staff[] = [
				'user_id'      => $user->ID,
				'name'         => $user->display_name,
				'email'        => $user->user_email,
				'avatar'       => get_avatar_url( $user->ID, [ 'size' => 96 ] ),
				'availability' => $staff_service->get_availability( $user->ID ),
			];
		}

		return rest_ensure_response(
			[
				'success' => true,
				'result'  => $staff,
			]
		);
	}

	/**
	 * Get one staff member's settings.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_staff_member( $request ) {
		$user_id = (int) $request->get_param( 'user_id' );
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'not_found', __( 'User not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
		}

		$staff_service = $this->container->get( 'staff_service' );

		return rest_ensure_response(
			[
				'success' => true,
				'result'  => [
					'user_id'      => $user_id,
					'name'         => $user->display_name,
					'email'        => $user->user_email,
					'enabled'      => $staff_service->is_staff( $user_id ),
					'availability' => $staff_service->get_availability( $user_id ),
				],
			]
		);
	}

	/**
	 * Update one staff member's settings.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_staff_member( $request ) {
		$user_id = (int) $request->get_param( 'user_id' );
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'not_found', __( 'User not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
		}

		$staff_service = $this->container->get( 'staff_service' );

		if ( null !== $request->get_param( 'enabled' ) ) {
			$staff_service->set_staff_enabled( $user_id, (bool) $request->get_param( 'enabled' ) );
		}

		$availability = $request->get_param( 'availability' );
		if ( is_array( $availability ) ) {
			$staff_service->set_availability( $user_id, $availability );
		}

		return $this->get_staff_member( $request );
	}
}
