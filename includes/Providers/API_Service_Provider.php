<?php
/**
 * API Service Provider
 *
 * Registers API controllers in the container
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Providers;

use NemtlyBooking\Core\Service_Provider;
use NemtlyBooking\Core\Container;
use NemtlyBooking\API\Events_Controller;
use NemtlyBooking\API\Booking_Controller;
use NemtlyBooking\API\Settings_Controller;
use NemtlyBooking\API\Admin_Controller;

/**
 * API Service Provider class
 *
 * @since PBUKING_SINCE
 */
class API_Service_Provider extends Service_Provider {

    /**
     * Register API controllers
     *
     * @since PBUKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function register( Container $container ) {
        // Events Controller
        $container->register(
            'events_controller',
            function ( $container ) {
                return new Events_Controller( $container );
            }
        );

        // Booking Controller
        $container->register(
            'booking_controller',
            function ( $container ) {
                return new Booking_Controller( $container );
            }
        );

        // Settings Controller
        $container->register(
            'settings_controller',
            function () {
                return new Settings_Controller();
            }
        );

        // Admin Controller
        $container->register(
            'admin_controller',
            function ( $container ) {
                return new Admin_Controller( $container );
            }
        );

        $this->mark_registered();
    }
}
