<?php
/**
 * DESCRIPTION: Payment service handling Stripe payment initiation, webhook processing,
 * and payment record creation. Bridges booking confirmation with payment gateway.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Gateways\Stripe_Gateway;
use NemtlyBooking\Interfaces\Payment_Gateway_Interface;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Payment_Repository;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Payment;
use WP_Error;

/**
 * Class Payment_Service
 */
class Payment_Service {
    /**
     * Payment repository
     *
     * @var Payment_Repository
     */
    private $payment_repository;

    /**
     * Booking service
     *
     * @var Booking_Service
     */
    private $booking_service;

    /**
     * Payment gateway
     *
     * @var Payment_Gateway_Interface
     */
    private $gateway;

    /**
     * Settings Service
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Booking repository, created on first use.
     *
     * @var Booking_Repository|null
     */
    private $booking_repository;

    /**
     * Constructor
     *
     * @param Payment_Repository        $payment_repository Payment repository.
     * @param Payment_Gateway_Interface $gateway            Payment gateway.
     * @param Settings_Service          $settings_service   Settings service.
     * @param Booking_Service           $booking_service    Booking service.
     */
    public function __construct(
        Payment_Repository $payment_repository,
        Payment_Gateway_Interface $gateway,
        Settings_Service $settings_service,
        Booking_Service $booking_service
    ) {
        $this->payment_repository = $payment_repository;
        $this->gateway            = $gateway;
        $this->settings_service   = $settings_service;
        $this->booking_service    = $booking_service;
    }

