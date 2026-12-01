<?php
/**
 * DESCRIPTION: The PDF invoice for a paid booking: gathers business, customer, price and payments,
 * renders templates/invoice.php with dompdf, and attaches it to booking emails.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Gateways\Stripe_Gateway;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Event_Repository;
use NemtlyBooking\Repositories\Payment_Repository;
use WP_Error;

/**
 * Invoice Service class
 *
 * There's one invoice per booking. It's rendered on demand, so it always shows
 * the current payments; nothing is stored.
 *
 * @since PBOOKING_SINCE
 */
class Invoice_Service {

    /**
     * Customer emails that carry the invoice.
     */
    const EMAIL_TYPES = [ 'booking_confirmation', 'booking_confirmed', 'balance_paid', 'invoice' ];

    /**
     * Settings service.
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Payment repository.
     *
     * @var Payment_Repository
     */
    private $payment_repository;

    /**
     * Event repository.
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Temp files written for email attachments, deleted at shutdown.
     *
     * @var string[]
     */
    private $temp_files = [];

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Settings_Service   $settings_service   Settings service.
     * @param Payment_Repository $payment_repository Payment repository.
     * @param Event_Repository   $event_repository   Event repository.
     */
    public function __construct( Settings_Service $settings_service, Payment_Repository $payment_repository, Event_Repository $event_repository ) {
        $this->settings_service   = $settings_service;
        $this->payment_repository = $payment_repository;
        $this->event_repository   = $event_repository;
    }

    /**
     * Hook the invoice into booking emails.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function register(): void {
        add_filter( 'nemtly_booking_email_attachments', [ $this, 'attach_to_email' ], 10, 4 );
    }

    /**
     * Signature for a booking's invoice download link.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $uuid Booking UUID.
     *
     * @return string Hex HMAC.
     */
    public static function sign( string $uuid ): string {
        return hash_hmac( 'sha256', 'invoice|' . $uuid, wp_salt( 'auth' ) );
    }

    /**
     * Download link for a booking's invoice. The signature is the authorisation.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $uuid Booking UUID.
     *
     * @return string
     */
    public static function download_url( string $uuid ): string {
        return add_query_arg(
            'sig',
            self::sign( $uuid ),
            rest_url( 'nemtly-booking/v1/bookings/uuid/' . rawurlencode( $uuid ) . '/invoice' )
        );
    }

    /**
     * Invoice number: the prefix and the booking ID.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $booking_id Booking ID.
     *
     * @return string
     */
    public function number( int $booking_id ): string {
        return (string) $this->settings_service->get_setting( 'invoice_prefix', 'INV-' ) . $booking_id;
    }

    /**
     * Whether a booking has anything to invoice.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool
     */
    public function has_invoice( Booking $booking ): bool {
        return (float) ( $this->pricing_of( $booking )['total'] ?? 0 ) > 0;
    }

    /**
     * Totals, payments, refund and amount due for the invoice. Pure.
     *
     * @since PBOOKING_SINCE
     *
     * @param array                            $pricing   booking_meta.pricing (or the fallback from pricing_of()).
     * @param \NemtlyBooking\Models\Payment[]  $payments  The booking's payment rows.
     * @param array                            $meta      booking_meta, for the refund outcome.
     * @param bool                             $cancelled Whether the booking is cancelled or rejected (nothing is due then).
     *
     * @return array `{ payments: [ {date, label, amount} ], paid, refunded, due }`.
     */
    public static function summary( array $pricing, array $payments, array $meta, bool $cancelled ): array {
        $currency = (string) ( $pricing['currency'] ?? 'USD' );
        $rows     = [];
        $paid     = 0.0;

        foreach ( $payments as $payment ) {
            if ( ! in_array( $payment->get_status(), [ Status::PAYMENT_SUCCEEDED, Status::PAYMENT_COMPLETED, Status::PAYMENT_REFUNDED ], true ) ) {
                continue;
            }
            $paid  += (float) $payment->get_amount();
            $rows[] = [
                'date'   => (string) $payment->get_created_at(),
                'label'  => self::payment_label( $payment ),
                'amount' => (float) $payment->get_amount(),
            ];
        }
        $paid = Pricing_Service::round_money( $paid, $currency );

        $refunded = 0.0;
        $outcome  = (string) ( $meta['refund'] ?? '' );
        if ( in_array( $outcome, [ 'refunded', 'partial' ], true ) ) {
            // A rejection refund records no amount: everything paid went back.
            $refunded = isset( $meta['refund_amount'] ) ? (float) $meta['refund_amount'] : $paid;
        }

        $due = $cancelled ? 0.0 : max( 0.0, Pricing_Service::round_money( (float) ( $pricing['total'] ?? 0 ) - $paid, $currency ) );

        return [
            'payments' => $rows,
            'paid'     => $paid,
            'refunded' => Pricing_Service::round_money( $refunded, $currency ),
            'due'      => $due,
        ];
    }

