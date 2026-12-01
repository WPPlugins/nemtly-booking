<?php
/**
 * DESCRIPTION: Works out what a paid booking costs: price, coupon, tax and total,
 * rounded the way Stripe charges. Also holds a booking's coupon use and gives it back on cancel.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Event_Creator;
use NemtlyBooking\Gateways\Stripe_Gateway;
use NemtlyBooking\Models\Event;
use WP_Error;

/**
 * Pricing Service class
 *
 * @since PBOOKING_SINCE
 */
class Pricing_Service {

	/**
	 * Settings service.
	 *
	 * @var Settings_Service
	 */
	private $settings_service;

	/**
	 * Coupon service.
	 *
	 * @var Coupon_Service
	 */
	private $coupon_service;

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Settings_Service $settings_service Settings service.
	 * @param Coupon_Service   $coupon_service   Coupon service.
	 */
	public function __construct( Settings_Service $settings_service, Coupon_Service $coupon_service ) {
		$this->settings_service = $settings_service;
		$this->coupon_service   = $coupon_service;
	}

	/**
	 * Hook coupon release into the booking lifecycle.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'nemtly_booking_event_booking_cancelled', [ $this, 'release_coupon' ] );
		add_action( 'nemtly_booking_event_booking_rejected', [ $this, 'release_coupon' ] );
	}

	/**
	 * Price breakdown for a booking.
	 *
	 * Order: price → coupon → tax. With tax-inclusive prices the total stays the
	 * discounted price and the tax is the part of it that is tax.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param float  $price       Resolved price before discount.
	 * @param int    $event_id    Event being booked.
	 * @param string $coupon_code Coupon code as typed ('' for none).
	 * @param string $email       Attendee email ('' when not yet known).
	 *
	 * @return array|WP_Error The breakdown, or an attendee-facing coupon error.
	 */
	public function quote( float $price, int $event_id, string $coupon_code = '', string $email = '' ) {
		$currency = strtoupper( (string) $this->settings_service->get_setting( 'currency', 'USD' ) );
		$subtotal = self::round_money( max( 0.0, $price ), $currency );

		$quote = [
			'currency'               => $currency,
			'subtotal'               => $subtotal,
			'discount'               => 0.0,
			'coupon_id'              => 0,
			'coupon_code'            => '',
			'tax_label'              => '',
			'tax_rate'               => 0.0,
			'prices_include_tax'     => false,
			'tax'                    => 0.0,
			'total'                  => $subtotal,
			'deposit'                => 0.0,
			'deposit_allow_full'     => false,
			'deposit_non_refundable' => false,
		];

		if ( '' !== trim( $coupon_code ) && $subtotal > 0 ) {
			if ( ! $this->settings_service->get_setting( 'coupons_enabled', false ) ) {
				return new WP_Error( 'coupons_disabled', __( 'Coupons are not available.', 'nemtly-booking' ), [ 'status' => 400 ] );
			}

			$result = $this->coupon_service->validate( $coupon_code, $event_id, $subtotal, $email );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$quote['discount']    = self::round_money( $result['discount'], $currency );
			$quote['coupon_id']   = (int) $result['coupon']->get( 'id' );
			$quote['coupon_code'] = (string) $result['coupon']->get( 'code' );
		}

		$taxable = self::round_money( $subtotal - $quote['discount'], $currency );
		$rate    = (float) $this->settings_service->get_setting( 'tax_rate', 0 );

		if ( $this->settings_service->get_setting( 'tax_enabled', false ) && $rate > 0 && $taxable > 0 ) {
			$inclusive                   = (bool) $this->settings_service->get_setting( 'prices_include_tax', false );
			$quote['tax_label']          = (string) $this->settings_service->get_setting( 'tax_label', '' );
			$quote['tax_rate']           = $rate;
			$quote['prices_include_tax'] = $inclusive;
			$quote['tax']                = $inclusive
				? self::round_money( $taxable - $taxable / ( 1 + $rate / 100 ), $currency )
				: self::round_money( $taxable * $rate / 100, $currency );
			$quote['total']              = $inclusive ? $taxable : self::round_money( $taxable + $quote['tax'], $currency );
		} else {
			$quote['total'] = $taxable;
		}

		$rules = $this->deposit_rules( $event_id );
		if ( $rules && $quote['total'] > 0 ) {
			$deposit = 'fixed' === $rules['type']
				? (float) $rules['value']
				: $quote['total'] * (float) $rules['value'] / 100;
			$deposit = self::round_money( $deposit, $currency );

			// A deposit of nothing, or of everything, is just a full payment.
			if ( $deposit > 0 && $deposit < $quote['total'] ) {
				$quote['deposit']                = $deposit;
				$quote['deposit_allow_full']     = (bool) $rules['allow_full'];
				$quote['deposit_non_refundable'] = (bool) $rules['non_refundable'];
			}
		}

		/**
		 * Filters a booking's price breakdown.
		 *
		 * @since PBOOKING_SINCE
		 *
		 * @param array  $quote       The breakdown: subtotal, discount, coupon, tax and total.
		 * @param float  $price       Resolved price before discount.
		 * @param int    $event_id    Event being booked.
		 * @param string $coupon_code Coupon code as typed.
		 */
		return apply_filters( 'nemtly_booking_price_breakdown', $quote, $price, $event_id, $coupon_code );
	}

