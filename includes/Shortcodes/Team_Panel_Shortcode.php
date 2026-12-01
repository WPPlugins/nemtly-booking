<?php
/**
 * DESCRIPTION: The Team panel page for staff and managers: [nemtly_team_panel] shortcode, a full-screen
 * template for the chosen page, sign-in form, and sending team members there instead of wp-admin.
 *
 * @package NemtlyBooking\Shortcodes
 */

namespace NemtlyBooking\Shortcodes;

use NemtlyBooking\Core\Admin;
use NemtlyBooking\Services\Settings_Service;
use NemtlyBooking\Services\Staff_Service;

/**
 * Team Panel Shortcode class
 *
 * @since PBOOKING_SINCE
 */
class Team_Panel_Shortcode {

    /**
     * Settings service.
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Settings_Service $settings_service Settings service.
     */
    public function __construct( Settings_Service $settings_service ) {
        $this->settings_service = $settings_service;

        add_shortcode( 'nemtly_team_panel', [ $this, 'render' ] );
        add_filter( 'template_include', [ $this, 'full_screen_template' ] );
        add_action( 'admin_init', [ $this, 'keep_team_out_of_admin' ] );
        add_filter( 'show_admin_bar', [ $this, 'hide_toolbar' ] );
        add_filter( 'login_redirect', [ $this, 'login_redirect' ], 10, 3 );
        add_filter( 'nemtly_booking_staff_google_return_url', [ $this, 'google_return_url' ] );
    }

    /**
     * The Team panel page's URL, or '' when none is set.
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    public function page_url(): string {
        $page_id = (int) $this->settings_service->get_setting( 'team_panel_page_id', 0 );

        return $page_id && 'publish' === get_post_status( $page_id ) ? (string) get_permalink( $page_id ) : '';
    }

    /**
     * Shortcode: the panel, the sign-in form, or a no-access message.
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    public function render(): string {
        if ( ! is_user_logged_in() ) {
            return $this->sign_in();
        }

        $role = Staff_Service::team_role();
        if ( '' === $role ) {
            return $this->no_access();
        }

        $this->enqueue( $role );

        return '<div id="nemtly-team-panel" class="nemtly-team-root"></div>';
    }

    /**
     * Serve the chosen Team page without the theme's header and footer.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $template Template WordPress picked.
     *
     * @return string
     */
    public function full_screen_template( $template ) {
        $page_id = (int) $this->settings_service->get_setting( 'team_panel_page_id', 0 );
        if ( ! $page_id || ! is_page( $page_id ) ) {
            return $template;
        }
        // Only when the page really holds the panel, so a wrong page choice can't blank a real page.
        $content = (string) get_post_field( 'post_content', $page_id );
        if ( ! has_shortcode( $content, 'nemtly_team_panel' ) && ! has_block( 'nemtly/team-panel', $content ) ) {
            return $template;
        }

        // Before wp_head, so the stylesheet is in the head rather than after the content.
        $this->enqueue_style_only();

        return NEMTLY_BOOKING_PATH . 'templates/team-panel-page.php';
    }

    /**
     * Send staff and managers who don't edit content to the Team page instead of wp-admin.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function keep_team_out_of_admin(): void {
        global $pagenow;
        if ( wp_doing_ajax() || ! $this->panel_only() ) {
            return;
        }
        // Form posts, media uploads from the event editor, and core's own endpoints still work.
        if ( in_array( $pagenow, [ 'admin-post.php', 'async-upload.php', 'admin-ajax.php' ], true ) ) {
            return;
        }

        $url = $this->page_url();
        if ( '' !== $url ) {
            wp_safe_redirect( $url );
            exit;
        }
    }

    /**
     * Hide the WordPress toolbar for team members who work only in the panel.
     *
     * @since PBOOKING_SINCE
     *
     * @param bool $show Whether to show it.
     *
     * @return bool
     */
    public function hide_toolbar( $show ) {
        return $this->panel_only() ? false : $show;
    }

    /**
     * Land team members on the Team page after signing in.
     *
     * @since PBOOKING_SINCE
     *
     * @param string             $redirect_to Where WordPress would go.
     * @param string             $requested   Requested redirect.
     * @param \WP_User|\WP_Error $user        The user signing in.
     *
     * @return string
     */
    public function login_redirect( $redirect_to, $requested, $user ) {
        // People who also write content (authors, editors) keep landing in wp-admin.
        if ( ! $user instanceof \WP_User || user_can( $user, 'edit_posts' ) ) {
            return $redirect_to;
        }
        $team = user_can( $user, Staff_Service::CAP_MANAGE_BOOKINGS ) || user_can( $user, Staff_Service::CAP_VIEW_OWN );
        // Keep a requested front-end page (the Team page itself, a booking page); replace wp-admin.
        if ( $team && ( '' === $requested || false !== strpos( $redirect_to, admin_url() ) ) && '' !== $this->page_url() ) {
            return $this->page_url();
        }

        return $redirect_to;
    }

    /**
     * After a staff member connects Google, come back to the Team page.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $url Default return URL.
     *
     * @return string
     */
    public function google_return_url( $url ) {
        $page = $this->page_url();

        return '' !== $page ? add_query_arg( 'screen', 'account', $page ) : $url;
    }

