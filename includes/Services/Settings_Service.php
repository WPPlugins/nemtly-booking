<?php
/**
 * Settings Service
 *
 * Manages global plugin settings including email configuration
 *
 * @package NemtlyBooking
 * @since   PBOOKING_SINCE
 */

namespace NemtlyBooking\Services;

/**
 * Settings Service class
 *
 * Handles global plugin settings and configuration
 *
 * @since PBOOKING_SINCE
 */
class Settings_Service {

    /**
     * Settings option name
     *
     * @since PBOOKING_SINCE
     *
     * @var string
     */
    private $option_name = 'nemtly_booking_settings';

    /**
     * Symbols for the codes in src/js/admin/utils/currencies.js. Any other code
     * is shown as the code itself, which is never ambiguous.
     *
     * @since PBOOKING_SINCE
     *
     * @var array
     */
    private const CURRENCY_SYMBOLS = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'CAD' => 'C$',
        'AUD' => 'A$',
        'NZD' => 'NZ$',
        'JPY' => '¥',
        'CNY' => 'CN¥',
        'HKD' => 'HK$',
        'SGD' => 'S$',
        'INR' => '₹',
        'BDT' => '৳',
        'IDR' => 'Rp',
        'MYR' => 'RM',
        'PHP' => '₱',
        'THB' => '฿',
        'VND' => '₫',
        'KRW' => '₩',
        'TWD' => 'NT$',
        'ILS' => '₪',
        'TRY' => '₺',
        'NGN' => '₦',
        'ZAR' => 'R',
        'PLN' => 'zł',
        'UAH' => '₴',
        'BRL' => 'R$',
        'MXN' => 'MX$',
    ];

    /**
     * Default settings
     *
     * @since PBOOKING_SINCE
     *
     * @var array
     */
    private $default_settings = [
        // Email Settings
        'email_notifications_enabled' => true,
        'admin_email'                 => '',
        'from_name'                   => '',
        'from_email'                  => '',
        'confirmation_subject'        => 'Booking Confirmation - {event_title}',
        'confirmation_message'        => '',
        'reminder_enabled'            => false,
        'reminder_hours'              => 24,
        'reminder_subject'            => 'Reminder: {event_title} tomorrow',
        'reminder_message'            => '',
        'email_attach_ics'            => true,

        // Payment Settings
        'stripe_publishable_key'      => '',
        'stripe_secret_key'           => '',
        'stripe_webhook_secret'       => '',
        'stripe_webhook_url'          => '',
        'currency'                    => 'USD',
        'accept_stripe'               => true,
        'accept_manual_payment'       => false,
        'manual_payment_label'        => '',
        'manual_payment_instructions' => '',
        'coupons_enabled'             => false,

        // Tax — one site-wide rate (see Pricing_Service).
        'tax_enabled'                 => false,
        'tax_label'                   => 'Tax',
        'tax_rate'                    => 0,
        'prices_include_tax'          => false,
        'tax_number'                  => '',

        // Invoices — one PDF per paid booking (see Invoice_Service). Empty name/logo fall back to the site's.
        'invoice_enabled'             => true,
        'invoice_business_name'       => '',
        'invoice_business_address'    => '',
        'invoice_logo_id'             => 0,
        'invoice_address_field'       => '', // key of a booking form question
        'invoice_prefix'              => 'INV-',
        'invoice_footer'              => '',

        // Deposits — global rules; events can override (Event::sanitize_deposit()).
        'deposit_enabled'             => false,
        'deposit_type'                => 'percentage',
        'deposit_value'               => 25,
        'deposit_allow_full'          => true,
        'deposit_non_refundable'      => false,
        'balance_link_days'           => 3, // days before the start; 0 = with the confirmation

        // What a customer cancellation does with card payments: manual, automatic_full or no_refund.
        'refund_policy'               => 'manual',

        // Google: hide slots that overlap Busy entries in the connected calendars (Google_Busy_Times).
        'gcal_busy_enabled'           => false,

        // Booking Settings
        // Kinds of booking held for approval by default (Event::APPROVAL_KINDS); events can override.
        'approval_required_for'       => [],
        'cancellation_allowed'        => false,
        'cancellation_deadline'       => 24, // hours before the start
        'reschedule_allowed'          => false,
        'reschedule_deadline'         => 24, // hours before the current start
        'reschedule_max'              => 1, // reschedules per booking

        // Page Settings — IDs of the WordPress pages hosting each shortcode.
        // 0 means "not selected"; consumers fall back to a search-by-shortcode
        // or omit the link entirely.
        'dashboard_page_id'           => 0,
        'team_panel_page_id'          => 0,

        // Business Hours — global default availability for new slot-based events.
        'business_hours'              => [
            'mon' => [
				[
					'start' => '09:00',
					'end'   => '17:00',
				],
			],
            'tue' => [
				[
					'start' => '09:00',
					'end'   => '17:00',
				],
			],
            'wed' => [
				[
					'start' => '09:00',
					'end'   => '17:00',
				],
			],
            'thu' => [
				[
					'start' => '09:00',
					'end'   => '17:00',
				],
			],
            'fri' => [
				[
					'start' => '09:00',
					'end'   => '17:00',
				],
			],
            'sat' => [],
            'sun' => [],
        ],

        // CAPTCHA Settings
        'captcha_type'                => 'disabled',
        'turnstile_site_key'          => '',
        'turnstile_secret_key'        => '',

        // Booking Form — site-wide custom questions, and hide/relabel for
        // the adjustable built-in fields. See Booking_Form_Service.
        'booking_form_fields'         => [],
        'booking_form_builtin'        => [
            'phone' => [
                'hidden' => false,
                'label'  => '',
            ],
            'notes' => [
                'hidden' => false,
                'label'  => '',
            ],
            'terms' => [
                'hidden' => false,
                'label'  => '',
            ],
        ],
    ];

    /**
     * Get all settings
     *
     * @since PBOOKING_SINCE
     *
     * @return array Settings array
     */
    public function get_settings() {
        $settings = get_option( $this->option_name, [] );

        // Merge with defaults to ensure all settings exist
        return wp_parse_args( $settings, $this->default_settings );
    }

    /**
     * Get a specific setting value
     *
     * @since PBOOKING_SINCE
     *
     * @param string $key           Setting key
     * @param mixed  $default_value Default value if setting doesn't exist
     *
     * @return mixed Setting value
     */
    public function get_setting( $key, $default_value = null ) {
        $settings = $this->get_settings();

        if ( isset( $settings[ $key ] ) ) {
            return $settings[ $key ];
        }

        return null !== $default_value ? $default_value : ( $this->default_settings[ $key ] ?? null );
    }

    /**
     * The symbol for the site's currency setting.
     *
     * Hooked to `default_option_nemtly_currency_symbol`: every price display reads
     * that option, which nothing stores, so without this they all showed "$" whatever
     * the currency. A site that stores the option itself still overrides this.
     *
     * @since PBOOKING_SINCE
     *
     * @return string Currency symbol, or the code and a space when it has none.
     */
    public function get_currency_symbol() {
        $code = (string) $this->get_setting( 'currency', 'USD' );

        return self::CURRENCY_SYMBOLS[ $code ] ?? $code . ' ';
    }

    /**
     * Update settings
     *
     * @since PBOOKING_SINCE
     *
     * @param array $new_settings New settings array
     *
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function update_settings( $new_settings ) {
        // Validate settings
        $validation_result = $this->validate_settings( $new_settings );
        if ( is_wp_error( $validation_result ) ) {
            return $validation_result;
        }

        // Get current settings
        $current_settings = $this->get_settings();

        // Merge with current settings
        $updated_settings = array_merge( $current_settings, $new_settings );

        // Sanitize settings
        $sanitized_settings = $this->sanitize_settings( $updated_settings );

        // Save settings
        $saved = update_option( $this->option_name, $sanitized_settings );

        // update_option() also returns false when the value is unchanged; only
        // a value that still differs after the call is a real failure.
        if ( ! $saved && maybe_serialize( get_option( $this->option_name ) ) === maybe_serialize( $sanitized_settings ) ) {
            return true;
        }

        if ( ! $saved ) {
            return new \WP_Error(
                'settings_save_failed',
                __( 'Failed to save settings', 'nemtly-booking' )
            );
        }

        // Dispatch settings updated event
        do_action( 'nemtly_booking_settings_updated', $sanitized_settings, $current_settings );

        return true;
    }

    /**
     * Update a single setting
     *
     * @since PBOOKING_SINCE
     *
     * @param string $key   Setting key
     * @param mixed  $value Setting value
     *
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function update_setting( $key, $value ) {
        return $this->update_settings( [ $key => $value ] );
    }

    /**
     * Reset settings to defaults
     *
     * @since PBOOKING_SINCE
     *
     * @return bool True on success, false on failure
     */
    public function reset_settings() {
        $reset = update_option( $this->option_name, $this->default_settings );

        if ( $reset ) {
            do_action( 'nemtly_booking_settings_reset', $this->default_settings );
        }

        return $reset;
    }

    /**
     * Whether a booking of this kind waits for the admin's approval.
     *
     * The event's own list wins; an event without one uses the site default.
     *
     * @since PBOOKING_SINCE
     *
     * @param \NemtlyBooking\Models\Event $event The booked event.
     * @param string                      $kind  'free', 'offline' or 'card' (Event::APPROVAL_KINDS).
     *
     * @return bool
     */
    public function booking_needs_approval( \NemtlyBooking\Models\Event $event, string $kind ): bool {
        $kinds = $event->get_approval_required_for();
        if ( null === $kinds ) {
            $kinds = (array) \NemtlyBooking\Models\Event::sanitize_approval_kinds( (array) $this->get_setting( 'approval_required_for', [] ) );
        }

        return in_array( $kind, $kinds, true );
    }

    /**
     * Get email settings
     *
     * @since PBOOKING_SINCE
     *
     * @return array Email settings
     */
    public function get_email_settings() {
        $settings = $this->get_settings();

        return [
            'notifications_enabled' => $settings['email_notifications_enabled'],
            'admin_email'           => ! empty( $settings['admin_email'] ) ? $settings['admin_email'] : get_option( 'admin_email' ),
            'from_name'             => ! empty( $settings['from_name'] ) ? $settings['from_name'] : get_option( 'blogname' ),
            'from_email'            => ! empty( $settings['from_email'] ) ? $settings['from_email'] : get_option( 'admin_email' ),
            'confirmation_subject'  => $settings['confirmation_subject'],
            'confirmation_message'  => ! empty( $settings['confirmation_message'] ) ? $settings['confirmation_message'] : $this->get_default_confirmation_message(),
            'reminder_enabled'      => $settings['reminder_enabled'],
            'reminder_hours'        => $settings['reminder_hours'],
            'reminder_subject'      => $settings['reminder_subject'],
            'reminder_message'      => ! empty( $settings['reminder_message'] ) ? $settings['reminder_message'] : $this->get_default_reminder_message(),
        ];
    }

    /**
     * Validate settings
     *
     * @since PBOOKING_SINCE
     *
     * @param array $settings Settings to validate
     *
     * @return true|WP_Error True on success, WP_Error on validation failure
     */
    private function validate_settings( $settings ) {
        $errors = [];

        // Validate email settings
        if ( isset( $settings['from_email'] ) && ! empty( $settings['from_email'] ) ) {
            if ( ! is_email( $settings['from_email'] ) ) {
                $errors[] = __( 'Invalid from email address', 'nemtly-booking' );
            }
        }

        if ( isset( $settings['admin_email'] ) && ! empty( $settings['admin_email'] ) ) {
            if ( ! is_email( $settings['admin_email'] ) ) {
                $errors[] = __( 'Invalid admin email address', 'nemtly-booking' );
            }
        }

        // Validate time settings
        if ( isset( $settings['reminder_hours'] ) ) {
            $hours = intval( $settings['reminder_hours'] );
            if ( $hours < 0 || $hours > 168 ) { // Max 1 week
                $errors[] = __( 'Reminder hours must be between 0 and 168', 'nemtly-booking' );
            }
        }

        // Validate Payment Settings
        if ( ! empty( $settings['stripe_publishable_key'] ) ) {
            if ( 0 !== strpos( $settings['stripe_publishable_key'], 'pk_' ) ) {
                $errors[] = __( 'Invalid Stripe Publishable Key. It should start with "pk_"', 'nemtly-booking' );
            }
        }

        if ( ! empty( $settings['stripe_secret_key'] ) ) {
            if ( 0 !== strpos( $settings['stripe_secret_key'], 'sk_' ) && 0 !== strpos( $settings['stripe_secret_key'], 'rk_' ) ) {
                $errors[] = __( 'Invalid Stripe Secret Key. It should start with "sk_" or "rk_"', 'nemtly-booking' );
            }
        }

        if ( ! empty( $settings['stripe_webhook_secret'] ) ) {
            if ( 0 !== strpos( $settings['stripe_webhook_secret'], 'whsec_' ) ) {
                $errors[] = __( 'Invalid Stripe Webhook Secret. It should start with "whsec_"', 'nemtly-booking' );
            }
        }

        if ( ! empty( $settings['stripe_webhook_url'] ) ) {
            if ( false === filter_var( $settings['stripe_webhook_url'], FILTER_VALIDATE_URL ) ) {
                $errors[] = __( 'Invalid Webhook endpoint URL.', 'nemtly-booking' );
            }
        }

        if ( ! empty( $errors ) ) {
            return new \WP_Error( 'validation_failed', implode( '. ', $errors ) );
        }

        return true;
    }

    /**
     * Sanitize settings
     *
     * @since PBOOKING_SINCE
     *
     * @param array $settings Settings to sanitize.
     *
     * @return array Sanitized settings
     */
    private function sanitize_settings( $settings ) {
        $sanitized = [];

        foreach ( $settings as $key => $value ) {
            switch ( $key ) {
                case 'from_name':
                case 'confirmation_subject':
                case 'reminder_subject':
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;

                case 'from_email':
                case 'admin_email':
                    $sanitized[ $key ] = sanitize_email( $value );
                    break;

                case 'confirmation_message':
                case 'reminder_message':
                    $sanitized[ $key ] = wp_kses_post( $value );
                    break;

                case 'email_notifications_enabled':
                case 'allow_guest_booking':
                case 'cancellation_allowed':
                case 'reschedule_allowed':
                case 'reminder_enabled':
                case 'email_attach_ics':
                case 'accept_stripe':
                case 'accept_manual_payment':
                case 'coupons_enabled':
                case 'tax_enabled':
                case 'prices_include_tax':
                case 'deposit_enabled':
                case 'deposit_allow_full':
                case 'deposit_non_refundable':
                case 'invoice_enabled':
                case 'gcal_busy_enabled':
                    $sanitized[ $key ] = (bool) $value;
                    break;

                case 'invoice_business_address':
                case 'invoice_footer':
                    $sanitized[ $key ] = sanitize_textarea_field( $value );
                    break;

                case 'invoice_logo_id':
                    $sanitized[ $key ] = absint( $value );
                    break;

                case 'tax_rate':
                    $sanitized[ $key ] = min( 100.0, max( 0.0, round( (float) $value, 4 ) ) );
                    break;

                case 'deposit_type':
                    $sanitized[ $key ] = 'fixed' === $value ? 'fixed' : 'percentage';
                    break;

                case 'deposit_value':
                    $sanitized[ $key ] = max( 0.0, round( (float) $value, 2 ) );
                    break;

                case 'balance_link_days':
                    $sanitized[ $key ] = min( 365, max( 0, intval( $value ) ) );
                    break;

                case 'refund_policy':
                    $sanitized[ $key ] = in_array( $value, [ 'manual', 'automatic_full', 'no_refund' ], true ) ? $value : 'manual';
                    break;

                case 'manual_payment_label':
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;

                case 'manual_payment_instructions':
                    $sanitized[ $key ] = wp_kses_post( $value );
                    break;

                case 'reminder_hours':
                case 'cancellation_deadline':
                case 'reschedule_deadline':
                case 'dashboard_page_id':
                case 'team_panel_page_id':
                    $sanitized[ $key ] = intval( $value );
                    break;

                case 'reschedule_max':
                    // 0 would leave rescheduling switched on but always blocked.
                    $sanitized[ $key ] = max( 1, intval( $value ) );
                    break;

                case 'stripe_webhook_url':
                    $sanitized[ $key ] = esc_url_raw( $value );
                    break;

                case 'timezone':
                case 'date_format':
                case 'time_format':
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;

                case 'captcha_type':
                    $allowed           = [ 'disabled', 'text', 'turnstile' ];
                    $sanitized[ $key ] = in_array( $value, $allowed, true ) ? $value : 'disabled';
                    break;

                case 'turnstile_site_key':
                case 'turnstile_secret_key':
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;

                case 'approval_required_for':
                    $sanitized[ $key ] = (array) \NemtlyBooking\Models\Event::sanitize_approval_kinds( is_array( $value ) ? $value : [] );
                    break;

                case 'business_hours':
                    $sanitized[ $key ] = is_array( $value ) ? $this->sanitize_business_hours( $value ) : [];
                    break;

                case 'booking_form_fields':
                    $sanitized[ $key ] = ( new Booking_Form_Service() )->sanitize_fields( is_array( $value ) ? $value : [] );
                    break;

                case 'booking_form_builtin':
                    $sanitized[ $key ] = ( new Booking_Form_Service() )->sanitize_builtin( is_array( $value ) ? $value : [] );
                    break;

                default:
                    $sanitized[ $key ] = sanitize_text_field( $value );
                    break;
            }
        }

        return $sanitized;
    }

    /**
     * Get default confirmation email message
     *
     * @since PBOOKING_SINCE
     *
     * @return string Default confirmation message
     */
    private function get_default_confirmation_message() {
        return __(
            'Dear {attendee_name},

Thank you for your booking! Your reservation has been confirmed for the following event:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}
Booking Reference: {booking_uuid}

We look forward to seeing you at the event. If you have any questions, please don\'t hesitate to contact us.

Best regards,
{site_name}

---
This is an automated confirmation email. Please do not reply to this message.',
            'nemtly-booking'
        );
    }

    /**
     * Get default reminder email message
     *
     * @since PBOOKING_SINCE
     *
     * @return string Default reminder message
     */
    private function get_default_reminder_message() {
        return __(
            'Dear {attendee_name},

This is a friendly reminder about your upcoming event:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}
Booking Reference: {booking_uuid}

We look forward to seeing you tomorrow!

Best regards,
{site_name}

---
This is an automated reminder email. Please do not reply to this message.',
            'nemtly-booking'
        );
    }

    /**
     * Sanitize business hours availability structure.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $hours Raw business hours data.
     *
     * @return array Sanitized business hours.
     */
    private function sanitize_business_hours( $hours ) {
        $days      = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
        $sanitized = [];

        foreach ( $days as $day ) {
            $blocks = isset( $hours[ $day ] ) && is_array( $hours[ $day ] ) ? $hours[ $day ] : [];

            $sanitized_blocks = [];
            foreach ( $blocks as $block ) {
                if ( is_array( $block ) && isset( $block['start'], $block['end'] ) ) {
                    $start = sanitize_text_field( $block['start'] );
                    $end   = sanitize_text_field( $block['end'] );
                    if ( preg_match( '/^\d{2}:\d{2}$/', $start ) && preg_match( '/^\d{2}:\d{2}$/', $end ) ) {
                        $sanitized_blocks[] = [
                            'start' => $start,
                            'end'   => $end,
                        ];
                    }
                }
            }

            $sanitized[ $day ] = $sanitized_blocks;
        }

        return $sanitized;
    }
}
