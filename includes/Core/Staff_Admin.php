<?php
/**
 * DESCRIPTION: Admin surfaces for staff — the settings panel on the WordPress user
 * profile screen (saved by the core "Update User" button), and the read-only
 * "My Bookings" page a staff member sees.
 *
 * @package NemtlyBooking\Core
 */

namespace NemtlyBooking\Core;

use NemtlyBooking\Services\Staff_Service;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff Admin class
 *
 * @since PBOOKING_SINCE
 */
class Staff_Admin {

	/**
	 * Hook suffix of the staff bookings page.
	 *
	 * @var string
	 */
	private $bookings_hook = '';

	/**
	 * Staff service.
	 *
	 * @var Staff_Service
	 */
	private $staff_service;

	/**
	 * Wire up the admin hooks.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Staff_Service $staff_service The staff service instance.
	 */
	public function __construct( Staff_Service $staff_service ) {
		$this->staff_service = $staff_service;

		add_action( 'show_user_profile', [ $this, 'render_profile_section' ] );
		add_action( 'edit_user_profile', [ $this, 'render_profile_section' ] );
		add_action( 'personal_options_update', [ $this, 'save_profile_section' ] );
		add_action( 'edit_user_profile_update', [ $this, 'save_profile_section' ] );
		add_action( 'user_profile_update_errors', [ $this, 'report_refused_disable' ], 10, 3 );
		add_action( 'admin_menu', [ $this, 'add_staff_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

	/**
	 * Render the staff settings mount point on a user profile screen.
	 *
	 * Only administrators may change who is bookable, so the panel is hidden
	 * from everyone else — including a staff member viewing their own profile.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_User $user The user being edited.
	 *
	 * @return void
	 */
	public function render_profile_section( $user ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		printf(
			'<h2>%s</h2><div id="nemtly-staff-profile" data-user-id="%d"></div>',
			esc_html__( 'Nemtly Booking', 'nemtly-booking' ),
			(int) $user->ID
		);
	}

	/**
	 * Save the staff settings submitted with the user profile form.
	 *
	 * Core verifies the profile form nonce before firing the update hooks. The
	 * panel only renders its fields once it has loaded, so a panel that failed
	 * to load submits nothing and stored settings are left alone.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id The user being saved.
	 *
	 * @return void
	 */
	public function save_profile_section( $user_id ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Core checks the update-user nonce before this hook fires.
		if ( ! isset( $_POST['nemtly_staff_submitted'] ) ) {
			return;
		}

		if ( ! $this->refused_disable( (int) $user_id ) ) {
			$this->staff_service->set_staff_enabled( (int) $user_id, ! empty( $_POST['nemtly_staff_enabled'] ) );
		}

		$raw          = isset( $_POST['nemtly_staff_availability'] ) ? sanitize_text_field( wp_unslash( $_POST['nemtly_staff_availability'] ) ) : '';
		$availability = json_decode( $raw, true );
		$raw_off      = isset( $_POST['nemtly_staff_time_off'] ) ? sanitize_text_field( wp_unslash( $_POST['nemtly_staff_time_off'] ) ) : '';
		$time_off     = json_decode( $raw_off, true );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( is_array( $availability ) ) {
			$this->staff_service->set_availability( (int) $user_id, $availability );
		}
		if ( is_array( $time_off ) ) {
			$this->staff_service->set_time_off( (int) $user_id, $time_off );
		}
	}

	/**
	 * Show on the profile screen why "Available for bookings" stayed ticked.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param \WP_Error $errors Profile update errors.
	 * @param bool      $update Whether an existing user is being saved.
	 * @param \stdClass $user   The user being saved.
	 *
	 * @return void
	 */
	public function report_refused_disable( $errors, $update, $user ) {
		$refusal = $update ? $this->refused_disable( (int) $user->ID ) : null;
		if ( $refusal ) {
			$errors->add( $refusal->get_error_code(), esc_html( $refusal->get_error_message() ) );
		}
	}

	/**
	 * The reason this profile save may not switch a bookable person off.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id The user being saved.
	 *
	 * @return \WP_Error|null Null when the save doesn't switch them off, or may.
	 */
	private function refused_disable( int $user_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core checks the update-user nonce before saving a profile.
		$unticked = isset( $_POST['nemtly_staff_submitted'] ) && empty( $_POST['nemtly_staff_enabled'] );

		if ( ! $unticked || ! current_user_can( 'manage_options' ) || ! $this->staff_service->is_staff( $user_id ) ) {
			return null;
		}

		return $this->staff_service->upcoming_bookings_error( $user_id );
	}

	/**
	 * Register the staff bookings page.
	 *
	 * Registered against the staff capability, so administrators never see it:
	 * they have the full Bookings screen instead.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public function add_staff_menu() {
		if ( current_user_can( 'manage_options' ) || ! current_user_can( Staff_Service::CAP_VIEW_OWN ) ) {
			return;
		}

		$this->bookings_hook = add_menu_page(
			__( 'My Bookings', 'nemtly-booking' ),
			__( 'My Bookings', 'nemtly-booking' ),
			Staff_Service::CAP_VIEW_OWN,
			'nemtly-staff-bookings',
			[ $this, 'render_bookings_page' ],
			Admin::menu_icon(),
			30
		);
	}

	/**
	 * Render the staff bookings mount point.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public function render_bookings_page() {
		echo '<div class="wrap"><div id="nemtly-staff-dashboard"></div></div>';
	}

	/**
	 * Enqueue the staff scripts on the screens that need them.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $hook Current admin page hook.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( in_array( $hook, [ 'profile.php', 'user-edit.php' ], true ) && current_user_can( 'manage_options' ) ) {
			// Core screen: its own stylesheet, without the Tailwind reset that would restyle core's headings.
			$this->enqueue_app( 'staff-profile-app', 'nemtly-staff-profile', 'staff-profile-app' );
			Help_Videos::enqueue();
			return;
		}

		if ( $this->bookings_hook && $hook === $this->bookings_hook ) {
			$this->enqueue_app( 'staff-dashboard-app', 'nemtly-staff-dashboard', 'events-app' );
		}
	}

	/**
	 * Enqueue one built app bundle and its stylesheet.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $entry      Webpack entry name.
	 * @param string $handle     Script handle.
	 * @param string $stylesheet Built stylesheet name in assets/css/, without extension.
	 *
	 * @return void
	 */
	private function enqueue_app( string $entry, string $handle, string $stylesheet ) {
		$asset_path = NEMTLY_BOOKING_PATH . 'assets/js/' . $entry . '.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset_file = include $asset_path;

		wp_enqueue_script(
			$handle,
			NEMTLY_BOOKING_URL . 'assets/js/' . $entry . '.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		wp_enqueue_style(
			$handle,
			NEMTLY_BOOKING_URL . 'assets/css/' . $stylesheet . '.css',
			[ 'wp-components' ],
			$asset_file['version']
		);
	}
}
