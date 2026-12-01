<?php
/**
 * DESCRIPTION: Coupon service — code rules, validation against a booking,
 * discount maths, and atomic usage recording.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Exceptions\Validation_Exception;
use NemtlyBooking\Models\Coupon;
use NemtlyBooking\Repositories\Coupon_Repository;
use WP_Error;

/**
 * Coupon Service class
 *
 * @since PBOOKING_SINCE
 */
class Coupon_Service {

	/**
	 * Length of generated codes.
	 *
	 * @var int
	 */
	public const GENERATED_CODE_LENGTH = 8;

	/**
	 * Unknown coupon codes one address may try per hour.
	 *
	 * @var int
	 */
	public const FAILED_ATTEMPT_LIMIT = 20;

	/**
	 * Coupon repository.
	 *
	 * @var Coupon_Repository
	 */
	protected $repository;

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Coupon_Repository $repository Coupon repository.
	 */
	public function __construct( Coupon_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Normalise a code: trimmed and uppercased.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $code Raw code.
	 *
	 * @return string
	 */
	public function normalize_code( $code ): string {
		return strtoupper( trim( (string) $code ) );
	}

	/**
	 * Get a coupon by ID.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $id Coupon ID.
	 *
	 * @return Coupon|null
	 */
	public function get_coupon( int $id ): ?Coupon {
		return $this->repository->find( $id );
	}

	/**
	 * Get every coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return Coupon[]
	 */
	public function get_coupons(): array {
		return $this->repository->find_all();
	}

	/**
	 * Create a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $data Coupon fields.
	 *
	 * @throws Validation_Exception When the data is invalid or the code is taken.
	 *
	 * @return Coupon
	 */
	public function create_coupon( array $data ): Coupon {
		$coupon = new Coupon( $this->sanitize_fields( $data ) );
		$this->assert_valid( $coupon, 0 );

		$created = $this->repository->create( $coupon );
		if ( ! $created ) {
			$this->fail( __( 'The coupon could not be saved.', 'nemtly-booking' ) );
		}

		return $created;
	}

	/**
	 * Update a coupon; omitted fields keep their values.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int   $id   Coupon ID.
	 * @param array $data Coupon fields.
	 *
	 * @throws Validation_Exception When the coupon is missing or the data is invalid.
	 *
	 * @return Coupon
	 */
	public function update_coupon( int $id, array $data ): Coupon {
		$existing = $this->repository->find( $id );
		if ( ! $existing ) {
			$this->fail( __( 'Coupon not found.', 'nemtly-booking' ), [], 'not_found' );
		}

		$merged = new Coupon( array_merge( $existing->to_array(), $this->sanitize_fields( $data ) ) );
		$this->assert_valid( $merged, $id );

		$updated = $this->repository->update( $id, $merged->to_array() );
		if ( ! $updated ) {
			$this->fail( __( 'The coupon could not be saved.', 'nemtly-booking' ) );
		}

		return $updated;
	}

	/**
	 * Delete a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $id Coupon ID.
	 *
	 * @return bool
	 */
	public function delete_coupon( int $id ): bool {
		return $this->repository->delete( $id );
	}

	/**
	 * Generate an unused 8-character alphanumeric code.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return string
	 */
	public function generate_code(): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$max      = strlen( $alphabet ) - 1;

		do {
			$code = '';
			for ( $i = 0; $i < self::GENERATED_CODE_LENGTH; $i++ ) {
				$code .= $alphabet[ wp_rand( 0, $max ) ];
			}
		} while ( $this->repository->find_by_code( $code ) );

		return $code;
	}

