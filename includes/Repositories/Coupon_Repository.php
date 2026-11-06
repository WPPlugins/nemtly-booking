<?php
/**
 * DESCRIPTION: Data access for coupons and their usage rows.
 *
 * @package NemtlyBooking\Repositories
 */

namespace NemtlyBooking\Repositories;

use NemtlyBooking\Interfaces\Repository_Interface;
use NemtlyBooking\Models\Coupon;

/**
 * Coupon Repository class
 *
 * @since PBOOKING_SINCE
 */
class Coupon_Repository implements Repository_Interface {

	/**
	 * Coupons table.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Usage table.
	 *
	 * @var string
	 */
	private $usage_table;

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 */
	public function __construct() {
		$this->table       = nemtly_booking_get_coupons_table();
		$this->usage_table = nemtly_booking_get_coupon_usage_table();
	}

	/**
	 * Find a coupon by ID.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $id Coupon ID.
	 *
	 * @return Coupon|null
	 */
	public function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return $row ? new Coupon( $row ) : null;
	}

	/**
	 * Find a coupon by its (case-insensitive) code.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $code Coupon code.
	 *
	 * @return Coupon|null
	 */
	public function find_by_code( string $code ): ?Coupon {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE code = %s", strtoupper( $code ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return $row ? new Coupon( $row ) : null;
	}

	/**
	 * Find all coupons, newest first.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $args Unused; reserved by the interface.
	 *
	 * @return Coupon[]
	 */
	public function find_all( $args = [] ) {
		global $wpdb;

		$rows = $wpdb->get_results( "SELECT * FROM {$this->table} ORDER BY id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map(
			static function ( $row ) {
				return new Coupon( $row );
			},
			$rows ? $rows : []
		);
	}

	/**
	 * Insert a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Coupon|array $data Coupon or column data.
	 *
	 * @return Coupon|false
	 */
	public function create( $data ) {
		global $wpdb;

		$row = ( $data instanceof Coupon ? $data : new Coupon( $data ) )->to_row();
		$now = current_time( 'mysql' );

		unset( $row['id'], $row['usage_count'] );
		$row['created_at'] = $now;
		$row['updated_at'] = $now;

		if ( ! $wpdb->insert( $this->table, $row ) ) {
			return false;
		}

		return $this->find( $wpdb->insert_id );
	}

	/**
	 * Update a coupon. Only the supplied columns change.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int   $id   Coupon ID.
	 * @param array $data Column data.
	 *
	 * @return Coupon|false
	 */
	public function update( $id, $data ) {
		global $wpdb;

		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}

		$row = ( new Coupon( array_merge( $existing->to_array(), (array) $data ) ) )->to_row();
		unset( $row['id'], $row['usage_count'], $row['created_at'] );
		$row['updated_at'] = current_time( 'mysql' );

		if ( false === $wpdb->update( $this->table, $row, [ 'id' => $id ], null, [ '%d' ] ) ) {
			return false;
		}

		return $this->find( $id );
	}

	/**
	 * Delete a coupon and its usage rows.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $id Coupon ID.
	 *
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;

		$wpdb->delete( $this->usage_table, [ 'coupon_id' => $id ], [ '%d' ] );

		return (bool) $wpdb->delete( $this->table, [ 'id' => $id ], [ '%d' ] );
	}

	/**
	 * Count coupons.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $args Unused; reserved by the interface.
	 *
	 * @return int
	 */
	public function count( $args = [] ) {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Count how many times an email has used a coupon.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $coupon_id Coupon ID.
	 * @param string $email     Attendee email.
	 *
	 * @return int
	 */
	public function count_usage_by_email( int $coupon_id, string $email ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->usage_table} WHERE coupon_id = %d AND attendee_email = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$coupon_id,
				strtolower( $email )
			)
		);
	}

	/**
	 * Atomically claim one use. Fails when the total limit is already reached.
	 *
	 * A single conditional UPDATE keeps two simultaneous requests from both
	 * taking the last use.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $coupon_id Coupon ID.
	 *
	 * @return bool True when a use was claimed.
	 */
	public function claim_use( int $coupon_id ): bool {
		global $wpdb;

		$affected = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table} SET usage_count = usage_count + 1 WHERE id = %d AND ( usage_limit IS NULL OR usage_count < usage_limit )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$coupon_id
			)
		);

		return 1 === (int) $affected;
	}

	/**
	 * Give back one claimed use.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $coupon_id Coupon ID.
	 *
	 * @return void
	 */
	public function release_claim( int $coupon_id ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table} SET usage_count = usage_count - 1 WHERE id = %d AND usage_count > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$coupon_id
			)
		);
	}

	/**
	 * Insert a usage row.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $coupon_id Coupon ID.
	 * @param int    $booking_id Booking ID.
	 * @param string $email     Attendee email.
	 * @param float  $discount  Discount applied.
	 *
	 * @return bool
	 */
	public function insert_usage( int $coupon_id, int $booking_id, string $email, float $discount ): bool {
		global $wpdb;

		return (bool) $wpdb->insert(
			$this->usage_table,
			[
				'coupon_id'       => $coupon_id,
				'booking_id'      => $booking_id,
				'attendee_email'  => strtolower( $email ),
				'discount_amount' => $discount,
				'used_at'         => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%s', '%f', '%s' ]
		);
	}

	/**
	 * Delete the usage row for a booking.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $coupon_id  Coupon ID.
	 * @param int $booking_id Booking ID.
	 *
	 * @return bool True when a row was deleted.
	 */
	public function delete_usage( int $coupon_id, int $booking_id ): bool {
		global $wpdb;

		return (bool) $wpdb->delete(
			$this->usage_table,
			[
				'coupon_id'  => $coupon_id,
				'booking_id' => $booking_id,
			],
			[ '%d', '%d' ]
		);
	}
}