    /**
     * Everything the template needs for one booking's invoice.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return array
     */
    public function data_for( Booking $booking ): array {
        $event    = $this->event_repository->find( $booking->get_event_id() );
        $pricing  = $this->pricing_of( $booking );
        $meta     = $booking->get_booking_meta();
        $payments = $this->payment_repository->find_by_booking_id( $booking->get_id() );
        $address  = '';

        $field = (string) $this->settings_service->get_setting( 'invoice_address_field', '' );
        if ( '' !== $field ) {
            foreach ( (array) ( $meta['custom_fields'] ?? [] ) as $row ) {
                if ( is_array( $row ) && ( $row['key'] ?? '' ) === $field && is_string( $row['value'] ?? null ) ) {
                    $address = $row['value'];
                }
            }
        }

        $data = $this->base_data();

        $data['number']   = $this->number( $booking->get_id() );
        $data['date']     = $this->format_date( $booking->get_created_at() );
        $data['customer'] = [
            'name'    => $booking->get_attendee_name(),
            'email'   => $booking->get_attendee_email(),
            'address' => $address,
        ];
        $data['item']     = [
            'title' => $event instanceof Event ? $event->get_title() : '',
            'when'  => $this->format_session( $booking->get_booking_date(), $booking->get_booking_start() ),
        ];
        $data['pricing']  = $pricing;
        $data['summary']  = self::summary(
            $pricing,
            $payments,
            $meta,
            in_array( $booking->get_booking_status(), [ Status::BOOKING_CANCELLED, Status::BOOKING_REJECTED ], true )
        );

        /**
         * Filters the data an invoice is rendered from.
         *
         * @since PBOOKING_SINCE
         *
         * @param array        $data    Invoice data (business, customer, item, pricing, summary, ...).
         * @param Booking|null $booking The booking, or null for the settings preview.
         */
        return (array) apply_filters( 'nemtly_booking_invoice_data', $data, $booking );
    }

    /**
     * Sample invoice data for the settings preview, using the saved settings.
     *
     * @since PBOOKING_SINCE
     *
     * @return array
     */
    public function sample_data(): array {
        $settings = $this->settings_service->get_settings();
        $currency = (string) ( $settings['currency'] ?? 'USD' );
        $tax_rate = ! empty( $settings['tax_enabled'] ) ? (float) $settings['tax_rate'] : 0.0;
        $tax      = Pricing_Service::round_money( 80 * $tax_rate / 100, $currency );

        $data             = $this->base_data();
        $data['number']   = $this->number( 1042 );
        $data['date']     = $this->format_date( gmdate( 'Y-m-d H:i:s' ) ); // UTC, like a booking's created_at.
        $data['customer'] = [
            'name'    => 'Jack Miller',
            'email'   => 'jack@example.com',
            'address' => "12 George Street\nSydney NSW 2000",
        ];
        $data['item']     = [
            'title' => __( 'Sample session', 'nemtly-booking' ),
            'when'  => $this->format_session( current_time( 'Y-m-d' ), current_time( 'Y-m-d' ) . ' 10:00:00' ),
        ];
        $data['pricing']  = [
            'currency'           => $currency,
            'subtotal'           => 80,
            'discount'           => 0,
            'tax_label'          => (string) ( $settings['tax_label'] ?? '' ),
            'tax_rate'           => $tax_rate,
            'prices_include_tax' => false,
            'tax'                => $tax,
            'total'              => 80 + $tax,
        ];
        $deposit          = Pricing_Service::round_money( ( 80 + $tax ) / 4, $currency );
        $data['summary']  = [
            'payments' => [
                [
                    'date'   => current_time( 'mysql' ),
                    'label'  => __( 'Deposit', 'nemtly-booking' ),
                    'amount' => $deposit,
                ],
            ],
            'paid'     => $deposit,
            'refunded' => 0.0,
            'due'      => 80 + $tax - $deposit,
        ];

        /** This filter is documented in includes/Services/Invoice_Service.php */
        return (array) apply_filters( 'nemtly_booking_invoice_data', $data, null );
    }

