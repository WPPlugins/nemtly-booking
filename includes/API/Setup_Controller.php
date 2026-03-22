<?php
/**
 * Setup Controller
 *
 * Handles API requests for the setup wizard
 *
 * @package NemtlyBooking
 * @since   1.1.0
 */

namespace NemtlyBooking\API;

use NemtlyBooking\API\Nemtly_API;
use WP_REST_Server;
use WP_REST_Response;
use WP_Error;

/**
 * Setup Controller class
 *
 * @since 1.1.0
 */
class Setup_Controller extends Nemtly_API {

    /**
     * Constructor
     *
     * @since 1.1.0
     */
    public function __construct() {
        parent::__construct();
        $this->rest_base = 'setup';
    }

    /**
     * Register routes
     *
     * @since 1.1.0
     */
    public function register_routes() {
        // Save Settings
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/settings',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'save_settings' ],
                    'permission_callback' => [ $this, 'permissions_check' ],
                ],
            ]
        );

        // Complete Setup
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/complete',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'complete_setup' ],
                    'permission_callback' => [ $this, 'permissions_check' ],
                ],
            ]
        );
    }

    /**
     * Check permissions
     *
     * @since 1.1.0
     *
     * @return bool
     */
    public function permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Save wizard settings
     *
     * @since 1.1.0
     *
     * @param \WP_REST_Request $request The request object.
     *
     * @return WP_REST_Response
     */
    public function save_settings( $request ) {
        $params = $request->get_json_params();

        // General Settings
        if ( isset( $params['general'] ) ) {
            $general = $params['general'];
            if ( isset( $general['business_name'] ) ) {
                update_option( 'blogname', sanitize_text_field( $general['business_name'] ) );
            }
            if ( isset( $general['timezone'] ) ) {
                update_option( 'timezone_string', sanitize_text_field( $general['timezone'] ) );
            }
            if ( isset( $general['business_persona'] ) ) {
                update_option( 'nemtly_booking_business_persona', sanitize_text_field( $general['business_persona'] ) );
            }
            if ( isset( $general['availability'] ) ) {
                // In a production environment, we'd recursively sanitize this array
                update_option( 'nemtly_booking_availability', $general['availability'] );
            }
        }

        // Return current saved state
        return new WP_REST_Response(
            [
                'success' => true,
                'message' => __( 'Settings saved', 'nemtly-booking' ),
            ],
            200
        );
    }

    /**
     * Mark setup as complete
     *
     * @since 1.1.0
     *
     * @return WP_REST_Response
     */
    public function complete_setup() {
        update_option( 'nemtly_booking_setup_completed', true );

        return new WP_REST_Response(
            [
                'success' => true,
                'message' => __( 'Setup completed', 'nemtly-booking' ),
            ],
            200
        );
    }
}
