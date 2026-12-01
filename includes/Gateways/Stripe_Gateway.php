<?php
/**
 * DESCRIPTION: Stripe payment gateway: PaymentIntents, refunds, webhook verification,
 * and conversion between amounts and Stripe's smallest currency unit.
 *
 * Stripe Gateway
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Gateways;

use NemtlyBooking\Interfaces\Payment_Gateway_Interface;
use NemtlyBooking\Services\Settings_Service;
use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Checkout\Session;
use Stripe\Webhook;

/**
 * Class Stripe_Gateway
 */
class Stripe_Gateway implements Payment_Gateway_Interface {
    /**
     * Currencies Stripe charges in whole units (no cents).
     *
     * @var string[]
     */
    const ZERO_DECIMAL_CURRENCIES = [ 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ];

    /**
     * Settings service
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Stripe Secret Key
     *
     * @var string
     */
    private $secret_key;

    /**
     * Stripe Publishable Key
     *
     * @var string
     */
    private $publishable_key;

    /**
     * Webhook Secret
     *
     * @var string
     */
    private $webhook_secret;

    /**
     * Constructor
     *
     * @param Settings_Service $settings_service Settings service.
     */
    public function __construct( Settings_Service $settings_service ) {
        $this->settings_service = $settings_service;
        $this->init_stripe();
    }

    /**
     * Initialize Stripe
     */
    private function init_stripe() {
        $this->secret_key      = $this->settings_service->get_setting( 'stripe_secret_key' );
        $this->publishable_key = $this->settings_service->get_setting( 'stripe_publishable_key' );
        $this->webhook_secret  = $this->settings_service->get_setting( 'stripe_webhook_secret' );

        if ( $this->secret_key ) {
            Stripe::setApiKey( $this->secret_key );
        }
    }

    /**
     * Get gateway ID
     *
     * @return string
     */
    public function get_id() {
        return 'stripe';
    }

    /**
     * Get gateway name
     *
     * @return string
     */
    public function get_name() {
        return 'Stripe';
    }