    /**
     * Render invoice data as HTML.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $invoice Invoice data from data_for() or sample_data().
     *
     * @return string
     */
    public function html( array $invoice ): string {
        $symbol   = get_option( 'nemtly_currency_symbol', '$' );
        $decimals = Stripe_Gateway::is_zero_decimal( (string) ( $invoice['pricing']['currency'] ?? '' ) ) ? 0 : 2;
        $money    = static function ( $amount ) use ( $symbol, $decimals ) {
            return $symbol . number_format_i18n( (float) $amount, $decimals );
        };

        ob_start();
        include NEMTLY_BOOKING_PATH . 'templates/invoice.php';
        $html = (string) ob_get_clean();

        /**
         * Filters the invoice HTML before it's turned into a PDF.
         *
         * @since PBOOKING_SINCE
         *
         * @param string $html    Invoice HTML.
         * @param array  $invoice Invoice data.
         */
        return (string) apply_filters( 'nemtly_booking_invoice_html', $html, $invoice );
    }

    /**
     * Render invoice data as a PDF.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $invoice Invoice data.
     *
     * @return string|WP_Error PDF bytes.
     */
    public function pdf( array $invoice ) {
        if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
            return new WP_Error( 'invoice_unavailable', __( 'The PDF library is missing.', 'nemtly-booking' ), [ 'status' => 500 ] );
        }

        // No remote fetches, PHP or JavaScript: the logo is embedded as a data URI.
        $options = new \Dompdf\Options();
        $options->set( 'isRemoteEnabled', false );
        $options->set( 'isPhpEnabled', false );
        $options->set( 'isJavascriptEnabled', false );
        $options->set( 'defaultFont', 'DejaVu Sans' );
        $options->set( 'fontCache', get_temp_dir() );
        $options->set( 'tempDir', get_temp_dir() );

