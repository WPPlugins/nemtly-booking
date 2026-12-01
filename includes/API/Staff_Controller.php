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

		// Team panel managers: add someone to the team by name and email.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/invite',
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'invite_staff' ],
					'permission_callback' => [ $this, 'permission_check' ],
					'args'                => [
						'name'   => [
							'type'     => 'string',
							'required' => true,
						],
						'email'  => [
							'type'     => 'string',
							'format'   => 'email',
							'required' => true,
						],
						'events' => [
							'type'  => 'array',
							'items' => [ 'type' => 'integer' ],
						],
					],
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

		$assignments = $staff_service->get_event_assignments();

		$staff = [];
		foreach ( $users as $user ) {
			$staff[] = [
				'user_id'      => $user->ID,
				'name'         => $user->display_name,
				'email'        => $user->user_email,
				'avatar'       => get_avatar_url( $user->ID, [ 'size' => 96 ] ),
				'availability' => $staff_service->get_availability( $user->ID ),
				'events'       => $assignments[ $user->ID ] ?? [],
				'google'       => '' !== (string) get_user_meta( $user->ID, \NemtlyBooking\Integrations\Google\Google_OAuth_Provider::TOKEN_USER_META, true ),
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
		$user  = get_userdata( (int) $request->get_param( 'user_id' ) );
		$guard = $this->guard_target( $user );

		return $guard ? $guard : $this->staff_response( $user );
	}

	/**
	 * Refuse a target the current user may not see or change.
	 *
	 * Administrators: only other admins. Anyone else outside the team: hidden from
	 * managers (404), so a user ID can't be used to look up a customer's email.
	 *
	 * @param \WP_User|false $user Target user.
	 *
	 * @return WP_Error|null Null when allowed.
	 */
	private function guard_target( $user ): ?WP_Error {
		$not_found = new WP_Error( 'not_found', __( 'User not found.', 'nemtly-booking' ), [ 'status' => 404 ] );

		if ( ! $user ) {
			return $not_found;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return null;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You can\'t change an administrator.', 'nemtly-booking' ), [ 'status' => 403 ] );
		}

		$on_team = $this->container->get( 'staff_service' )->is_staff( $user->ID )
			|| array_intersect( [ Staff_Service::ROLE, Staff_Service::ROLE_MANAGER ], (array) $user->roles );

		return $on_team ? null : $not_found;
	}

	/**
	 * One staff member's settings as a REST response.
	 *
	 * @param \WP_User $user Staff user.
	 *
	 * @return \WP_REST_Response
	 */
	private function staff_response( \WP_User $user ) {
		$user_id       = $user->ID;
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
					'time_off'     => $staff_service->get_time_off( $user_id ),
					'events'       => $staff_service->get_event_assignments()[ $user_id ] ?? [],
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
		$guard   = $this->guard_target( $user );
		if ( $guard ) {
			return $guard;
		}

		$staff_service = $this->container->get( 'staff_service' );
		$can_manage = current_user_can( 'manage_options' ) || current_user_can( Staff_Service::CAP_MANAGE_STAFF );

		if ( $can_manage && null !== $request->get_param( 'enabled' ) ) {
			$enabled = (bool) $request->get_param( 'enabled' );
			$refusal = $enabled ? null : $staff_service->upcoming_bookings_error( $user_id );
			if ( $refusal ) {
				return $refusal;
			}
			$staff_service->set_staff_enabled( $user_id, $enabled );
		}

		$events = $request->get_param( 'events' );
		if ( $can_manage && is_array( $events ) ) {
			$staff_service->set_event_assignments( $user_id, array_map( 'intval', $events ) );
		}

		$availability = $request->get_param( 'availability' );
		if ( is_array( $availability ) ) {
			$staff_service->set_availability( $user_id, $availability );
		}

		$time_off = $request->get_param( 'time_off' );
		if ( is_array( $time_off ) ) {
			$staff_service->set_time_off( $user_id, $time_off );
		}

		return $this->staff_response( $user );
	}

	/**
	 * Who may use the staff routes.
	 *
	 * Admins and managers: everyone (managers never administrators, checked in the
	 * handlers). Staff: only their own record, to read and to change hours and time off.
	 * Managers who edit events also read the staff list.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request|null $request Request.
	 *
	 * @return bool
	 */
	public function permission_check( $request = null ) {
		if ( parent::permission_check() || current_user_can( Staff_Service::CAP_MANAGE_STAFF ) ) {
			return true;
		}
		if ( ! $request instanceof \WP_REST_Request ) {
			return false;
		}
		if ( current_user_can( Staff_Service::CAP_EDIT_EVENTS ) && 'GET' === $request->get_method() && '/' . $this->namespace . '/' . $this->rest_base === $request->get_route() ) {
			return true;
		}

		// Staff: their own record only, and never the bookable switch or their events.
		return current_user_can( Staff_Service::CAP_VIEW_OWN )
			&& (int) $request->get_param( 'user_id' ) === get_current_user_id()
			&& null === $request->get_param( 'enabled' )
			&& null === $request->get_param( 'events' );
	}

	/**
	 * Add someone to the team: a new user emailed a set-password link, or an existing non-admin user.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function invite_staff( $request ) {
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$name  = sanitize_text_field( (string) $request->get_param( 'name' ) );
		if ( ! is_email( $email ) || '' === $name ) {
			return new WP_Error( 'invalid_staff', __( 'Enter a name and a valid email address.', 'nemtly-booking' ), [ 'status' => 400 ] );
		}

		$user = get_user_by( 'email', $email );
		if ( $user && user_can( $user, 'manage_options' ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You can\'t change an administrator.', 'nemtly-booking' ), [ 'status' => 403 ] );
		}

		$invited = false;
		if ( ! $user ) {
			$user_id = wp_insert_user(
				[
					'user_login'   => $this->unique_login( $email ),
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 24 ),
					'display_name' => $name,
					'first_name'   => strtok( $name, ' ' ),
					'role'         => Staff_Service::ROLE,
				]
			);
			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}
			$user    = get_userdata( $user_id );
			$invited = true;
		}

		$staff_service = $this->container->get( 'staff_service' );
		$staff_service->set_staff_enabled( $user->ID, true );
		$events = $request->get_param( 'events' );
		if ( is_array( $events ) ) {
			$staff_service->set_event_assignments( $user->ID, array_map( 'intval', $events ) );
		}
		if ( $invited ) {
			// Core's new-user email, with the link to set a password.
			wp_new_user_notification( $user->ID, null, 'user' );
		}

		return $this->staff_response( $user );
	}

	/**
	 * A free user_login made from an email address.
	 *
	 * @param string $email Email.
	 *
	 * @return string
	 */
	private function unique_login( string $email ): string {
		$base  = sanitize_user( strtok( $email, '@' ), true );
		$base  = '' !== $base ? $base : 'staff';
		$login = $base;
		for ( $n = 2; username_exists( $login ); ++$n ) {
			$login = $base . $n;
		}

		return $login;
	}
}
