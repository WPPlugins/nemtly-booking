<?php
/**
 * Attendee Cancellation Service
 *
 * Lets an attendee cancel their own booking, subject to the global
 * cancellation settings.
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Exceptions\Nemtly_Booking_Exception;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Repositories\Booking_Repository;

/**
 * Attendee Cancellation Service class
 *
 * @since PBOOKING_SINCE
 */
class Attendee_Cancellation_Service {
    /**
     * Booking repository
     *
     * @var Booking_Repository
     */
    private $booking_repository;

    /**
     * Booking service
     *
     * @var Booking_Service
     */
    private $booking_service;

    /**
     * Settings service
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking_Repository $booking_repository Booking repository.
     * @param Booking_Service    $booking_service    Booking service.
     * @param Settings_Service   $settings_service   Settings service.
     */
    public function __construct( Booking_Repository $booking_repository, Booking_Service $booking_service, Settings_Service $settings_service ) {
        $this->booking_repository = $booking_repository;
        $this->booking_service    = $booking_service;
        $this->settings_service   = $settings_service;
    }

    /**
     * Whether a booking belongs to the given attendee email.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     * @param string  $email   Attendee email from the session.
     *
     * @return bool
     */
    public function is_owner( Booking $booking, $email ) {
        return '' !== $email && strtolower( $booking->get_attendee_email() ) === strtolower( $email );
    }

    /**
     * Get the reason a booking cannot be cancelled by its attendee.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return string|null `already_cancelled`, `not_allowed`, `deadline_passed`, or null when cancellable.
     */
    public function get_block_reason( Booking $booking ) {
        if ( $booking->is_cancelled() ) {
            return 'already_cancelled';
        }
        if ( ! $this->settings_service->get_setting( 'cancellation_allowed' ) ) {
            return 'not_allowed';
        }

        $hours     = (int) $this->settings_service->get_setting( 'cancellation_deadline' );
        $timestamp = $this->get_start_timestamp( $booking );
        if ( null === $timestamp || $timestamp - $hours * 3600 < time() ) {
            return 'deadline_passed';
        }

        return null;
    }

    /**
     * Get the Unix timestamp at which a booking starts.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return int|null Timestamp, or null when the start cannot be read.
     */
    public function get_start_timestamp( Booking $booking ) {
        $start = (string) $booking->get_booking_start();
        // booking_start is stored as a full datetime for slot bookings; date-based bookings have none.
        if ( '' === $start ) {
            $start = $booking->get_booking_date() . ' 00:00:00';
        } elseif ( false === strpos( $start, '-' ) ) {
            $start = $booking->get_booking_date() . ' ' . $start;
        }
        $datetime = date_create( $start, new \DateTimeZone( wp_timezone_string() ) );

        return $datetime ? $datetime->getTimestamp() : null;
    }

    /**
     * Whether the attendee can currently cancel this booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool
     */
    public function can_cancel( Booking $booking ) {
        return null === $this->get_block_reason( $booking );
    }

    /**
     * Cancel a booking on behalf of the attendee who owns it.
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $booking_id Booking ID.
     * @param string $email      Attendee email from the session.
     *
     * @return Booking Cancelled booking.
     * @throws Nemtly_Booking_Exception When the booking is missing, not owned, or not cancellable.
     */
    public function cancel( int $booking_id, $email ): Booking {
        $booking = $this->booking_repository->find( $booking_id );
        if ( ! $booking ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Booking not found', 'nemtly-booking' ), 'booking_not_found', [], 404 );
        }
        if ( ! $this->is_owner( $booking, (string) $email ) ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'You cannot cancel this booking.', 'nemtly-booking' ), 'forbidden', [], 403 );
        }

        $reason = $this->get_block_reason( $booking );
        if ( 'already_cancelled' === $reason ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Booking is already cancelled', 'nemtly-booking' ), 'already_cancelled', [], 409 );
        }
        if ( 'not_allowed' === $reason ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Cancellation is not allowed for bookings.', 'nemtly-booking' ), 'not_allowed', [], 403 );
        }
        if ( 'deadline_passed' === $reason ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'The cancellation deadline has passed.', 'nemtly-booking' ), 'deadline_passed', [], 403 );
        }

        return $this->booking_service->cancel_booking( $booking_id, [ 'actor' => 'customer' ] );
    }
}
