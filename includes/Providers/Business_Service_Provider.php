<?php
/**
 * Business Service Provider
 *
 * Registers business logic services in the container
 *
 * @package NemtlyBooking
 * @since   PBOOKING_SINCE
 */

namespace NemtlyBooking\Providers;

use NemtlyBooking\Core\Service_Provider;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Services\Event_Service;
use NemtlyBooking\Services\Booking_Service;
use NemtlyBooking\Services\Attendee_Export_Service;
use NemtlyBooking\Services\Booking_Form_Service;
use NemtlyBooking\Services\Notification_Service;
use NemtlyBooking\Services\Email_Notification_Service;
use NemtlyBooking\Services\Ics_Service;
use NemtlyBooking\Services\Event_Types_Service;
use NemtlyBooking\Services\Settings_Service;
use NemtlyBooking\Services\Slot_Service;
use NemtlyBooking\Services\Staff_Service;
use NemtlyBooking\Services\Coupon_Service;
use NemtlyBooking\Services\Pricing_Service;
use NemtlyBooking\Services\Invoice_Service;
use NemtlyBooking\Services\Meeting_Service;
use NemtlyBooking\Services\Recurrence_Calculator;

/**
 * Business Service Provider class
 *
 * @since PBOOKING_SINCE
 */
class Business_Service_Provider extends Service_Provider {

    /**
     * Register business services
     *
     * @since PBOOKING_SINCE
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
                    $container->get( 'event_manager' ),
                    $container->get( 'staff_service' ),
                    $container->get( 'slot_service' )
                );
            }
        );

        // Attendee Export Service
        $container->register(
            'attendee_export_service',
            function ( $container ) {
                return new Attendee_Export_Service(
                    $container->get( 'booking_repository' ),
                    $container->get( 'payment_repository' )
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

        // Calendar files (.ics) and add-to-calendar links
        $container->register(
            'ics_service',
            function () {
                return new Ics_Service();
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

        // Booking Form Service
        $container->register(
            'booking_form_service',
            function () {
                return new Booking_Form_Service();
            }
        );

        // Recurrence Calculator
        $container->register(
            'recurrence_calculator',
            function () {
                return new Recurrence_Calculator();
            }
        );

        // Staff Service
        $container->register(
            'staff_service',
            function () use ( $container ) {
                return new Staff_Service( $container->get( 'booking_repository' ) );
            }
        );

        // Coupon Service
        $container->register(
            'coupon_service',
            function ( $container ) {
                return new Coupon_Service( $container->get( 'coupon_repository' ) );
            }
        );

        // Pricing Service — price, coupon and tax for a booking.
        $container->register(
            'pricing_service',
            function ( $container ) {
                return new Pricing_Service( $container->get( 'settings_service' ), $container->get( 'coupon_service' ) );
            }
        );

        // Invoice Service — the PDF invoice for a paid booking.
        $container->register(
            'invoice_service',
            function ( $container ) {
                return new Invoice_Service( $container->get( 'settings_service' ), $container->get( 'payment_repository' ), $container->get( 'event_repository' ) );
            }
        );

        // Meeting Service — Meet links per session for online events.
        $container->register(
            'meeting_service',
            function ( $container ) {
                return new Meeting_Service(
                    $container->get( 'booking_repository' ),
                    $container->get( 'event_repository' ),
                    [ new \NemtlyBooking\Integrations\Google\Google_Meet_Provider( new \NemtlyBooking\Integrations\Google\Google_OAuth_Provider() ) ]
                );
            }
        );

        // Slot Service
        $container->register(
            'slot_service',
            function ( $container ) {
                return new Slot_Service(
                    $container->get( 'booking_repository' ),
                    $container->get( 'event_repository' ),
                    $container->get( 'recurrence_calculator' ),
                    $container->get( 'staff_service' )
                );
            }
        );

        $this->mark_registered();
    }

    /**
     * Boot services
     *
     * @since PBOOKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function boot( Container $container ) {
        $this->mark_booted();
    }
}