    /**
     * Whether the current user works only in the Team panel: a team member who can't edit content.
     *
     * Authors and editors who are also staff keep wp-admin and the toolbar.
     *
     * @return bool
     */
    private function panel_only(): bool {
        return '' !== Staff_Service::team_role() && ! current_user_can( 'edit_posts' );
    }

    /**
     * Load the panel app and what it needs to start.
     *
     * @param string $role `manager` or `staff`.
     *
     * @return void
     */
    private function enqueue( string $role ): void {
        $asset_path = NEMTLY_BOOKING_PATH . 'assets/js/team-panel.asset.php';
        if ( ! file_exists( $asset_path ) ) {
            return;
        }
        $asset = include $asset_path;

        if ( 'manager' === $role ) {
            // The reused event editor picks images from the media library.
            wp_enqueue_media();
        }

        wp_enqueue_script( 'nemtly-team-panel', NEMTLY_BOOKING_URL . 'assets/js/team-panel.js', $asset['dependencies'], $asset['version'], true );
        wp_enqueue_style( 'nemtly-team-panel', NEMTLY_BOOKING_URL . 'assets/css/team-panel.css', [ 'wp-components' ], $asset['version'] );
        wp_set_script_translations( 'nemtly-team-panel', 'nemtly-booking', NEMTLY_BOOKING_PATH . 'languages' );

        $user     = wp_get_current_user();
        $settings = get_option( 'nemtly_booking_settings', [] );
        wp_localize_script(
            'nemtly-team-panel',
            'nemtlyTeam',
            [
                'role'            => $role,
                'user'            => [
                    'id'    => $user->ID,
                    'name'  => $user->display_name,
                    'email' => $user->user_email,
                ],
                // Managers can also take bookings; then they get their own Hours too.
                'isStaff'         => '1' === (string) get_user_meta( $user->ID, Staff_Service::META_ENABLED, true ),
                'siteName'        => get_bloginfo( 'name' ),
                'logoutUrl'       => wp_logout_url( $this->page_url() ),
                'currencySymbol'  => get_option( 'nemtly_currency_symbol', '$' ),
                'today'           => current_time( 'Y-m-d' ),
                'googleAvailable' => ! empty( $settings['google_client_id'] ) && ! empty( $settings['google_client_secret'] ),
            ]
        );

        if ( 'manager' === $role ) {
            // EventFormWizard reads window.nemtlyCreateEvent, as on the Events screen.
            wp_localize_script( 'nemtly-team-panel', 'nemtlyCreateEvent', Admin::event_editor_data() );
        }
    }

    /**
     * The sign-in form.
     *
     * @return string
     */
    private function sign_in(): string {
        $this->enqueue_style_only();

        $form = wp_login_form(
            [
                'echo'           => false,
                'redirect'       => get_permalink() ? get_permalink() : home_url( '/' ),
                'label_username' => __( 'Email or username', 'nemtly-booking' ),
                'label_log_in'   => __( 'Sign in', 'nemtly-booking' ),
                'remember'       => true,
            ]
        );

        return sprintf(
            '<div class="nemtly-team-gate"><div class="nemtly-team-gate__box"><p class="nemtly-team-gate__brand">%1$s</p><h1>%2$s</h1>%3$s<p><a href="%4$s">%5$s</a></p></div></div>',
            esc_html( get_bloginfo( 'name' ) ),
            esc_html__( 'Team sign in', 'nemtly-booking' ),
            $form, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's login form markup.
            esc_url( wp_lostpassword_url( get_permalink() ? get_permalink() : '' ) ),
            esc_html__( 'Lost your password?', 'nemtly-booking' )
        );
    }

    /**
     * Shown to a signed-in user without a team role.
     *
     * @return string
     */
    private function no_access(): string {
        $this->enqueue_style_only();
        $user = wp_get_current_user();

        return sprintf(
            '<div class="nemtly-team-gate"><div class="nemtly-team-gate__box"><h1>%1$s</h1><p>%2$s</p><p><a class="nemtly-team-gate__button" href="%3$s">%4$s</a></p></div></div>',
            esc_html__( 'This account can\'t use the Team panel', 'nemtly-booking' ),
            esc_html(
                sprintf(
                    /* translators: %s: email address */
                    __( 'You\'re signed in as %s, which isn\'t on the team. Ask the site administrator to give you a staff or manager role.', 'nemtly-booking' ),
                    $user->user_email
                )
            ),
            esc_url( wp_logout_url( get_permalink() ? get_permalink() : '' ) ),
            esc_html__( 'Sign out', 'nemtly-booking' )
        );
    }

    /**
     * The panel's stylesheet alone, for the sign-in and no-access screens.
     *
     * @return void
     */
    private function enqueue_style_only(): void {
        $asset_path = NEMTLY_BOOKING_PATH . 'assets/js/team-panel.asset.php';
        $version    = file_exists( $asset_path ) ? ( include $asset_path )['version'] : NEMTLY_BOOKING_VERSION;
        wp_enqueue_style( 'nemtly-team-panel', NEMTLY_BOOKING_URL . 'assets/css/team-panel.css', [ 'wp-components' ], $version );
    }
}