    /**
     * Process a payment (create PaymentIntent)
     *
     * @param float  $amount   Amount to charge.
     * @param string $currency Currency code.
     * @param array  $metadata Additional metadata.
     *
     * @return array Result.
     */
    public function process_payment( $amount, $currency, $metadata = [] ) {
        try {
            $client_secret = $this->create_payment_intent( $amount, $currency, $metadata );
            return [
                'success'       => true,
                'client_secret' => $client_secret,
                'message'       => __( 'Payment intent created', 'nemtly-booking' ),
            ];
        } catch ( \Exception $e ) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Refund a payment
     *
     * @param string $transaction_id Transaction ID.
     * @param float  $amount         Amount to refund.
     *
     * @return bool
     */
    public function refund_payment( $transaction_id, $amount = null ) {
        if ( ! $this->secret_key ) {
            return false;
        }

        try {
            $params = [ 'payment_intent' => $transaction_id ];
            if ( $amount ) {
                // A partial refund is sent in minor units, so it needs the charge's own currency.
                $currency         = PaymentIntent::retrieve( $transaction_id )->currency;
                $params['amount'] = $this->calculate_amount( $amount, $currency );
            }

            Refund::create( $params );
            return true;
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Create a payment intent
     *
     * @param float  $amount   Amount.
     * @param string $currency Currency.
     * @param array  $metadata Metadata.
     *
     * @return string Client secret.
     * @throws \Exception Stripe exception.
     */
    public function create_payment_intent( $amount, $currency, $metadata = [] ) {
        if ( ! $this->secret_key ) {
            throw new \Exception( __( 'Stripe is not configured', 'nemtly-booking' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $intent = PaymentIntent::create(
            [
				'amount'                    => $this->calculate_amount( $amount, $currency ),
				'currency'                  => strtolower( $currency ),
				'metadata'                  => $metadata,
				'automatic_payment_methods' => [
					'enabled' => true,
				],
			]
        );

        return $intent->client_secret;
    }

    /**
     * Start a Stripe Checkout page for one payment.
     *
     * The metadata goes on the PaymentIntent, so the payment arrives through
     * the payment_intent.succeeded webhook like a booking-form payment.
     *
     * @since PBOOKING_SINCE
     *
     * @param float  $amount      Amount.
     * @param string $currency    Currency.
     * @param array  $metadata    Metadata for the PaymentIntent.
     * @param string $description Line item shown to the customer.
     * @param string $success_url Where to send the customer after paying.
     * @param string $cancel_url  Where to send the customer if they go back.
     *
     * @return array `{ id, url }`.
     * @throws \Exception When Stripe isn't configured or refuses.
     */
    public function create_checkout( $amount, $currency, $metadata, $description, $success_url, $cancel_url ) {
        if ( ! $this->secret_key ) {
            throw new \Exception( __( 'Stripe is not configured', 'nemtly-booking' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $session = Session::create(
            [
                'mode'                => 'payment',
                'line_items'          => [
                    [
                        'quantity'   => 1,
                        'price_data' => [
                            'currency'     => strtolower( $currency ),
                            'unit_amount'  => $this->calculate_amount( $amount, $currency ),
                            'product_data' => [ 'name' => $description ],
                        ],
                    ],
                ],
                'payment_intent_data' => [ 'metadata' => $metadata ],
                'metadata'            => $metadata,
                'success_url'         => $success_url,
                'cancel_url'          => $cancel_url,
            ]
        );

        return [
            'id'  => $session->id,
            'url' => $session->url,
        ];
    }

    /**
     * Look up a Checkout Session.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $id Session ID.
     *
     * @return array|null `{ id, url, open, amount }`, or null when it can't be found.
     */
    public function get_checkout( $id ) {
        if ( ! $this->secret_key || '' === (string) $id ) {
            return null;
        }

        try {
            $session = Session::retrieve( $id );
        } catch ( \Exception $e ) {
            return null;
        }

        return [
            'id'     => $session->id,
            'url'    => $session->url,
            'open'   => 'open' === $session->status,
            'amount' => self::from_minor_units( (int) $session->amount_total, (string) $session->currency ),
        ];
    }

    /**
     * Verify webhook signature
     *
     * @param string $payload    Raw payload.
     * @param string $sig_header Signature header.
     *
     * @return mixed Event object.
     * @throws \Exception Webhook exception.
     */
    public function verify_webhook( $payload, $sig_header ) {
        if ( ! $this->webhook_secret ) {
            throw new \Exception( 'Webhook secret not configured' );
        }

        return Webhook::constructEvent(
            $payload,
            $sig_header,
            $this->webhook_secret
        );
    }

    /**
     * Calculate amount in smallest currency unit (e.g. cents)
     *
     * @param float  $amount   Amount.
     * @param string $currency Currency.
     *
     * @return int
     */
    private function calculate_amount( $amount, $currency ) {
        return self::to_minor_units( $amount, $currency );
    }

    /**
     * Convert an amount to Stripe's smallest currency unit (e.g. 45.00 USD -> 4500, 5000 JPY -> 5000).
     *
     * @since PBOOKING_SINCE
     *
     * @param float  $amount   Amount in the currency's normal unit.
     * @param string $currency Currency code.
     *
     * @return int
     */
    public static function to_minor_units( $amount, $currency ) {
        if ( self::is_zero_decimal( $currency ) ) {
            return (int) $amount;
        }

        return (int) round( $amount * 100 );
    }

    /**
     * Convert an amount from Stripe's smallest currency unit (e.g. 4500 USD -> 45.0, 5000 JPY -> 5000.0).
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $amount   Amount in minor units, as Stripe reports it.
     * @param string $currency Currency code.
     *
     * @return float
     */
    public static function from_minor_units( $amount, $currency ) {
        if ( self::is_zero_decimal( $currency ) ) {
            return (float) $amount;
        }

        return $amount / 100;
    }

    /**
     * Whether Stripe charges this currency in whole units.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $currency Currency code.
     *
     * @return bool
     */
    public static function is_zero_decimal( $currency ) {
        return in_array( strtoupper( $currency ), self::ZERO_DECIMAL_CURRENCIES, true );
    }
}