        $dompdf = new \Dompdf\Dompdf( $options );
        $dompdf->loadHtml( $this->html( $invoice ), 'UTF-8' );
        $dompdf->setPaper( 'A4' );
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Add the invoice PDF to customer booking emails.
     *
     * @since PBOOKING_SINCE
     *
     * @param string[] $attachments Files already attached.
     * @param string   $type        Email type key.
     * @param Booking  $booking     The booking.
     *
     * @return string[]
     */
    public function attach_to_email( $attachments, $type, $booking ) {
        if ( ! in_array( $type, self::EMAIL_TYPES, true ) || ! $booking instanceof Booking ) {
            return $attachments;
        }
        if ( ! $this->settings_service->get_setting( 'invoice_enabled', true ) || ! $this->has_invoice( $booking ) ) {
            return $attachments;
        }

        $pdf = $this->pdf( $this->data_for( $booking ) );
        if ( is_wp_error( $pdf ) ) {
            return $attachments;
        }

        // A private folder per file keeps the attachment's name readable (INV-1042.pdf).
        $dir = trailingslashit( get_temp_dir() ) . 'nemtly-invoice-' . wp_generate_password( 16, false );
        if ( ! wp_mkdir_p( $dir ) ) {
            return $attachments;
        }
        $file = $dir . '/' . sanitize_file_name( $this->number( $booking->get_id() ) ) . '.pdf';
        if ( false === file_put_contents( $file, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file for wp_mail.
            return $attachments;
        }

        if ( ! $this->temp_files ) {
            add_action( 'shutdown', [ $this, 'delete_temp_files' ] );
        }
        $this->temp_files[] = $file;
        $attachments[]      = $file;

        return $attachments;
    }

    /**
     * Delete the email attachment files once the request is done.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function delete_temp_files(): void {
        foreach ( $this->temp_files as $file ) {
            wp_delete_file( $file );
            @rmdir( dirname( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty temp folder.
        }
        $this->temp_files = [];
    }

    /**
     * Email the invoice to the customer again.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool False when there's nothing to invoice.
     */
    public function resend( Booking $booking ): bool {
        if ( ! $this->has_invoice( $booking ) ) {
            return false;
        }

        /**
         * Fires when an admin asks for a booking's invoice to be emailed again.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $booking Booking data.
         */
        do_action( 'nemtly_booking_invoice_requested', $booking->to_array() );

        return true;
    }

    /**
     * The booking's price snapshot, or one built from the stored amount for bookings without it.
     *
     * @param Booking $booking Booking.
     *
     * @return array
     */
    private function pricing_of( Booking $booking ): array {
        $meta = $booking->get_booking_meta();
        if ( ! empty( $meta['pricing'] ) && is_array( $meta['pricing'] ) ) {
            return $meta['pricing'];
        }
        $amount = $booking->get_payment_amount();

        return [
            'currency' => $booking->get_payment_currency(),
            'subtotal' => $amount,
            'discount' => 0,
            'tax'      => 0,
            'total'    => $amount,
        ];
    }

    /**
     * Business block shared by real and sample invoices.
     *
     * @return array
     */
    private function base_data(): array {
        $settings = $this->settings_service->get_settings();
        $name     = (string) ( $settings['invoice_business_name'] ?? '' );

        return [
            'business' => [
                'name'       => '' !== $name ? $name : get_bloginfo( 'name' ),
                'address'    => (string) ( $settings['invoice_business_address'] ?? '' ),
                'tax_number' => (string) ( $settings['tax_number'] ?? '' ),
                'logo'       => $this->logo_data_uri( (int) ( $settings['invoice_logo_id'] ?? 0 ) ),
            ],
            'footer'   => (string) ( $settings['invoice_footer'] ?? '' ),
        ];
    }

    /**
     * The logo as a data URI, so dompdf never fetches a URL.
     *
     * @param int $attachment_id Chosen image, or 0 for the site logo.
     *
     * @return string Data URI, or '' when there's no usable image.
     */
    private function logo_data_uri( int $attachment_id ): string {
        if ( ! $attachment_id ) {
            $attachment_id = (int) get_theme_mod( 'custom_logo' );
        }
        $file = $attachment_id ? get_attached_file( $attachment_id ) : '';
        $type = $file ? wp_check_filetype( $file )['type'] : '';
        if ( ! $file || ! in_array( $type, [ 'image/png', 'image/jpeg', 'image/gif' ], true ) || ! is_readable( $file ) ) {
            return '';
        }

        return 'data:' . $type . ';base64,' . base64_encode( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local image embedded in the PDF.
    }

    /**
     * Format a stored date in the site's date format.
     *
     * @param string $mysql Date as Y-m-d H:i:s.
     *
     * @return string
     */
    private function format_date( string $mysql ): string {
        $time = strtotime( $mysql );

        return $time ? wp_date( get_option( 'date_format' ), $time ) : $mysql;
    }

    /**
     * When the session is, in the site's formats. Booking times are already site time.
     *
     * @since PBOOKING_SINCE
     *
     * @param string      $date  Booking date, Y-m-d.
     * @param string|null $start Start as Y-m-d H:i:s, or null when the booking has no time.
     *
     * @return string
     */
    private function format_session( string $date, ?string $start ): string {
        $format = get_option( 'date_format' );

        return $start
            ? (string) mysql2date( $format . ' ' . get_option( 'time_format' ), $start )
            : (string) mysql2date( $format, $date );
    }

    /**
     * Payment row label: Deposit, Balance, Payment, or how it was paid at the venue.
     *
     * @param \NemtlyBooking\Models\Payment $payment Payment.
     *
     * @return string
     */
    private static function payment_label( $payment ): string {
        if ( 'venue' === $payment->get_gateway() ) {
            $method = json_decode( (string) $payment->get_gateway_response(), true )['method'] ?? 'other';
            $labels = [
                'cash'  => __( 'Paid at venue (cash)', 'nemtly-booking' ),
                'card'  => __( 'Paid at venue (card)', 'nemtly-booking' ),
                'other' => __( 'Paid at venue', 'nemtly-booking' ),
            ];

            return $labels[ $method ] ?? $labels['other'];
        }

        switch ( $payment->get_payment_type() ) {
            case 'deposit':
                return __( 'Deposit', 'nemtly-booking' );
            case 'balance':
                return __( 'Balance', 'nemtly-booking' );
            default:
                return __( 'Payment', 'nemtly-booking' );
        }
    }
}