	/**
	 * Check a code against a prospective booking. Read-only: records nothing.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $code     Coupon code as typed.
	 * @param int    $event_id Event being booked.
	 * @param float  $amount   Event price before discount.
	 * @param string $email    Attendee email ('' when not yet known).
	 *
	 * @return array|WP_Error {coupon, subtotal, discount, total} or an error whose message is attendee-facing.
	 */
	public function validate( $code, int $event_id, float $amount, string $email = '' ) {
		// Every route that takes a code (validate, quote, booking) comes through here, so one lockout covers them all.
		$attempts_key = self::failed_attempts_key();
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

		$coupon = $this->repository->find_by_code( $this->normalize_code( $code ) );

		if ( ! $coupon ) {
			set_transient( $attempts_key, $attempts + 1, HOUR_IN_SECONDS );

			return $this->error( 'coupon_not_found', __( 'Invalid coupon code. Please check and try again.', 'nemtly-booking' ) );
		}

		if ( ! $coupon->is_active() ) {
			return $this->error( 'coupon_inactive', __( 'This coupon is no longer valid.', 'nemtly-booking' ) );
		}

		$today = current_time( 'Y-m-d' );
		$today = is_string( $today ) ? $today : gmdate( 'Y-m-d' );

		if ( $coupon->get( 'start_date' ) && $today < $coupon->get( 'start_date' ) ) {
			return $this->error( 'coupon_not_started', __( 'This coupon is not yet active.', 'nemtly-booking' ) );
		}

		if ( $coupon->get( 'expiry_date' ) && $today > $coupon->get( 'expiry_date' ) ) {
			return $this->error( 'coupon_expired', __( 'This coupon has expired.', 'nemtly-booking' ) );
		}

		$limit = $coupon->get( 'usage_limit' );
		if ( null !== $limit && $coupon->get( 'usage_count' ) >= $limit ) {
			return $this->error( 'coupon_limit_reached', __( 'This coupon has reached its usage limit.', 'nemtly-booking' ) );
		}

		$per_email = $coupon->get( 'usage_limit_per_email' );
		if ( null !== $per_email && '' !== $email && $this->repository->count_usage_by_email( $coupon->get( 'id' ), $email ) >= $per_email ) {
			return $this->error( 'coupon_email_limit_reached', __( 'You have already used this coupon.', 'nemtly-booking' ) );
		}

		if ( $amount <= 0 ) {
			return $this->error( 'coupon_free_event', __( 'Coupons cannot be applied to free events.', 'nemtly-booking' ) );
		}

		$minimum = $coupon->get( 'minimum_amount' );
		if ( null !== $minimum && $amount < $minimum ) {
			return $this->error(
				'coupon_minimum_amount',
				sprintf(
					/* translators: %s: minimum booking amount with currency symbol, e.g. $10.00 */
					__( 'This coupon requires a minimum booking amount of %s.', 'nemtly-booking' ),
					get_option( 'nemtly_currency_symbol', '$' ) . number_format( $minimum, 2, '.', '' )
				)
			);
		}

		$events = $coupon->get( 'applicable_events' );
		if ( $events && ! in_array( $event_id, $events, true ) ) {
			return $this->error( 'coupon_wrong_event', __( 'This coupon is not valid for this event.', 'nemtly-booking' ) );
		}

		$categories = $coupon->get( 'applicable_categories' );
		if ( $categories && ! array_intersect( $categories, $this->get_event_category_ids( $event_id ) ) ) {
			return $this->error( 'coupon_wrong_category', __( 'This coupon is not valid for events in this category.', 'nemtly-booking' ) );
		}

		$discount = $this->calculate_discount( $coupon, $amount );

		return [
			'coupon'   => $coupon,
			'subtotal' => round( $amount, 2 ),
			'discount' => $discount,
			'total'    => round( $amount - $discount, 2 ),
		];
	}

	/**
	 * Work out the discount for an amount.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Coupon $coupon Coupon.
	 * @param float  $amount Amount before discount.
	 *
	 * @return float Discount, never more than the amount and never negative.
	 */
	public function calculate_discount( Coupon $coupon, float $amount ): float {
		if ( $amount <= 0 ) {
			return 0.0;
		}

		$value = $coupon->get( 'discount_value' );

		if ( Coupon::TYPE_PERCENTAGE === $coupon->get( 'discount_type' ) ) {
			$discount = $amount * $value / 100;
			$cap      = $coupon->get( 'maximum_discount' );
			if ( null !== $cap ) {
				$discount = min( $discount, $cap );
			}
		} else {
			$discount = $value;
		}

		return round( max( 0.0, min( $discount, $amount ) ), 2 );
	}

