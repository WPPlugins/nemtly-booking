<?php
/**
 * Business Service Provider
 *
 * Registers business logic services in the container
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Providers;

use NemtlyBooking\Core\Service_Provider;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Services\Event_Service;
use NemtlyBooking\Services\Booking_Service;
use NemtlyBooking\Services\Notification_Service;
use NemtlyBooking\Services\Email_Notification_Service;
use NemtlyBooking\Services\Event_Types_Service;
use NemtlyBooking\Services\Settings_Service;

/**
 * Business Service Provider class
 *
 * @since PBUKING_SINCE
 */
class Business_Service_Provider extends Service_Provider {

    /**
     * Register business services
     *
     * @since PBUKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function register( Container $container ) {
        // Event Service
        $container->register(
            'event_service',
            function ( $container ) {
                return new Event_Service(
                    $container->get( 'event_repository' ),
                    $container->get( 'event_manager' )
                );
            }
        );

        // Booking Service
        $container->register(
            'booking_service',
            function ( $container ) {
                return new Booking_Service(
                    $container->get( 'booking_repository' ),
                    $container->get( 'event_repository' ),
                    $container->get( 'event_manager' )
                );
            }
        );

        // Notification Service
        $container->register(
            'notification_service',
            function ( $container ) {
                return new Notification_Service( $container->get( 'event_manager' ) );
            }
        );

        // Email Notification Service
        $container->register(
            'email_notification_service',
            function ( $container ) {
                return new Email_Notification_Service(
                    $container->get( 'event_repository' ),
                    $container->get( 'event_manager' )
                );
            }
        );

        // Event Types Service
        $container->register(
            'event_types_service',
            function () {
                return new Event_Types_Service();
            }
        );

        // Settings Service
        $container->register(
            'settings_service',
            function () {
                return new Settings_Service();
            }
        );

        $this->mark_registered();
    }
}
