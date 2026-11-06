<?php
/**
 * DESCRIPTION: Coupon model — a discount code and its validity rules.
 *
 * @package NemtlyBooking\Models
 */

namespace NemtlyBooking\Models;

/**
 * Coupon class
 *
 * @since PBOOKING_SINCE
 */
class Coupon {

	public const TYPE_PERCENTAGE   = 'percentage';
	public const TYPE_FIXED_AMOUNT = 'fixed_amount';

	public const STATUS_ACTIVE   = 'active';
	public const STATUS_INACTIVE = 'inactive';

	/**
	 * Coupon data keyed by column name.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $data Row data; JSON columns may be encoded strings or arrays.
	 */
	public function __construct( array $data = [] ) {
		$this->data = [
			'id'                    => (int) ( $data['id'] ?? 0 ),
			'code'                  => strtoupper( (string) ( $data['code'] ?? '' ) ),
			'description'           => (string) ( $data['description'] ?? '' ),
			'discount_type'         => (string) ( $data['discount_type'] ?? self::TYPE_PERCENTAGE ),
			'discount_value'        => (float) ( $data['discount_value'] ?? 0 ),
			'start_date'            => self::nullable_string( $data['start_date'] ?? null ),
			'expiry_date'           => self::nullable_string( $data['expiry_date'] ?? null ),
			'usage_limit'           => self::nullable_int( $data['usage_limit'] ?? null ),
			'usage_limit_per_email' => array_key_exists( 'usage_limit_per_email', $data ) ? self::nullable_int( $data['usage_limit_per_email'] ) : 1,
			'usage_count'           => (int) ( $data['usage_count'] ?? 0 ),
			'minimum_amount'        => self::nullable_float( $data['minimum_amount'] ?? null ),
			'maximum_discount'      => self::nullable_float( $data['maximum_discount'] ?? null ),
			'applicable_events'     => self::id_list( $data['applicable_events'] ?? [] ),
			'applicable_categories' => self::id_list( $data['applicable_categories'] ?? [] ),
			'status'                => (string) ( $data['status'] ?? self::STATUS_ACTIVE ),
			'created_at'            => (string) ( $data['created_at'] ?? '' ),
			'updated_at'            => (string) ( $data['updated_at'] ?? '' ),
		];
	}

	/**
	 * Magic-free accessor for any column.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $key Column name.
	 *
	 * @return mixed
	 */
	public function get( string $key ) {
		return $this->data[ $key ] ?? null;
	}

	/**
	 * Whether the coupon is switched on.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return self::STATUS_ACTIVE === $this->data['status'];
	}

	/**
	 * Export as an array (REST shape; id lists decoded).
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return array
	 */
	public function to_array(): array {
		return $this->data;
	}

	/**
	 * Export as a database row (id lists JSON-encoded).
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return array
	 */
	public function to_row(): array {
		$row = $this->data;

		$row['applicable_events']     = $row['applicable_events'] ? wp_json_encode( $row['applicable_events'] ) : null;
		$row['applicable_categories'] = $row['applicable_categories'] ? wp_json_encode( $row['applicable_categories'] ) : null;

		return $row;
	}

	/**
	 * Normalise a nullable string, treating empty and zero dates as null.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string|null
	 */
	private static function nullable_string( $value ): ?string {
		if ( null === $value || '' === $value || '0000-00-00' === $value ) {
			return null;
		}

		return (string) $value;
	}

	/**
	 * Normalise a nullable integer.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null
	 */
	private static function nullable_int( $value ): ?int {
		return ( null === $value || '' === $value ) ? null : (int) $value;
	}

	/**
	 * Normalise a nullable float.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return float|null
	 */
	private static function nullable_float( $value ): ?float {
		return ( null === $value || '' === $value ) ? null : (float) $value;
	}

	/**
	 * Normalise a list of IDs from an array or JSON string.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int[]
	 */
	private static function id_list( $value ): array {
		if ( is_string( $value ) ) {
			$value = '' === $value ? [] : json_decode( $value, true );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_values( array_unique( array_filter( array_map( 'intval', $value ) ) ) );
	}
}