	/**
	 * Record a coupon use for a booking.
	 *
	 * Claims a use with one conditional UPDATE so the total limit holds under
	 * concurrent requests, then inserts the usage row. A unique key on coupon and
	 * booking stops one booking being counted twice.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $coupon_id  Coupon ID.
	 * @param int    $booking_id Booking ID.
	 * @param string $email      Attendee email.
	 * @param float  $discount   Discount applied.
	 *
	 * @return bool False when a limit was reached or the row could not be written.
	 */
	public function record_usage( int $coupon_id, int $booking_id, string $email, float $discount ): bool {
		return $this->reserve_use( $coupon_id, $email ) && $this->attach_use( $coupon_id, $booking_id, $email, $discount );
	}

	/**
	 * Claim one use of a coupon before the booking exists.
	 *
	 * Booking creation sends emails, so the use is claimed first and the booking
	 * only saved once it is held. Follow with attach_use() once the booking is
	 * saved, or cancel_reservation() if it isn't.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $coupon_id Coupon ID.
	 * @param string $email     Attendee email.
	 *
	 * @return bool False when the coupon is gone or a limit was reached.
	 */
	public function reserve_use( int $coupon_id, string $email ): bool {
		$coupon = $this->repository->find( $coupon_id );
		if ( ! $coupon ) {
			return false;
		}

		// ponytail: count then insert, so two simultaneous bookings from one email can both pass; take a lock here if that happens in practice.
		$per_email = $coupon->get( 'usage_limit_per_email' );
		if ( null !== $per_email && $this->repository->count_usage_by_email( $coupon_id, $email ) >= $per_email ) {
			return false;
		}

		return $this->repository->claim_use( $coupon_id );
	}

	/**
	 * Tie a reserved use to its booking. Gives the use back if the row can't be written.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $coupon_id  Coupon ID.
	 * @param int    $booking_id Booking ID.
	 * @param string $email      Attendee email.
	 * @param float  $discount   Discount applied.
	 *
	 * @return bool
	 */
	public function attach_use( int $coupon_id, int $booking_id, string $email, float $discount ): bool {
		if ( ! $this->repository->insert_usage( $coupon_id, $booking_id, $email, $discount ) ) {
			$this->repository->release_claim( $coupon_id );
			return false;
		}

		return true;
	}

	/**
	 * Give back a use reserved for a booking that was never saved.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $coupon_id Coupon ID.
	 *
	 * @return void
	 */
	public function cancel_reservation( int $coupon_id ): void {
		$this->repository->release_claim( $coupon_id );
	}

	/**
	 * Release a booking's coupon use (e.g. on cancellation).
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $coupon_id  Coupon ID.
	 * @param int $booking_id Booking ID.
	 *
	 * @return bool True when a use was released.
	 */
	public function release_usage( int $coupon_id, int $booking_id ): bool {
		if ( ! $this->repository->delete_usage( $coupon_id, $booking_id ) ) {
			return false;
		}

		$this->repository->release_claim( $coupon_id );

		return true;
	}

	/**
	 * Category term IDs of an event.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $event_id Event ID.
	 *
	 * @return int[]
	 */
	protected function get_event_category_ids( int $event_id ): array {
		$ids = wp_get_object_terms( $event_id, 'nemtly_event_category', [ 'fields' => 'ids' ] );

		return is_wp_error( $ids ) ? [] : array_map( 'intval', $ids );
	}