	/**
	 * The deposit rules that apply to an event: its own, or the site's.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $event_id Event ID.
	 *
	 * @return array|null `{ type, value, allow_full, non_refundable }`, or null for no deposit.
	 */
	public function deposit_rules( int $event_id ): ?array {
		$own = Event::sanitize_deposit( get_post_meta( $event_id, Event_Creator::META_DEPOSIT, true ) );
		if ( $own ) {
			return 'none' === $own['mode'] ? null : $own;
		}

		if ( ! $this->settings_service->get_setting( 'deposit_enabled', false ) ) {
			return null;
		}

		return [
			'type'           => 'fixed' === $this->settings_service->get_setting( 'deposit_type', 'percentage' ) ? 'fixed' : 'percentage',
			'value'          => (float) $this->settings_service->get_setting( 'deposit_value', 25 ),
			'allow_full'     => (bool) $this->settings_service->get_setting( 'deposit_allow_full', true ),
			'non_refundable' => (bool) $this->settings_service->get_setting( 'deposit_non_refundable', false ),
		];
	}

	/**
	 * What the customer pays now: the deposit, or the total.
	 *
	 * The deposit applies to card payments only. The customer may choose the
	 * full price when the rules allow it.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $quote  A quote().
	 * @param bool   $card   Paying by card (Stripe).
	 * @param string $choice `deposit` or `full`, from the booking form.
	 *
	 * @return string `deposit` or `full`.
	 */
	public static function pay_mode( array $quote, bool $card, string $choice ): string {
		if ( ! $card || (float) ( $quote['deposit'] ?? 0 ) <= 0 ) {
			return 'full';
		}

		return 'full' === $choice && ! empty( $quote['deposit_allow_full'] ) ? 'full' : 'deposit';
	}

	/**
	 * Hold the quote's coupon use before the booking is saved.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $quote A quote().
	 * @param string $email Attendee email.
	 *
	 * @return true|WP_Error
	 */
	public function reserve_coupon( array $quote, string $email ) {
		if ( empty( $quote['coupon_id'] ) || $this->coupon_service->reserve_use( (int) $quote['coupon_id'], $email ) ) {
			return true;
		}

		return new WP_Error( 'coupon_limit_reached', __( 'This coupon has reached its usage limit.', 'nemtly-booking' ), [ 'status' => 409 ] );
	}

