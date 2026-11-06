<?php
/**
 * Coupon REST API Controller
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\API;

use WP_REST_Server;
use WP_Error;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Exceptions\Validation_Exception;

/**
 * Coupon Controller class
 *
 * Coupon CRUD and code generation are admin only; validation is public so the
 * booking form can preview a discount.
 *
 * @since PBOOKING_SINCE
 */
class Coupon_Controller extends Nemtly_API {

	/**
	 * Unknown coupon codes one address may try per hour.
	 *
	 * @var int
	 */
	public const FAILED_ATTEMPT_LIMIT = 20;

	/**
	 * Rest base for the current object
	 *
	 * @var string
	 */
	protected $rest_base = 'coupons';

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
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_item' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/validate',
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'validate_coupon' ],
					'permission_callback' => [ $this, 'check_public_permissions' ],
					'args'                => [
						'code'     => [
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						],
						'event_id' => [
							'type'     => 'integer',
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/generate-code',
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'generate_code' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			[
				'args' => [
					'id' => [
						'description'       => __( 'Unique identifier for the coupon.', 'nemtly-booking' ),
						'type'              => 'integer',
						'validate_callback' => 'rest_validate_request_arg',
					],
				],
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_item' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_item' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_item' ],
					'permission_callback' => [ $this, 'permission_check' ],
				],
			]
		);
	}

	/**
	 * List coupons.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$coupons = $this->container->get( 'coupon_service' )->get_coupons();

		return rest_ensure_response(
			array_map(
				static function ( $coupon ) {
					return $coupon->to_array();
				},
				$coupons
			)
		);
	}

	/**
	 * Get one coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$coupon = $this->container->get( 'coupon_service' )->get_coupon( (int) $request['id'] );

		if ( ! $coupon ) {
			return $this->not_found();
		}

		return rest_ensure_response( $coupon->to_array() );
	}

	/**
	 * Create a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		try {
			$coupon = $this->container->get( 'coupon_service' )->create_coupon( $this->get_payload( $request ) );
		} catch ( Validation_Exception $e ) {
			return $this->exception_to_error( $e );
		}

		$response = rest_ensure_response( $coupon->to_array() );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * Update a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		try {
			$coupon = $this->container->get( 'coupon_service' )->update_coupon( (int) $request['id'], $this->get_payload( $request ) );
		} catch ( Validation_Exception $e ) {
			return $this->exception_to_error( $e );
		}

		return rest_ensure_response( $coupon->to_array() );
	}

	/**
	 * Delete a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$service = $this->container->get( 'coupon_service' );
		$id      = (int) $request['id'];

		if ( ! $service->get_coupon( $id ) ) {
			return $this->not_found();
		}

		$service->delete_coupon( $id );

		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * Return an unused random code.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response
	 */
	public function generate_code( $request ) {
		return rest_ensure_response( [ 'code' => $this->container->get( 'coupon_service' )->generate_code() ] );
	}

	/**
	 * Preview a coupon against an event. Read-only.
	 *
	 * The subtotal comes from the event's price, never from the client. It takes no
	 * email, so anonymous visitors can't test whether an address has used a coupon;
	 * the per-email limit applies when the use is recorded.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function validate_coupon( $request ) {
		$attempts_key = $this->failed_attempts_key();
		$attempts     = (int) get_transient( $attempts_key );

		/**
		 * Filters how many unknown coupon codes one address may try per hour.
		 *
		 * Raise it on sites behind a proxy that hides visitors' addresses.
		 *
		 * @since PBOOKING_SINCE
		 *
		 * @param int $limit Failed attempts allowed per hour.
		 */
		if ( $attempts >= (int) apply_filters( 'nemtly_booking_coupon_failed_attempt_limit', self::FAILED_ATTEMPT_LIMIT ) ) {
			return new WP_Error(
				'coupon_too_many_attempts',
				__( 'Too many incorrect coupon codes. Please try again later.', 'nemtly-booking' ),
				[ 'status' => 429 ]
			);
		}

		$event = $this->container->get( 'event_repository' )->find( (int) $request['event_id'] );
		if ( ! $event || 'publish' !== get_post_status( $event->get_id() ) ) {
			return new WP_Error( 'not_found', __( 'Event not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
		}

		$result = $this->container->get( 'coupon_service' )->validate(
			$request['code'],
			$event->get_id(),
			$event->get_price()
		);

		if ( is_wp_error( $result ) ) {
			if ( 'coupon_not_found' === $result->get_error_code() ) {
				set_transient( $attempts_key, $attempts + 1, HOUR_IN_SECONDS );
			}

			return rest_ensure_response(
				[
					'valid'   => false,
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				]
			);
		}

		return rest_ensure_response(
			[
				'valid'         => true,
				'code'          => $result['coupon']->get( 'code' ),
				'coupon_id'     => $result['coupon']->get( 'id' ),
				'discount_type' => $result['coupon']->get( 'discount_type' ),
				'subtotal'      => $result['subtotal'],
				'discount'      => $result['discount'],
				'total'         => $result['total'],
			]
		);
	}

	/**
	 * Transient key counting one address's unknown coupon codes.
	 *
	 * Uses the connection's address only. get_client_ip() also trusts headers a
	 * client can set, and a guesser could change those on every request.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return string
	 */
	private function failed_attempts_key(): string {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return 'nemtly_coupon_attempts_' . md5( $address );
	}

	/**
	 * Get the submitted fields, JSON or form-encoded.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array
	 */
	private function get_payload( $request ): array {
		$json = $request->get_json_params();

		return is_array( $json ) ? $json : (array) $request->get_body_params();
	}

	/**
	 * Build a 404 error.
	 *
	 * @return WP_Error
	 */
	private function not_found(): WP_Error {
		return new WP_Error( 'not_found', __( 'Coupon not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
	}

	/**
	 * Convert a validation exception to a REST error.
	 *
	 * @param Validation_Exception $e Exception.
	 *
	 * @return WP_Error
	 */
	private function exception_to_error( Validation_Exception $e ): WP_Error {
		$status = 'not_found' === $e->get_error_code() ? 404 : 400;

		return new WP_Error( $e->get_error_code(), $e->getMessage(), [ 'status' => $status ] );
	}
}