    /**
     * Initiate payment for payable entity
     *
     * @param \NemtlyBooking\Interfaces\Payable $payable Payable entity.
     *
     * @return array Result with client_secret.
     * @throws \Exception If payment fails.
     */
    public function initiate_payment( \NemtlyBooking\Interfaces\Payable $payable ): array {
        $currency = $this->settings_service->get_setting( 'currency', 'USD' );
        $amount   = $payable->get_payment_amount();

        // Create intent via gateway
        $result = $this->gateway->process_payment(
            $amount,
            $currency,
            [
				'payable_id'   => $payable->get_id(),
				'payable_type' => $payable->get_type(),
				'booking_id'   => $payable->get_type() === 'booking' ? $payable->get_id() : 0, // Fallback for legacy
				'portion'      => $this->portion_of( $payable ),
			]
        );

        if ( ! $result['success'] ) {
            throw new \Exception( $result['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $result;
    }

    /**
     * Handle Stripe Webhook
     *
     * @param string $payload    Raw payload.
     * @param string $sig_header Signature header.
     *
     * @return void
     */
    public function handle_webhook( string $payload, string $sig_header ): void {
        try {
            $event = $this->gateway->verify_webhook( $payload, $sig_header );
        } catch ( \Exception $e ) {
            http_response_code( 400 );
            exit();
        }

        // Handle the event
        switch ( $event->type ) {
            case 'payment_intent.succeeded':
                $payment_intent = $event->data->object;
                $this->handle_payment_success( $payment_intent );
                break;
            case 'payment_intent.payment_failed':
                $payment_intent = $event->data->object;
                $this->handle_payment_failure( $payment_intent );
                break;
            default:
                break;
        }

        http_response_code( 200 );
    }

    /**
     * Handle successful payment
     *
     * @param object $payment_intent Stripe PaymentIntent object.
     */
    private function handle_payment_success( object $payment_intent ): void {
        $payable_id   = $payment_intent->metadata->payable_id ?? 0;
        $payable_type = $payment_intent->metadata->payable_type ?? 'booking';

        // Backward Compatibility for Intetnts created before this change
        if ( empty( $payable_id ) && ! empty( $payment_intent->metadata->booking_id ) ) {
            $payable_id   = $payment_intent->metadata->booking_id;
            $payable_type = 'booking';
        }

        if ( ! $payable_id ) {
            return;
        }

        // Check if payment already recorded
        $existing = $this->payment_repository->find_by_transaction_id( $payment_intent->id );

        if ( $existing ) {
            return;
        }

        // Create payment record
        $payment_data = [
            'payable_id'       => $payable_id,
            'payable_type'     => $payable_type,
            'booking_id'       => 'booking' === $payable_type ? $payable_id : 0,
            'transaction_id'   => $payment_intent->id,
            'amount'           => Stripe_Gateway::from_minor_units( $payment_intent->amount, $payment_intent->currency ), // Convert minor units to logic unit
            'currency'         => strtoupper( $payment_intent->currency ),
            'status'           => Status::PAYMENT_SUCCEEDED,
            'gateway'          => $this->gateway->get_id(),
            'gateway_response' => json_encode( $payment_intent ),
            'payment_type'     => in_array( $payment_intent->metadata->portion ?? '', [ 'deposit', 'balance' ], true ) ? $payment_intent->metadata->portion : 'full',
        ];

        $payment = new Payment( $payment_data );

        $saved_payment = $this->payment_repository->create( $payment );

        // Trigger generic payment method success hook
        do_action( 'nemtly_booking_payment_succeeded', $saved_payment, $payable_id, $payable_type );

        // Trigger specific payable type hook
        do_action( "nemtly_booking_payment_succeeded_{$payable_type}", $saved_payment, $payable_id );

        // A balance paid later: the booking is already confirmed.
        if ( 'booking' === $payable_type && 'balance' === ( $payment_intent->metadata->portion ?? '' ) ) {
            $this->after_balance_payment( (int) $payable_id );
            return;
        }

        // Update booking status if it's a booking
        if ( 'booking' === $payable_type ) {
            try {
                $booking = $this->booking_service->get_booking( (int) $payable_id );
                $meta    = $booking ? $booking->get_booking_meta() : [];

                if ( 'card' === ( $meta['approval_kind'] ?? '' ) && Status::BOOKING_PENDING === $booking->get_booking_status() ) {
                    // Held card booking (spec 10): paid, and now it waits for the admin.
                    $meta['awaiting_approval'] = true;
                    $booking                   = $this->booking_service->update_booking( (int) $payable_id, [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );

                    /**
                     * Fires when a held card booking has been paid and starts waiting for approval.
                     *
                     * Free and offline bookings wait from the moment they are created, so
                     * they don't fire this; listen to `nemtly_booking_event_booking_created`
                     * and check `booking_meta.awaiting_approval` for those.
                     *
                     * @since PBOOKING_SINCE
                     *
                     * @param array $data The booking, as an array.
                     */
                    do_action( 'nemtly_booking_event_booking_awaiting_approval', $booking->to_array() );
                } else {
                    $this->booking_service->transition_status( (int) $payable_id, Status::BOOKING_CONFIRMED, [ 'actor' => 'payment' ] );
                }
            } catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                // Don't fail the webhook; booking can be confirmed manually if needed.
            }
        }
    }

    /**
     * Register the payment side of the booking lifecycle.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function register(): void {
        // Before the "not accepted" email (priority 10), so it can say whether the refund went through.
        add_action( 'nemtly_booking_event_booking_rejected', [ $this, 'refund_rejected_booking' ], 5 );
        // Before the cancellation email (priority 10), so it can say what was refunded.
        add_action( 'nemtly_booking_event_booking_cancelled', [ $this, 'refund_cancelled_booking' ], 5, 2 );
        add_action( 'nemtly_booking_hourly_reminder', [ $this, 'send_due_balance_links' ] );
    }

    /**
     * Refund a held card booking the admin rejected (spec 10).
     *
     * Records the outcome in booking_meta.refund (`refunded` or `failed`) for
     * the email and the admin screens. Offline payments are never refunded here.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The rejected booking, as an array.
     *
     * @return void
     */
    public function refund_rejected_booking( $booking_data ): void {
        $meta = $booking_data['booking_meta'] ?? [];
        if ( 'card' !== ( $meta['approval_kind'] ?? '' ) ) {
            return;
        }

        $booking_id = (int) ( $booking_data['id'] ?? 0 );
        foreach ( (array) $this->payment_repository->find_by_booking_id( $booking_id ) as $payment ) {
            if ( Status::PAYMENT_SUCCEEDED !== $payment->get_status() || $this->gateway->get_id() !== $payment->get_gateway() ) {
                continue;
            }

            $refunded = $this->gateway->refund_payment( $payment->get_transaction_id() );
            if ( $refunded ) {
                $this->payment_repository->update(
                    $payment->get_id(),
                    array_merge(
                        $payment->to_array(),
                        [
                            'status'          => Status::PAYMENT_REFUNDED,
                            'refunded_amount' => $payment->get_amount(),
                        ]
                    )
                );
            }
            $meta['refund'] = $refunded ? 'refunded' : 'failed';
        }

        if ( isset( $meta['refund'] ) ) {
            $this->booking_service->update_booking( $booking_id, [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );
        }
    }

    /**
     * Whether a booking's payment now is its deposit or the full amount.
     *
     * @since PBOOKING_SINCE
     *
     * @param \NemtlyBooking\Interfaces\Payable $payable Payable entity.
     *
     * @return string `deposit` or `full`.
     */
    private function portion_of( $payable ): string {
        if ( ! $payable instanceof Booking ) {
            return 'full';
        }

        return 'deposit' === ( $payable->get_booking_meta()['pricing']['pay_mode'] ?? '' ) ? 'deposit' : 'full';
    }

    /**
     * Total, paid and due for a booking. Pure: works from its pricing and payments.
     *
     * @since PBOOKING_SINCE
     *
     * @param array     $pricing  The booking's `booking_meta.pricing`.
     * @param Payment[] $payments The booking's payments.
     *
     * @return array `{ total, paid, due }`.
     */
    public static function balance_of( array $pricing, array $payments ): array {
        $currency = (string) ( $pricing['currency'] ?? 'USD' );
        $total    = (float) ( $pricing['total'] ?? 0 );
        $paid     = 0.0;

        foreach ( $payments as $payment ) {
            if ( in_array( $payment->get_status(), [ Status::PAYMENT_SUCCEEDED, Status::PAYMENT_COMPLETED ], true ) ) {
                $paid += (float) $payment->get_amount();
            }
        }

        $paid = Pricing_Service::round_money( $paid, $currency );

        return [
            'total' => $total,
            'paid'  => $paid,
            'due'   => max( 0.0, Pricing_Service::round_money( $total - $paid, $currency ) ),
        ];
    }

    /**
     * A booking's balance, read from the database.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return array `{ total, paid, due }`.
     */
    public function get_balance( Booking $booking ): array {
        return self::balance_of(
            (array) ( $booking->get_booking_meta()['pricing'] ?? [] ),
            (array) $this->payment_repository->find_by_booking_id( $booking->get_id() )
        );
    }

    /**
     * Link that takes a customer to pay a booking's balance. Signed, so it can't be guessed.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $uuid Booking UUID.
     *
     * @return string
     */
    public static function balance_url( string $uuid ): string {
        return add_query_arg(
            'token',
            self::balance_token( $uuid ),
            rest_url( 'nemtly-booking/v1/bookings/uuid/' . rawurlencode( $uuid ) . '/pay-balance' )
        );
    }

    /**
     * Signature for a balance link.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $uuid Booking UUID.
     *
     * @return string
     */
    public static function balance_token( string $uuid ): string {
        return substr( hash_hmac( 'sha256', 'balance|' . $uuid, wp_salt( 'auth' ) ), 0, 32 );
    }

    /**
     * Start (or reuse) a Stripe Checkout page for a booking's balance.
     *
     * Reusing the open page stops two tabs from taking the balance twice.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return string|WP_Error Checkout URL.
     */
    public function start_balance_checkout( Booking $booking ) {
        $balance = $this->get_balance( $booking );
        if ( $balance['due'] <= 0 || Status::BOOKING_CANCELLED === $booking->get_booking_status() ) {
            return new WP_Error( 'nothing_due', __( 'There is nothing left to pay on this booking.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }

        $meta = $booking->get_booking_meta();

        // ponytail: two first clicks at the same moment can still open two pages; lock here if that shows up.
        $existing = $this->gateway->get_checkout( (string) ( $meta['balance_checkout'] ?? '' ) );
        if ( $existing && $existing['open'] && abs( $existing['amount'] - $balance['due'] ) < 0.01 ) {
            return $existing['url'];
        }

        $return_url = $this->dashboard_url();

        try {
            $checkout = $this->gateway->create_checkout(
                $balance['due'],
                (string) ( $meta['pricing']['currency'] ?? $this->settings_service->get_setting( 'currency', 'USD' ) ),
                [
                    'payable_id'   => $booking->get_id(),
                    'payable_type' => 'booking',
                    'booking_id'   => $booking->get_id(),
                    'portion'      => 'balance',
                ],
                sprintf(
                    /* translators: %s: booking reference */
                    __( 'Balance for booking %s', 'nemtly-booking' ),
                    $booking->get_booking_uuid()
                ),
                add_query_arg( 'balance_paid', '1', $return_url ),
                $return_url
            );
        } catch ( \Exception $e ) {
            return new WP_Error( 'checkout_failed', $e->getMessage(), [ 'status' => 502 ] );
        }

        $meta['balance_checkout'] = $checkout['id'];
        $this->booking_service->update_booking( $booking->get_id(), [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );

        return $checkout['url'];
    }

    /**
     * Record a balance payment taken at the venue (cash, card machine, other).
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $booking_id Booking ID.
     * @param float  $amount     Amount received.
     * @param string $method     `cash`, `card` or `other`.
     *
     * @return Payment|WP_Error
     */
    public function record_venue_payment( int $booking_id, float $amount, string $method ) {
        $booking = $this->booking_service->get_booking( $booking_id );
        if ( ! $booking ) {
            return new WP_Error( 'booking_not_found', __( 'Booking not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
        }

        // ponytail: check then insert; two people recording the same balance at once could both pass.
        $balance = $this->get_balance( $booking );
        if ( $amount <= 0 || $amount - $balance['due'] > 0.001 ) {
            return new WP_Error(
                'invalid_amount',
                sprintf(
                    /* translators: %s: amount still due */
                    __( 'Enter an amount above 0 and no more than the %s still due.', 'nemtly-booking' ),
                    number_format_i18n( $balance['due'], 2 )
                ),
                [ 'status' => 400 ]
            );
        }

        $method = in_array( $method, [ 'cash', 'card', 'other' ], true ) ? $method : 'other';
        $meta   = $booking->get_booking_meta();

        $payment = $this->payment_repository->create(
            new Payment(
                [
                    'payable_id'       => $booking_id,
                    'payable_type'     => 'booking',
                    'booking_id'       => $booking_id,
                    'transaction_id'   => 'venue-' . $booking_id . '-' . wp_generate_password( 8, false ),
                    'amount'           => $amount,
                    'currency'         => (string) ( $meta['pricing']['currency'] ?? $this->settings_service->get_setting( 'currency', 'USD' ) ),
                    'status'           => Status::PAYMENT_SUCCEEDED,
                    'gateway'          => 'venue',
                    'gateway_response' => wp_json_encode( [ 'method' => $method ] ),
                    'payment_type'     => 'balance',
                ]
            )
        );

        if ( ! $payment ) {
            return new WP_Error( 'payment_failed', __( 'The payment could not be saved.', 'nemtly-booking' ), [ 'status' => 500 ] );
        }

        /**
         * Fires after a payment taken at the venue is recorded.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $payment    The payment, as an array.
         * @param int   $booking_id Booking ID.
         */
        do_action( 'nemtly_booking_payment_recorded', $payment->to_array(), $booking_id );

        $this->after_balance_payment( $booking_id );

        return $payment;
    }

    /**
     * After a balance payment: mark the balance paid once nothing is left.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $booking_id Booking ID.
     *
     * @return void
     */
    private function after_balance_payment( int $booking_id ): void {
        $booking = $this->booking_service->get_booking( $booking_id );
        if ( ! $booking ) {
            return;
        }

        $meta = $booking->get_booking_meta();
        if ( 'due' !== ( $meta['balance_status'] ?? '' ) || $this->get_balance( $booking )['due'] > 0 ) {
            return;
        }

        $meta['balance_status'] = 'paid';
        unset( $meta['balance_checkout'] );
        $booking = $this->booking_service->update_booking( $booking_id, [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );

        /**
         * Fires when a booking's balance has been paid in full.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $booking The booking, as an array.
         */
        do_action( 'nemtly_booking_balance_paid', $booking->to_array() );
    }

    /**
     * Email the balance link for bookings starting within the "send the balance link" window.
     *
     * Runs hourly. 0 days means the link only goes out with the confirmation.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function send_due_balance_links(): void {
        $days = (int) $this->settings_service->get_setting( 'balance_link_days', 3 );
        if ( $days <= 0 ) {
            return;
        }

        $now = current_datetime();
        foreach ( $this->booking_repository()->find_starting_between( $now->format( 'Y-m-d H:i:s' ), $now->modify( "+{$days} days" )->format( 'Y-m-d H:i:s' ) ) as $booking ) {
            $meta = $booking->get_booking_meta();
            if ( 'due' !== ( $meta['balance_status'] ?? '' ) || ! empty( $meta['balance_link_sent'] ) || ! $booking->is_confirmed() ) {
                continue;
            }

            $this->send_balance_link( $booking );
        }
    }

    /**
     * Email a booking's balance link now (also the admin's "Send balance link").
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool False when nothing is due.
     */
    public function send_balance_link( Booking $booking ): bool {
        $balance = $this->get_balance( $booking );
        if ( $balance['due'] <= 0 ) {
            return false;
        }

        /**
         * Fires when a booking's balance link should be emailed to the customer.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $booking The booking, as an array.
         * @param array $balance `{ total, paid, due }`.
         */
        do_action( 'nemtly_booking_balance_due', $booking->to_array(), $balance );

        $meta                      = $booking->get_booking_meta();
        $meta['balance_link_sent'] = gmdate( 'Y-m-d H:i:s' );
        $this->booking_service->update_booking( $booking->get_id(), [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );

        return true;
    }

    /**
     * Apply the refund setting when a customer cancels.
     *
     * Admin cancellations are left to the admin. Only Stripe payments are refunded;
     * money taken offline or at the venue never is. The outcome goes in
     * booking_meta.refund (`refunded`, `partial`, `failed`, `manual`, `none`) and
     * booking_meta.refund_amount, for the emails.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The cancelled booking, as an array.
     * @param array $context      Who cancelled: `{ actor, reason }`.
     *
     * @return void
     */
    public function refund_cancelled_booking( $booking_data, $context = [] ): void {
        if ( 'customer' !== ( $context['actor'] ?? '' ) ) {
            return;
        }

        $booking_id = (int) ( $booking_data['id'] ?? 0 );
        $meta       = $booking_data['booking_meta'] ?? [];
        $payments   = array_values(
            array_filter(
                (array) $this->payment_repository->find_by_booking_id( $booking_id ),
                function ( $payment ) {
                    return Status::PAYMENT_SUCCEEDED === $payment->get_status() && $this->gateway->get_id() === $payment->get_gateway();
                }
            )
        );

        $plan = self::refund_plan( (array) ( $meta['pricing'] ?? [] ), $payments );
        if ( $plan['refundable'] <= 0 && $plan['kept'] <= 0 ) {
            return; // Nothing was paid by card.
        }

        $policy = (string) $this->settings_service->get_setting( 'refund_policy', 'manual' );

        if ( 'no_refund' === $policy ) {
            $meta['refund'] = 'none';
        } elseif ( 'automatic_full' === $policy && $plan['refundable'] > 0 ) {
            $failed = false;
            foreach ( $payments as $payment ) {
                $amount = $plan['refunds'][ $payment->get_id() ] ?? 0;
                if ( $amount <= 0 ) {
                    continue;
                }
                if ( is_wp_error( $this->refund( $payment, $amount ) ) ) {
                    $failed = true;
                }
            }
            $meta['refund'] = $failed ? 'failed' : ( $plan['kept'] > 0 ? 'partial' : 'refunded' );
        } elseif ( 'automatic_full' === $policy ) {
            $meta['refund'] = 'none'; // Only a non-refundable deposit was paid.
        } else {
            $meta['refund'] = 'manual';
        }

        $meta['refund_amount'] = $plan['refundable'];
        $booking               = $this->booking_service->update_booking( $booking_id, [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );

        if ( in_array( $meta['refund'], [ 'manual', 'failed' ], true ) && $plan['refundable'] > 0 ) {
            /**
             * Fires when a cancelled booking needs a refund made by hand.
             *
             * @since PBOOKING_SINCE
             *
             * @param array $booking The booking, as an array.
             * @param float $amount  Amount that could be refunded.
             */
            do_action( 'nemtly_booking_refund_needed', $booking->to_array(), $plan['refundable'] );
        }
    }

    /**
     * Refund a Stripe payment, all of what's left or part of it, and record it on the payment.
     *
     * Used by the admin and Team panel Refund button and by the refund setting on cancel.
     *
     * @since PBOOKING_SINCE
     *
     * @param Payment    $payment Payment.
     * @param float|null $amount  Amount, or null for everything not yet refunded.
     *
     * @return Payment|WP_Error The updated payment.
     */
    public function refund( Payment $payment, ?float $amount = null ) {
        if ( 'stripe' !== $payment->get_gateway() || ! in_array( $payment->get_status(), [ Status::PAYMENT_SUCCEEDED, Status::PAYMENT_COMPLETED ], true ) ) {
            return new WP_Error( 'not_refundable', __( 'Only card payments that went through can be refunded here.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }

        $currency  = (string) $payment->get_currency();
        $remaining = Pricing_Service::round_money( (float) $payment->get_amount() - (float) $payment->get_refunded_amount(), $currency );
        $amount    = null === $amount ? $remaining : Pricing_Service::round_money( $amount, $currency );
        if ( $amount <= 0 || $amount > $remaining + 0.001 ) {
            /* translators: %s: amount that can still be refunded */
            return new WP_Error( 'invalid_amount', sprintf( __( 'Enter an amount up to %s.', 'nemtly-booking' ), number_format_i18n( $remaining, 2 ) ), [ 'status' => 400 ] );
        }

        // A whole, never-refunded payment goes without an amount, so Stripe refunds it exactly.
        $whole = $amount >= $remaining - 0.001;
        $first = (float) $payment->get_refunded_amount() <= 0;
        if ( ! $this->gateway->refund_payment( $payment->get_transaction_id(), $whole && $first ? null : $amount ) ) {
            return new WP_Error( 'refund_failed', __( 'Stripe refused the refund. Check the payment in your Stripe dashboard.', 'nemtly-booking' ), [ 'status' => 502 ] );
        }

        $changes = [ 'refunded_amount' => Pricing_Service::round_money( (float) $payment->get_refunded_amount() + $amount, $currency ) ];
        if ( $whole ) {
            $changes['status'] = Status::PAYMENT_REFUNDED;
        }
        $updated = $this->payment_repository->update( $payment->get_id(), array_merge( $payment->to_array(), $changes ) );

        /**
         * Fires after a payment is refunded, by hand or by the refund setting.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $payment Payment after the refund.
         * @param float $amount  Amount refunded now.
         */
        do_action( 'nemtly_booking_payment_refunded', $updated ? $updated->to_array() : $payment->to_array(), $amount );

        return $updated ? $updated : $payment;
    }

    /**
     * Work out how much of a cancelled booking's card payments to refund. Pure.
     *
     * With a non-refundable deposit the deposit amount is kept, even when the
     * customer paid in full. Balance payments are refunded first.
     *
     * @since PBOOKING_SINCE
     *
     * @param array     $pricing  The booking's `booking_meta.pricing`.
     * @param Payment[] $payments Succeeded card payments.
     *
     * @return array `{ refundable, kept, refunds: [ payment_id => amount ] }`.
     */
    public static function refund_plan( array $pricing, array $payments ): array {
        $currency = (string) ( $pricing['currency'] ?? 'USD' );
        $paid     = 0.0;
        foreach ( $payments as $payment ) {
            // Money already refunded by hand can't be refunded again.
            $paid += (float) $payment->get_amount() - (float) $payment->get_refunded_amount();
        }

        $keep = ! empty( $pricing['deposit_non_refundable'] ) ? min( $paid, (float) ( $pricing['deposit'] ?? 0 ) ) : 0.0;
        $left = Pricing_Service::round_money( $paid - $keep, $currency );

        // Balance payments first, so a deposit payment is the one left untouched.
        usort(
            $payments,
            static function ( $a, $b ) {
                return ( 'balance' === $b->get_payment_type() ) <=> ( 'balance' === $a->get_payment_type() );
            }
        );

        $refunds = [];
        foreach ( $payments as $payment ) {
            $amount = min( $left, (float) $payment->get_amount() - (float) $payment->get_refunded_amount() );
            if ( $amount > 0 ) {
                $refunds[ $payment->get_id() ] = Pricing_Service::round_money( $amount, $currency );
                $left                         -= $amount;
            }
        }

        return [
            'refundable' => Pricing_Service::round_money( $paid - $keep, $currency ),
            'kept'       => Pricing_Service::round_money( $keep, $currency ),
            'refunds'    => $refunds,
        ];
    }

    /**
     * The customer dashboard page, where balance payments return.
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    public function dashboard_url(): string {
        $page_id = (int) $this->settings_service->get_setting( 'dashboard_page_id', 0 );
        $url     = $page_id > 0 ? get_permalink( $page_id ) : '';

        return $url ? $url : home_url( '/' );
    }

    /**
     * Booking repository, for the balance link cron.
     *
     * @since PBOOKING_SINCE
     *
     * @return Booking_Repository
     */
    private function booking_repository(): Booking_Repository {
        if ( ! $this->booking_repository ) {
            $this->booking_repository = new Booking_Repository();
        }

        return $this->booking_repository;
    }

    /**
     * Handle failed payment
     *
     * @param object $payment_intent Stripe PaymentIntent object.
     */
    private function handle_payment_failure( object $payment_intent ): void {
        $payable_id   = $payment_intent->metadata->payable_id ?? 0;
        $payable_type = $payment_intent->metadata->payable_type ?? 'booking';

        // Trigger failure hook
        do_action( 'nemtly_booking_payment_failed', $payment_intent, $payable_id, $payable_type );
    }
}
