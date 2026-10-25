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
use NemtlyBooking\Repositories\Payment_Repository;
use NemtlyBooking\Models\Payment;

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
        ];

        $payment = new Payment( $payment_data );

        $saved_payment = $this->payment_repository->create( $payment );

        // Trigger generic payment method success hook
        do_action( 'nemtly_booking_payment_succeeded', $saved_payment, $payable_id, $payable_type );

        // Trigger specific payable type hook
        do_action( "nemtly_booking_payment_succeeded_{$payable_type}", $saved_payment, $payable_id );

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
                $this->payment_repository->update( $payment->get_id(), array_merge( $payment->to_array(), [ 'status' => Status::PAYMENT_REFUNDED ] ) );
            }
            $meta['refund'] = $refunded ? 'refunded' : 'failed';
        }

        if ( isset( $meta['refund'] ) ) {
            $this->booking_service->update_booking( $booking_id, [ 'booking_meta' => $meta ], [ 'actor' => 'payment' ] );
        }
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