	/**
	 * Tie a reserved coupon use to the saved booking.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $quote      A quote().
	 * @param int    $booking_id Saved booking ID.
	 * @param string $email      Attendee email.
	 *
	 * @return void
	 */
	public function attach_coupon( array $quote, int $booking_id, string $email ): void {
		if ( ! empty( $quote['coupon_id'] ) ) {
			$this->coupon_service->attach_use( (int) $quote['coupon_id'], $booking_id, $email, (float) $quote['discount'] );
		}
	}

	/**
	 * Give back a coupon use held for a booking that was never saved.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $quote A quote().
	 *
	 * @return void
	 */
	public function cancel_coupon_reservation( array $quote ): void {
		if ( ! empty( $quote['coupon_id'] ) ) {
			$this->coupon_service->cancel_reservation( (int) $quote['coupon_id'] );
		}
	}

	/**
	 * Give a cancelled or rejected booking's coupon use back.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $booking_data The booking, as an array.
	 *
	 * @return void
	 */
	public function release_coupon( $booking_data ): void {
		$coupon_id = (int) ( $booking_data['booking_meta']['pricing']['coupon_id'] ?? 0 );
		if ( $coupon_id > 0 ) {
			$this->coupon_service->release_usage( $coupon_id, (int) ( $booking_data['id'] ?? 0 ) );
		}
	}

	/**
	 * Plain-text payment summary for emails, one line per item.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $quote  A booking's `booking_meta.pricing`.
	 * @param string $symbol Currency symbol.
	 *
	 * @return string '' when there's nothing to pay.
	 */
	public static function format_summary( array $quote, string $symbol ): string {
		if ( empty( $quote ) || (float) ( $quote['subtotal'] ?? 0 ) <= 0 ) {
			return '';
		}

		$decimals = Stripe_Gateway::is_zero_decimal( (string) ( $quote['currency'] ?? '' ) ) ? 0 : 2;
		$money    = static function ( $amount ) use ( $symbol, $decimals ) {
			return $symbol . number_format_i18n( (float) $amount, $decimals );
		};
		$tax_name = '' !== ( $quote['tax_label'] ?? '' ) ? $quote['tax_label'] : __( 'Tax', 'nemtly-booking' );
		$tax      = (float) ( $quote['tax'] ?? 0 );

		$lines = [ __( 'Payment Summary:', 'nemtly-booking' ) ];
		/* translators: %s: amount with currency symbol */
		$lines[] = sprintf( __( '- Price: %s', 'nemtly-booking' ), $money( $quote['subtotal'] ) );

		if ( (float) ( $quote['discount'] ?? 0 ) > 0 ) {
			/* translators: 1: coupon code, 2: discount with currency symbol */
			$lines[] = sprintf( __( '- Discount (%1$s): -%2$s', 'nemtly-booking' ), $quote['coupon_code'], $money( $quote['discount'] ) );
		}

		if ( $tax > 0 && empty( $quote['prices_include_tax'] ) ) {
			/* translators: 1: tax name, e.g. GST, 2: rate, e.g. 10, 3: tax with currency symbol */
			$lines[] = sprintf( __( '- %1$s (%2$s%%): %3$s', 'nemtly-booking' ), $tax_name, $quote['tax_rate'], $money( $tax ) );
		}

		/* translators: %s: total with currency symbol */
		$lines[] = sprintf( __( '- Total: %s', 'nemtly-booking' ), $money( $quote['total'] ) );

		if ( $tax > 0 && ! empty( $quote['prices_include_tax'] ) ) {
			/* translators: 1: tax name, e.g. GST, 2: tax with currency symbol */
			$lines[] = sprintf( __( '  Includes %1$s of %2$s', 'nemtly-booking' ), $tax_name, $money( $tax ) );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Round an amount to the currency's smallest unit (cents, or whole yen).
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 *
	 * @return float
	 */
	public static function round_money( float $amount, string $currency ): float {
		return round( $amount, Stripe_Gateway::is_zero_decimal( $currency ) ? 0 : 2 );
	}
}