	/**
	 * Throw a validation exception.
	 *
	 * @param string $message Message shown to the admin.
	 * @param array  $fields  Offending fields.
	 * @param string $code    Error code.
	 *
	 * @throws Validation_Exception Always.
	 *
	 * @return void
	 */
	private function fail( string $message, array $fields = [], string $code = 'validation_failed' ): void {
		throw new Validation_Exception( $message, $fields, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Transient key counting one address's unknown coupon codes.
	 *
	 * @return string
	 */
	private static function failed_attempts_key(): string {
		// Connection address only: forwarded headers are client-set and could change on every guess.
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return 'nemtly_coupon_attempts_' . md5( $address );
	}

	/**
	 * Build a validation error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Attendee-facing message.
	 *
	 * @return WP_Error
	 */
	private function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => 400 ] );
	}

	/**
	 * Sanitize the fields present in a request payload.
	 *
	 * @param array $data Raw fields.
	 *
	 * @return array
	 */
	private function sanitize_fields( array $data ): array {
		$out = [];

		foreach ( [ 'code', 'description', 'discount_type', 'start_date', 'expiry_date', 'status' ] as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$out[ $key ] = sanitize_text_field( (string) $data[ $key ] );
			}
		}

		if ( isset( $out['code'] ) ) {
			$out['code'] = $this->normalize_code( $out['code'] );
		}

		foreach ( [ 'discount_value', 'minimum_amount', 'maximum_discount', 'usage_limit', 'usage_limit_per_email', 'applicable_events', 'applicable_categories' ] as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$out[ $key ] = $data[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Throw when a coupon breaks the field rules or its code is taken.
	 *
	 * @param Coupon $coupon     Coupon to check.
	 * @param int    $exclude_id ID allowed to already own the code (0 for new).
	 *
	 * @throws Validation_Exception On the first broken rule.
	 *
	 * @return void
	 */
	private function assert_valid( Coupon $coupon, int $exclude_id ): void {
		$code = $coupon->get( 'code' );

		if ( '' === $code || strlen( $code ) > 50 || ! preg_match( '/^[A-Z0-9-]+$/', $code ) ) {
			$this->fail( __( 'Coupon codes may only contain letters, numbers and hyphens (up to 50 characters).', 'nemtly-booking' ), [ 'code' ] );
		}

		$taken = $this->repository->find_by_code( $code );
		if ( $taken && $taken->get( 'id' ) !== $exclude_id ) {
			$this->fail( __( 'A coupon with this code already exists.', 'nemtly-booking' ), [ 'code' ], 'coupon_duplicate_code' );
		}

		$type  = $coupon->get( 'discount_type' );
		$value = $coupon->get( 'discount_value' );

		if ( ! in_array( $type, [ Coupon::TYPE_PERCENTAGE, Coupon::TYPE_FIXED_AMOUNT ], true ) ) {
			$this->fail( __( 'Discount type must be percentage or fixed amount.', 'nemtly-booking' ), [ 'discount_type' ] );
		}

		if ( $value <= 0 || ( Coupon::TYPE_PERCENTAGE === $type && $value > 100 ) ) {
			$this->fail( __( 'Discount value must be greater than 0, and at most 100 for percentages.', 'nemtly-booking' ), [ 'discount_value' ] );
		}

		foreach ( [ 'start_date', 'expiry_date' ] as $field ) {
			$date = $coupon->get( $field );
			// checkdate() matters: WordPress runs MySQL non-strict, so an impossible date saves as
			// 0000-00-00, which Coupon reads as no date, and the coupon would never expire.
			if ( null !== $date && ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) ) {
				$this->fail( __( 'Dates must use the YYYY-MM-DD format.', 'nemtly-booking' ), [ $field ] );
			}
		}

		if ( $coupon->get( 'start_date' ) && $coupon->get( 'expiry_date' ) && $coupon->get( 'expiry_date' ) < $coupon->get( 'start_date' ) ) {
			$this->fail( __( 'The expiry date cannot be before the start date.', 'nemtly-booking' ), [ 'expiry_date' ] );
		}

		foreach ( [ 'usage_limit', 'usage_limit_per_email', 'minimum_amount', 'maximum_discount' ] as $field ) {
			$number = $coupon->get( $field );
			if ( null !== $number && $number < 0 ) {
				$this->fail( __( 'Limits and amounts cannot be negative.', 'nemtly-booking' ), [ $field ] );
			}
		}

		if ( ! in_array( $coupon->get( 'status' ), [ Coupon::STATUS_ACTIVE, Coupon::STATUS_INACTIVE ], true ) ) {
			$this->fail( __( 'Status must be active or inactive.', 'nemtly-booking' ), [ 'status' ] );
		}
	}
}
