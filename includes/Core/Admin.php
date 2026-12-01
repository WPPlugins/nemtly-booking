<?php
/**
 * Admin functionality for Nemtly Booking
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Core;

use NemtlyBooking\Modules\Booking\Booking_Module;

/**
 * Admin class
 *
 * Handles WordPress admin functionality including menu creation,
 * page rendering, and script/style enqueuing.
 *
 * @since PBOOKING_SINCE
 */
class Admin {

    /**
     * Booking module instance
     *
     * @var Booking_Module
     */
    private $booking_module;

    /**
     * Initialize admin functionality
     *
     * @since PBOOKING_SINCE
     */
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
        add_action( 'admin_init', [ $this, 'maybe_redirect_to_setup' ] );
        add_action( 'admin_init', [ $this, 'set_setup_page_title' ] );
    }

    /**
     * Set the global $title for the hidden setup wizard page.
     *
     * Hidden pages (registered with an empty parent slug) are not indexed in
     * $menu or $submenu, so WordPress's get_admin_page_title() returns without
     * setting $title. This leaves admin-header.php passing null to strip_tags(),
     * which is deprecated on PHP 8.1+.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function set_setup_page_title() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

        if ( 'nemtly-booking-setup' !== $page ) {
            return;
        }

        global $title;
        $title = __( 'Nemtly Booking Setup', 'nemtly-booking' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Set booking module instance
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking_Module $booking_module The booking module instance.
     */
    public function set_booking_module( Booking_Module $booking_module ) {
        $this->booking_module = $booking_module;
    }

    /**
     * Admin menu icon: the one-colour logo (calendar, N and booked-slot dot).
     *
     * A single even-odd path with no masks, because WordPress's svg-painter
     * recolours every fill attribute to match the admin colour scheme.
     *
     * @since PBOOKING_SINCE
     *
     * @return string Base64 SVG data URI for add_menu_page().
     */
    public static function menu_icon(): string {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M8.55 4.89L8.51 5.08L8.35 5.45L8.13 5.78L7.85 6.06L7.52 6.28L7.15 6.44L6.76 6.51L6.36 6.51L6.17 6.48L5.79 6.37L5.43 6.18L5.13 5.93L4.87 5.62L4.69 5.27L4.57 4.89L4.54 4.69L4.53 3.33L4.22 3.40L3.88 3.53L3.54 3.68L3.23 3.87L2.93 4.09L2.66 4.34L2.41 4.61L2.19 4.91L2.01 5.22L1.85 5.56L1.72 5.90L1.63 6.26L1.58 6.62L1.56 6.99L1.56 14.80L1.58 15.17L1.63 15.54L1.72 15.89L1.85 16.24L2.01 16.57L2.19 16.89L2.41 17.18L2.66 17.46L2.93 17.70L3.23 17.92L3.54 18.11L3.88 18.27L4.22 18.39L4.58 18.48L4.94 18.54L5.31 18.55L14.69 18.55L15.06 18.54L15.42 18.48L15.78 18.39L16.12 18.27L16.46 18.11L16.77 17.92L17.07 17.70L17.34 17.46L17.59 17.18L17.81 16.89L17.99 16.57L18.15 16.24L18.28 15.89L18.37 15.54L18.42 15.17L18.44 14.80L18.44 6.99L18.42 6.62L18.37 6.26L18.28 5.90L18.15 5.56L17.99 5.22L17.81 4.91L17.59 4.61L17.34 4.34L17.07 4.09L16.77 3.87L16.46 3.68L16.12 3.53L15.78 3.40L15.47 3.33L15.47 4.49L15.43 4.89L15.38 5.08L15.23 5.45L15.01 5.78L14.87 5.93L14.57 6.18L14.40 6.28L14.03 6.44L13.64 6.51L13.44 6.52L13.24 6.51L12.85 6.44L12.48 6.28L12.15 6.06L12 5.93L11.75 5.62L11.56 5.27L11.49 5.08L11.42 4.69L11.41 3.24L8.59 3.24L8.59 4.49ZM7.87 15.50L7.84 15.61L7.75 15.83L7.62 16.02L7.46 16.18L7.27 16.31L7.06 16.39L6.95 16.42L6.72 16.45L6.49 16.42L6.38 16.39L6.17 16.31L5.98 16.18L5.81 16.02L5.69 15.83L5.60 15.61L5.57 15.50L5.55 15.27L5.55 8.60L5.60 8.37L5.64 8.26L5.69 8.16L5.81 7.97L5.98 7.81L6.17 7.68L6.38 7.59L6.49 7.56L6.72 7.54L6.95 7.56L7.06 7.59L7.27 7.68L7.46 7.81L12.42 12.76L12.63 12.58L12.83 12.47L12.94 12.43L13.05 12.41L13.28 12.38L13.51 12.41L13.62 12.43L13.73 12.47L13.93 12.58L14.02 12.65L14.19 12.81L14.26 12.90L14.36 13.11L14.43 13.33L14.45 13.55L14.45 15.27L14.43 15.50L14.40 15.61L14.31 15.83L14.19 16.02L14.02 16.18L13.93 16.25L13.73 16.36L13.51 16.42L13.28 16.45L13.05 16.42L12.94 16.39L12.73 16.31L12.63 16.25L12.45 16.10L7.89 11.54L7.89 15.27ZM14.89 9.66L14.80 9.96L14.65 10.25L14.44 10.50L14.19 10.70L13.91 10.85L13.60 10.95L13.28 10.98L12.96 10.95L12.65 10.85L12.37 10.70L12.12 10.50L11.92 10.25L11.77 9.96L11.67 9.66L11.64 9.34L11.67 9.02L11.77 8.71L11.92 8.42L12.12 8.18L12.37 7.97L12.65 7.82L12.96 7.73L13.28 7.70L13.60 7.73L13.91 7.82L14.19 7.97L14.44 8.18L14.65 8.42L14.80 8.71L14.89 9.02L14.92 9.34ZM5.55 4.59L5.59 4.79L5.67 4.97L5.84 5.21L6.08 5.39L6.36 5.49L6.66 5.50L6.86 5.46L7.04 5.39L7.28 5.21L7.46 4.97L7.53 4.79L7.58 4.49L7.57 2.36L7.50 2.07L7.41 1.90L7.28 1.74L7.04 1.57L6.86 1.49L6.66 1.45L6.46 1.45L6.27 1.49L6.08 1.57L5.92 1.68L5.78 1.82L5.67 1.98L5.57 2.26L5.55 2.46ZM12.43 4.59L12.50 4.88L12.65 5.14L12.79 5.28L12.96 5.39L13.24 5.49L13.54 5.50L13.73 5.46L13.92 5.39L14.16 5.21L14.33 4.97L14.41 4.79L14.45 4.49L14.45 2.36L14.38 2.07L14.28 1.90L14.08 1.68L13.92 1.57L13.73 1.49L13.54 1.45L13.34 1.45L13.14 1.49L12.96 1.57L12.79 1.68L12.65 1.82L12.54 1.98L12.47 2.17L12.42 2.46Z"/></svg>';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page() needs a base64 data URI for SVG icons.
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

    /**
     * Add admin menu pages
     *
     * @since PBOOKING_SINCE
     */
    public function add_admin_menu() {
        $menu_slug  = 'nemtly-booking';
        $capability = 'manage_options';

        // Main menu
        add_menu_page(
            __( 'Nemtly Booking', 'nemtly-booking' ),
            __( 'Nemtly Booking', 'nemtly-booking' ),
            $capability,
            $menu_slug,
            [ $this, 'render_main_page' ],
            self::menu_icon(),
            30
        );

        add_submenu_page(
            $menu_slug,
            __( 'Events', 'nemtly-booking' ),
            __( 'Events', 'nemtly-booking' ),
            $capability,
            $menu_slug
        );

        		// Bookings submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Bookings', 'nemtly-booking' ),
			__( 'Bookings', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-bookings',
			[ $this, 'render_bookings_page' ]
		);

		// Calendar submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Calendar', 'nemtly-booking' ),
			__( 'Calendar', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-calendar',
			[ $this, 'render_calendar_page' ]
		);

		// Payments submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Payments', 'nemtly-booking' ),
			__( 'Payments', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-payments',
			[ $this, 'render_payments_page' ]
		);

		// Coupons submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Coupons', 'nemtly-booking' ),
			__( 'Coupons', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-coupons',
			[ $this, 'render_coupons_page' ]
		);

		// Categories & Tags submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Categories & Tags', 'nemtly-booking' ),
			__( 'Categories & Tags', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-taxonomies',
			[ $this, 'render_taxonomies_page' ]
		);

		// Settings submenu
		add_submenu_page(
			'nemtly-booking',
			__( 'Settings', 'nemtly-booking' ),
			__( 'Settings', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-settings',
			[ $this, 'render_settings_page' ]
		);

		// Setup wizard — hidden page (no menu entry, but accessible via URL).
		// Empty parent slug keeps the page off the sidebar without passing null
		// (which is deprecated on PHP 8.1+ inside WP core).
		add_submenu_page(
			'',
			__( 'Nemtly Booking Setup', 'nemtly-booking' ),
			__( 'Setup', 'nemtly-booking' ),
			'manage_options',
			'nemtly-booking-setup',
			[ $this, 'render_setup_page' ]
		);
    }

    /**
     * Redirect to the setup wizard once after activation.
     *
     * Consumes the one-shot transient set during plugin activation. Skipped on
     * AJAX, bulk-activation, and for users without manage_options. The wizard
     * itself remains accessible at any time afterwards via its URL.
     *
     * @since PBOOKING_SINCE
     */
    public function maybe_redirect_to_setup() {
        if ( ! get_transient( 'nemtly_booking_activation_redirect' ) ) {
            return;
        }

        delete_transient( 'nemtly_booking_activation_redirect' );

        if ( wp_doing_ajax() || isset( $_GET['activate-multi'] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=nemtly-booking-setup' ) );
        exit;
    }

    /**
     * Enqueue admin scripts and styles
     *
     * @since PBOOKING_SINCE
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_admin_scripts( $hook ) {
        // Only enqueue on our plugin pages
        if ( ! $this->is_nemtly_booking_page( $hook ) ) {
            return;
        }
        // Get the current screen
        $screen = get_current_screen();
        if ( ! $screen ) {
            return;
        }

        // "Watch how" links on every Nemtly screen.
        Help_Videos::enqueue();

        // Enqueue events app scripts on event-related pages
        if ( strpos( $hook, 'new-event' ) !== false ||
            ( strpos( $hook, 'nemtly-booking' ) !== false && ! strpos( $hook, 'bookings' ) && ! strpos( $hook, 'settings' ) && ! strpos( $hook, 'stats' ) && ! strpos( $hook, 'setup' ) && ! strpos( $hook, 'calendar' ) ) ) {
            $this->enqueue_events_app_scripts();
        }

        // Enqueue setup wizard scripts on the setup page
        if ( strpos( $hook, 'nemtly-booking-setup' ) !== false ) {
            $this->enqueue_setup_wizard_scripts();
        }

        		// Enqueue booking admin scripts on booking-related pages
		if ( strpos( $hook, 'nemtly-booking-bookings' ) !== false || strpos( $hook, 'nemtly-booking-stats' ) !== false ) {
			if ( $this->booking_module ) {
				$this->booking_module->enqueue_admin_assets( $hook );
			}
		}

		// Enqueue calendar app scripts on the calendar page
		if ( strpos( $hook, 'nemtly-booking-calendar' ) !== false ) {
			$this->enqueue_calendar_app_scripts();
		}

		// Enqueue payments app scripts on payments page
		if ( strpos( $hook, 'nemtly-booking-payments' ) !== false ) {
			$this->enqueue_payments_app_scripts();
		}

		// Enqueue coupons app scripts on the coupons page
		if ( strpos( $hook, 'nemtly-booking-coupons' ) !== false ) {
			$this->enqueue_coupons_app_scripts();
		}

		// Enqueue taxonomies app scripts on categories & tags page
		if ( strpos( $hook, 'nemtly-booking-taxonomies' ) !== false ) {
			$this->enqueue_taxonomies_app_scripts();
		}

		// Enqueue settings app scripts on settings page
		if ( strpos( $hook, 'nemtly-booking-settings' ) !== false ) {
			$this->enqueue_settings_app_scripts();
		}
    }

    /**
     * Check if current page is a Pulse Booking admin page
     *
     * @since PBOOKING_SINCE
     *
     * @param string $hook The current admin page hook.
     *
     * @return bool True if it's a Pulse Booking page, false otherwise.
     */
    private function is_nemtly_booking_page( $hook ) {
        return strpos( $hook, 'nemtly' ) !== false;
    }

    /**
     * Enqueue events app React scripts and styles (handles both list and create/edit)
     *
     * @since PBOOKING_SINCE
     */
    private function enqueue_events_app_scripts() {
        wp_enqueue_media();

        $asset_file = include NEMTLY_BOOKING_PATH . 'assets/js/events-app.asset.php';
        wp_enqueue_script(
            'nemtly-events-app',
            NEMTLY_BOOKING_URL . 'assets/js/events-app.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );
        wp_enqueue_style(
            'nemtly-events-app',
            NEMTLY_BOOKING_URL . 'assets/css/events-app.css',
            [ 'wp-components' ],
            $asset_file['version']
        );
        wp_localize_script( 'nemtly-events-app', 'nemtlyCreateEvent', self::event_editor_data() );
    }

    /**
     * What the event editor (EventFormWizard) reads from window.nemtlyCreateEvent.
     *
     * Shared by the Events screen and the Team panel, which reuses the editor.
     *
     * @since PBOOKING_SINCE
     *
     * @return array
     */
    public static function event_editor_data(): array {
        $business_hours_default = [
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
        ];
        $plugin_settings        = get_option( 'nemtly_booking_settings', [] );

        return [
            'version'             => NEMTLY_BOOKING_VERSION,
            'restUrl'             => rest_url( 'nemtly-booking/v1' ),
            'nonce'               => wp_create_nonce( 'wp_rest' ),
            'pluginUrl'           => NEMTLY_BOOKING_URL,
            'adminUrl'            => admin_url(),
            'siteTimezone'        => wp_timezone_string(),
            'timezones'           => \DateTimeZone::listIdentifiers( \DateTimeZone::ALL ),
            'templates'           => \NemtlyBooking\Core\Event_Templates::get_all(),
            'businessHours'       => $plugin_settings['business_hours'] ?? $business_hours_default,
            'currencySymbol'      => get_option( 'nemtly_currency_symbol', '$' ),
            // Seeds an event's own question list when its override is switched on.
            'formFields'          => $plugin_settings['booking_form_fields'] ?? [],
            // Shown as "Use site default (…)" on the event's Approval choice.
            'approvalRequiredFor' => (array) \NemtlyBooking\Models\Event::sanitize_approval_kinds( (array) ( $plugin_settings['approval_required_for'] ?? [] ) ),
            // Whether booking questions may carry conditional logic (Pro, filterable).
            'conditionalLogic'    => ( new \NemtlyBooking\Services\Booking_Form_Service() )->conditional_logic_enabled(),
            'strings'             => [
                'confirmDelete' => __( 'Are you sure you want to delete this event?', 'nemtly-booking' ),
                'deleteError'   => __( 'Failed to delete event', 'nemtly-booking' ),
                'loadError'     => __( 'Failed to load events', 'nemtly-booking' ),
                'saveError'     => __( 'Failed to save event', 'nemtly-booking' ),
                'createError'   => __( 'Failed to create event', 'nemtly-booking' ),
                'validateError' => __( 'Please fill in all required fields', 'nemtly-booking' ),
            ],
        ];
    }

    /**
     * Render the Event List page
     *
     * @since PBOOKING_SINCE
     */
    public function render_event_list_page() {
        ?>
        <div id="nemtly-booking-create-event-app" style="margin-left: -20px;"></div>
        <?php
    }

    	/**
         * Render the Bookings page - delegate to Booking_Module
         *
         * @since PBOOKING_SINCE
         */
	public function render_bookings_page() {
		if ( $this->booking_module ) {
			$this->booking_module->render_bookings_page();
		} else {
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Bookings', 'nemtly-booking' ); ?></h1>
				<p><?php esc_html_e( 'Booking module not available.', 'nemtly-booking' ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * Render the Calendar page
	 *
	 * @since PBOOKING_SINCE
	 */
	public function render_calendar_page() {
		?>
		<div id="nemtly-admin-calendar-root" class="wrap nb-event-calendar"></div>
		<?php
	}

	/**
	 * Enqueue admin calendar React scripts and styles
	 *
	 * @since PBOOKING_SINCE
	 */
	private function enqueue_calendar_app_scripts() {
		$asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/admin-calendar.asset.php';

		wp_enqueue_script(
			'nemtly-admin-calendar',
			NEMTLY_BOOKING_URL . 'assets/js/admin-calendar.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		wp_enqueue_style(
			'nemtly-admin-calendar',
			NEMTLY_BOOKING_URL . 'assets/css/admin-calendar.css',
			[ 'wp-components' ],
			$asset_file['version']
		);

		// The shared calendar views read their display options from this global.
		wp_localize_script(
			'nemtly-admin-calendar',
			'nemtlyCalendar',
			[
				'defaultView'     => 'month',
				'availableViews'  => [ 'month', 'week', 'day', 'list' ],
				'firstDayOfWeek'  => (int) get_option( 'start_of_week', 0 ),
				'eventsPerCell'   => 3,
				'showEventTime'   => true,
				'showBookingBtn'  => false,
				'colorBy'         => 'none',
				'siteTimezone'    => wp_timezone_string(),
				// Value => label maps for the filters and status badges.
				'eventTypes'      => [
					\NemtlyBooking\Core\Status::EVENT_TYPE_ONE_ON_ONE => __( 'One-on-one', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::EVENT_TYPE_GROUP      => __( 'Group', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::EVENT_TYPE_EVENT      => __( 'Event', 'nemtly-booking' ),
				],
				'bookingStatuses' => [
					\NemtlyBooking\Core\Status::BOOKING_PENDING    => __( 'Pending', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::BOOKING_CONFIRMED  => __( 'Confirmed', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::BOOKING_CANCELLED  => __( 'Cancelled', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::BOOKING_REJECTED   => __( 'Rejected', 'nemtly-booking' ),
					\NemtlyBooking\Core\Status::BOOKING_WAITLISTED => __( 'Waitlisted', 'nemtly-booking' ),
				],
				'strings'         => [
					'today'       => __( 'Today', 'nemtly-booking' ),
					'month'       => __( 'Month', 'nemtly-booking' ),
					'week'        => __( 'Week', 'nemtly-booking' ),
					'day'         => __( 'Day', 'nemtly-booking' ),
					'list'        => __( 'List', 'nemtly-booking' ),
					'viewDetails' => __( 'Open in editor', 'nemtly-booking' ),
					'noEvents'    => __( 'Nothing scheduled in this period.', 'nemtly-booking' ),
					'error'       => __( 'Could not load the calendar. Please try again.', 'nemtly-booking' ),
					'retry'       => __( 'Retry', 'nemtly-booking' ),
				],
			]
		);
	}

	/**
	 * Render the Payments page
	 *
	 * @since PBOOKING_SINCE
	 */
	public function render_payments_page() {
		?>
        <div id="nemtly-payments-root" style="margin-left: -20px;"></div>
		<?php
	}
    /**
     * Render the Statistics page - delegate to Booking_Module
     *
     * @since PBOOKING_SINCE
     */
    public function render_statistics_page() {
        if ( $this->booking_module ) {
            $this->booking_module->render_statistics_page();
        } else {
            ?>
            <div class="wrap">
                <h1><?php esc_html_e( 'Booking Statistics', 'nemtly-booking' ); ?></h1>
                <p><?php esc_html_e( 'Booking module not available.', 'nemtly-booking' ); ?></p>
            </div>
            <?php
        }
    }

    	/**
         * Enqueue payments app React scripts and styles
         *
         * @since PBOOKING_SINCE
         */
	private function enqueue_payments_app_scripts() {
		$asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/admin-payments.asset.php';

		wp_enqueue_script(
			'nemtly-payments-app',
			NEMTLY_BOOKING_URL . 'assets/js/admin-payments.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		wp_enqueue_style(
			'nemtly-payments-app',
			NEMTLY_BOOKING_URL . 'assets/css/admin-payments-app.css',
			[ 'wp-components' ],
			$asset_file['version']
		);

		// Localize script with REST API data
		wp_localize_script(
			'nemtly-payments-app',
			'nemtlyPayments',
			[
				'version'        => NEMTLY_BOOKING_VERSION,
				'restUrl'        => rest_url( 'nemtly-booking/v1' ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'pluginUrl'      => NEMTLY_BOOKING_URL,
				'currencySymbol' => get_option( 'nemtly_currency_symbol', '$' ),
				'strings'        => [
					'loadError' => __( 'Failed to load payments', 'nemtly-booking' ),
				],
			]
		);
	}

	/**
	 * Enqueue settings app React scripts and styles
	 *
	 * @since PBOOKING_SINCE
	 */
	private function enqueue_settings_app_scripts() {
        $asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/settings-app.asset.php';
        // Media library for the invoice logo picker.
        wp_enqueue_media();

        wp_enqueue_script(
            'nemtly-settings-app',
            NEMTLY_BOOKING_URL . 'assets/js/settings-app.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );

        wp_enqueue_style(
            'nemtly-settings-app-css',
            NEMTLY_BOOKING_URL . 'assets/css/settings-app-css.css',
            [ 'wp-components' ],
            $asset_file['version']
        );

        // Localize script with REST API data
        wp_localize_script(
            'nemtly-settings-app',
            'nemtlySettings',
            [
                'conditionalLogic' => ( new \NemtlyBooking\Services\Booking_Form_Service() )->conditional_logic_enabled(),
                'version'   => NEMTLY_BOOKING_VERSION,
                'restUrl'   => rest_url( 'nemtly-booking/v1' ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'pluginUrl' => NEMTLY_BOOKING_URL,
                'strings'   => [
                    'saveError'   => __( 'Failed to save settings', 'nemtly-booking' ),
                    'loadError'   => __( 'Failed to load settings', 'nemtly-booking' ),
                    'deleteError' => __( 'Failed to delete template', 'nemtly-booking' ),
                    'createError' => __( 'Failed to create template', 'nemtly-booking' ),
                ],
            ]
        );
    }

    /**
     * Render the Categories & Tags page
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function render_taxonomies_page() {
        ?>
        <div id="nemtly-booking-taxonomies-app" style="margin-left: -20px;"></div>
        <?php
    }

    /**
     * Render the Coupons page
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function render_coupons_page() {
        ?>
        <div id="nemtly-booking-coupons-app"></div>
        <?php
    }

    /**
     * Enqueue the Coupons app script and styles
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    private function enqueue_coupons_app_scripts() {
        $asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/coupons-app.asset.php';

        wp_enqueue_script(
            'nemtly-coupons-app',
            NEMTLY_BOOKING_URL . 'assets/js/coupons-app.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );

        wp_enqueue_style(
            'nemtly-coupons-app',
            NEMTLY_BOOKING_URL . 'assets/css/coupons-app.css',
            [ 'wp-components' ],
            $asset_file['version']
        );

        $settings = new \NemtlyBooking\Services\Settings_Service();

        wp_localize_script(
            'nemtly-coupons-app',
            'nemtlyCoupons',
            [
                'version'        => NEMTLY_BOOKING_VERSION,
                'couponsEnabled' => (bool) $settings->get_setting( 'coupons_enabled', false ),
                'currencySymbol' => $settings->get_currency_symbol(),
            ]
        );

        wp_set_script_translations( 'nemtly-coupons-app', 'nemtly-booking', NEMTLY_BOOKING_DIR . 'languages' );
    }

    /**
     * Enqueue taxonomies app React scripts and styles
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    private function enqueue_taxonomies_app_scripts() {
        $asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/taxonomies-app.asset.php';

        wp_enqueue_script(
            'nemtly-taxonomies-app',
            NEMTLY_BOOKING_URL . 'assets/js/taxonomies-app.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );

        wp_enqueue_style(
            'nemtly-taxonomies-app',
            NEMTLY_BOOKING_URL . 'assets/css/taxonomies-app.css',
            [ 'wp-components' ],
            $asset_file['version']
        );

        wp_localize_script(
            'nemtly-taxonomies-app',
            'nemtlyTaxonomies',
            [
                'version'   => NEMTLY_BOOKING_VERSION,
                'restUrl'   => rest_url( 'wp/v2' ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'pluginUrl' => NEMTLY_BOOKING_URL,
                'strings'   => [
                    'loadError'     => __( 'Failed to load terms', 'nemtly-booking' ),
                    'saveError'     => __( 'Failed to save term', 'nemtly-booking' ),
                    'deleteError'   => __( 'Failed to delete term', 'nemtly-booking' ),
                    'confirmDelete' => __( 'Are you sure you want to delete this term?', 'nemtly-booking' ),
                ],
            ]
        );
    }

    /**
     * Render the Settings page
     *
     * @since PBOOKING_SINCE
     */
    public function render_settings_page() {
        ?>
        <div id="nemtly-booking-settings-app" style="margin-left: -20px;"></div>
        <?php
    }

    /**
     * Enqueue setup wizard React scripts and styles
     *
     * @since PBOOKING_SINCE
     */
    private function enqueue_setup_wizard_scripts() {
        $asset_file = include NEMTLY_BOOKING_DIR . 'assets/js/setup-wizard-app.asset.php';

        wp_enqueue_script(
            'nemtly-setup-wizard-app',
            NEMTLY_BOOKING_URL . 'assets/js/setup-wizard-app.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );

        wp_enqueue_style(
            'nemtly-setup-wizard-css',
            NEMTLY_BOOKING_URL . 'assets/css/setup-wizard-app.css', // This will be generated by MiniCssExtractPlugin
            [ 'wp-components' ],
            $asset_file['version']
        );

        // Localize script
        wp_localize_script(
            'nemtly-setup-wizard-app',
            'nemtlyBookingSetup',
            [
                'restUrl'   => rest_url( 'nemtly-booking/v1' ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'pluginUrl' => NEMTLY_BOOKING_URL,
                'adminUrl'  => admin_url(),
                'siteUrl'   => home_url(),
            ]
        );

        wp_set_script_translations(
            'nemtly-setup-wizard-app',
            'nemtly-booking',
            NEMTLY_BOOKING_DIR . 'languages'
        );
    }

    /**
     * Render the Setup Wizard page
     *
     * @since PBOOKING_SINCE
     */
    public function render_setup_page() {
        ?>
        <style>
            /* Hide WP admin chrome — wizard owns the full viewport. */
            #wpcontent,
            #wpfooter { margin-left: 0 !important; padding-left: 0 !important; }
            #adminmenuwrap,
            #adminmenuback,
            #wpadminbar { display: none !important; }
            html.wp-toolbar { padding-top: 0 !important; }
            #wpwrap, #wpbody, #wpbody-content { min-height: 100vh; padding: 0 !important; }

        </style>
        <div id="nemtly-booking-setup-wizard"></div>
        <?php
    }

    /**
     * Render the main admin page
     *
     * @since PBOOKING_SINCE
     */
    public function render_main_page() {
        // Show the events list page directly
        $this->render_events_page();
    }

    /**
     * Render the Events page
     *
     * @since PBOOKING_SINCE
     */
    public function render_events_page() {
        ?>
        <div id="nemtly-booking-create-event-app" style="margin-left: -20px;"></div>
        <?php
    }
}
