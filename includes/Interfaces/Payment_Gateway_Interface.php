<?php
/**
 * Payment Gateway Interface
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Interfaces;

/**
 * Interface Payment_Gateway_Interface
 */
interface Payment_Gateway_Interface {
    /**
     * Get gateway ID
     *
     * @return string
     */
    public function get_id();

    /**
     * Get gateway name
     *
     * @return string
     */
    public function get_name();

    /**
     * Process a payment
     *
     * @param float  $amount   Amount to charge.
     * @param string $currency Currency code.
     * @param array  $metadata Additional metadata (e.g. booking_id).
     *
     * @return array Result with 'success', 'transaction_id', 'message'.
     */
    public function process_payment( $amount, $currency, $metadata = [] );

    /**
     * Refund a payment
     *
     * @param string $transaction_id Transaction ID.
     * @param float  $amount         Amount to refund (null for full refund).
     *
     * @return bool True on success.
     */
    public function refund_payment( $transaction_id, $amount = null );

    /**
     * Create a payment intent (for frontend JS SDKs)
     *
     * @param float  $amount   Amount.
     * @param string $currency Currency.
     * @param array  $metadata Metadata.
     *
     * @return string Client secret.
     */
    public function create_payment_intent( $amount, $currency, $metadata = [] );

    /**
     * Verify webhook signature
     *
     * @param string $payload    Raw payload.
     * @param string $sig_header Signature header.
     *
     * @return mixed Event object or null if invalid.
     */
    public function verify_webhook( $payload, $sig_header );

    /**
     * Start a hosted checkout page and return its URL.
     *
     * The payment it takes must reach the gateway's normal "payment succeeded"
     * handling with $metadata attached, so it is recorded like any other.
     *
     * @since PBOOKING_SINCE
     *
     * @param float  $amount      Amount.
     * @param string $currency    Currency.
     * @param array  $metadata    Metadata for the payment.
     * @param string $description Line item shown to the customer.
     * @param string $success_url Where to send the customer after paying.
     * @param string $cancel_url  Where to send the customer if they go back.
     *
     * @return array `{ id, url }`.
     */
    public function create_checkout( $amount, $currency, $metadata, $description, $success_url, $cancel_url );

    /**
     * Look up a checkout started earlier.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $id Checkout ID.
     *
     * @return array|null `{ id, url, open, amount }` in normal units, or null when it can't be found.
     */
    public function get_checkout( $id );
}
