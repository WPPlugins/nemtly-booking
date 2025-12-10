<?php
/**
 * Core Service Provider
 *
 * Registers core services in the container
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Providers;

use NemtlyBooking\Core\Service_Provider;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Core\Event_Manager;
use NemtlyBooking\Core\Shortcodes;

/**
 * Core Service Provider class
 *
 * @since PBUKING_SINCE
 */
class Core_Service_Provider extends Service_Provider {

    /**
     * Register core services
     *
     * @since PBUKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function register( Container $container ) {
        // Event Manager (singleton)
        $container->register(
            'event_manager',
            function () {
                static $instance = null;
                if ( null === $instance ) {
                    $instance = new Event_Manager();
                }
                return $instance;
            }
        );

        // Shortcodes
        $container->register(
            'shortcodes',
            function () {
                return new Shortcodes();
            }
        );

        $this->mark_registered();
    }
}
