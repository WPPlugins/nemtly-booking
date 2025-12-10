<?php
/**
 * Booking service
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Event_Manager;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;

class Booking_Service {
    /**
     * Booking repository
     *
     * @var Booking_Repository
     */
    private $booking_repository;

    /**
     * Event repository
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Event manager
     *
     * @var Event_Manager
     */
    private $event_manager;

    /**
     * Constructor
     *
     * @param Booking_Repository $booking_repository The booking repository instance.
     * @param Event_Repository   $event_repository   The event repository instance.
     * @param Event_Manager      $event_manager      The event manager instance.
     */
    public function __construct( Booking_Repository $booking_repository, Event_Repository $event_repository, Event_Manager $event_manager ) {
        $this->booking_repository = $booking_repository;
        $this->event_repository   = $event_repository;
        $this->event_manager      = $event_manager;
    }

    /**
     * Create a new booking
     *
     * @param array $data Booking data.
     *
     * @return Booking
     * @throws \Exception When booking creation fails.
     */
    public function create_booking( $data ) {
        // Validate booking data
        $this->validate_booking_data( $data );

        // Check event exists and is bookable
        $event = $this->event_repository->find( $data['event_id'] );
        if ( ! $event ) {
            throw new \Exception( esc_html__( 'Event not found', 'nemtly-booking' ) );
        }

        // Check availability
        if ( ! $this->check_availability( $data['event_id'], $data['booking_date'] ?? null ) ) {
            throw new \Exception( esc_html__( 'Event is fully booked', 'nemtly-booking' ) );
        }

        // Check booking cutoff time
        if ( ! $this->is_booking_allowed( $event, $data['booking_date'] ?? null ) ) {
            throw new \Exception( esc_html__( 'Booking deadline has passed', 'nemtly-booking' ) );
        }

        // Create booking object
        $booking = new Booking(
            [
                'event_id'       => (int) $data['event_id'],
                'user_id'        => empty( $data['user_id'] ) ? get_current_user_id() : null,
                'attendee_name'  => sanitize_text_field( $data['attendee_name'] ),
                'attendee_email' => sanitize_email( $data['attendee_email'] ),
                'attendee_phone' => ! empty( $data['attendee_phone'] ) ? sanitize_text_field( $data['attendee_phone'] ) : null,
                'booking_date'   => sanitize_text_field( $data['booking_date'] ?? $event->get_date() ),
                'booking_start'  => $data['booking_start'] ?? null,
                'booking_end'    => $data['booking_end'] ?? null,
                'booking_meta'   => $data['booking_meta'] ?? [],
                'booking_status' => 'pending',
            ]
        );

        // Dispatch before create booking event
        $this->event_manager->dispatch( 'booking.before_create', $booking->to_array() );

        // Save booking
        $saved_booking = $this->booking_repository->create( $booking );
        if ( ! $saved_booking ) {
            throw new \Exception( esc_html__( 'Failed to create booking', 'nemtly-booking' ) );
        }

        // Dispatch after create booking event
        $this->event_manager->dispatch( 'booking.created', $saved_booking->to_array() );

        // Also trigger WordPress action for Email_Notification_Service
        do_action( 'nemtly_booking_event_booking_created', $saved_booking->to_array() );

        return $saved_booking;
    }

    /**
     * Update a booking
     *
     * @param int   $id   Booking ID.
     * @param array $data Booking data.
     *
     * @return Booking
     * @throws \Exception When booking update fails.
     */
    public function update_booking( $id, $data ) {
        // Find existing booking
        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        // Validate booking data (partial validation for updates)
        $this->validate_booking_data( $data, true );

        // Update booking properties
        if ( isset( $data['attendee_name'] ) ) {
            $booking->set_attendee_name( $data['attendee_name'] );
        }
        if ( isset( $data['attendee_email'] ) ) {
            $booking->set_attendee_email( $data['attendee_email'] );
        }
        if ( isset( $data['attendee_phone'] ) ) {
            $booking->set_attendee_phone( $data['attendee_phone'] );
        }
        if ( isset( $data['booking_status'] ) ) {
            $booking->set_booking_status( $data['booking_status'] );
        }
        if ( isset( $data['booking_meta'] ) ) {
            $booking->set_booking_meta( $data['booking_meta'] );
        }

        // Dispatch before update booking event
        $this->event_manager->dispatch( 'booking.before_update', $booking->to_array() );

        // Save booking
        $updated_booking = $this->booking_repository->update( $booking );
        if ( ! $updated_booking ) {
            throw new \Exception( esc_html__( 'Failed to update booking', 'nemtly-booking' ) );
        }

        // Dispatch after update booking event
        $this->event_manager->dispatch( 'booking.updated', $updated_booking->to_array() );

        // Also trigger WordPress action for Email_Notification_Service
        do_action( 'nemtly_booking_event_booking_updated', $updated_booking->to_array() );

        return $updated_booking;
    }

    /**
     * Cancel a booking
     *
     * @param int $id Booking ID.
     *
     * @return Booking
     * @throws \Exception When booking cancellation fails.
     */
    public function cancel_booking( $id ) {
        // Find existing booking
        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        if ( $booking->is_cancelled() ) {
            throw new \Exception( esc_html__( 'Booking is already cancelled', 'nemtly-booking' ) );
        }

        // Update status to cancelled
        $booking->set_booking_status( 'cancelled' );

        // Dispatch before cancel booking event
        $this->event_manager->dispatch( 'booking.before_cancel', $booking->to_array() );

        // Save booking
        $cancelled_booking = $this->booking_repository->update( $booking );
        if ( ! $cancelled_booking ) {
            throw new \Exception( esc_html__( 'Failed to cancel booking', 'nemtly-booking' ) );
        }

        // Dispatch after cancel booking event
        $this->event_manager->dispatch( 'booking.cancelled', $cancelled_booking->to_array() );

        // Also trigger WordPress action for Email_Notification_Service
        do_action( 'nemtly_booking_event_booking_cancelled', $cancelled_booking->to_array() );

        return $cancelled_booking;
    }

    /**
     * Confirm a booking
     *
     * @param int $id Booking ID.
     *
     * @return Booking
     * @throws \Exception When booking confirmation fails.
     */
    public function confirm_booking( $id ) {
        // Find existing booking
        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        if ( $booking->is_confirmed() ) {
            throw new \Exception( esc_html__( 'Booking is already confirmed', 'nemtly-booking' ) );
        }

        // Update status to confirmed
        $booking->set_booking_status( 'confirmed' );

        // Dispatch before confirm booking event
        $this->event_manager->dispatch( 'booking.before_confirm', $booking->to_array() );

        // Save booking
        $confirmed_booking = $this->booking_repository->update( $booking );
        if ( ! $confirmed_booking ) {
            throw new \Exception( esc_html__( 'Failed to confirm booking', 'nemtly-booking' ) );
        }

        // Dispatch after confirm booking event
        $this->event_manager->dispatch( 'booking.confirmed', $confirmed_booking->to_array() );

        return $confirmed_booking;
    }

    /**
     * Delete a booking
     *
     * @param int $id Booking ID.
     *
     * @return bool
     * @throws \Exception When booking deletion fails.
     */
    public function delete_booking( $id ) {
        // Find existing booking
        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        // Dispatch before delete booking event
        $this->event_manager->dispatch( 'booking.before_delete', $booking->to_array() );

        // Delete booking
        $result = $this->booking_repository->delete( $id );
        if ( ! $result ) {
            throw new \Exception( esc_html__( 'Failed to delete booking', 'nemtly-booking' ) );
        }

        // Dispatch after delete booking event
        $this->event_manager->dispatch( 'booking.deleted', $booking->to_array() );

        return true;
    }

    /**
     * Get booking by ID
     *
     * @param int $id Booking ID.
     *
     * @return Booking|null
     */
    public function get_booking( $id ) {
        return $this->booking_repository->find( $id );
    }

    /**
     * Get booking by UUID
     *
     * @param string $uuid Booking UUID.
     *
     * @return Booking|null
     */
    public function get_booking_by_uuid( $uuid ) {
        return $this->booking_repository->find_by_uuid( $uuid );
    }

    /**
     * Get all bookings
     *
     * @param array $args Query arguments.
     *
     * @return Booking[]
     */
    public function get_bookings( $args = [] ) {
        return $this->booking_repository->find_all( $args );
    }

    /**
     * Get bookings for event
     *
     * @param int $event_id Event ID.
     *
     * @return Booking[]
     */
    public function get_bookings_for_event( $event_id ) {
        return $this->booking_repository->find_by_event_id( $event_id );
    }

    /**
     * Get bookings for user
     *
     * @param int $user_id User ID.
     *
     * @return Booking[]
     */
    public function get_bookings_for_user( $user_id ) {
        return $this->booking_repository->find_by_user_id( $user_id );
    }

    /**
     * Check availability for event
     *
     * @param int         $event_id     Event ID.
     * @param string|null $booking_date Specific booking date (for recurring events).
     *
     * @return bool
     */
    public function check_availability( $event_id, $booking_date = null ) {
        $event = $this->event_repository->find( $event_id );
        if ( ! $event ) {
            return false;
        }

        $max_attendees = $event->get_max_attendees();

        if ( 0 === $max_attendees ) {
            return true; // Unlimited capacity
        }

        // For recurring events, check availability for specific date
        if ( null !== $booking_date ) {
            $current_bookings = $this->booking_repository->count_bookings_for_event( $event_id, $booking_date );
        } else {
            $current_bookings = $this->booking_repository->count_bookings_for_event( $event_id );
        }

        return $current_bookings < $max_attendees;
    }

    /**
     * Check if booking is allowed (considering cutoff time)
     *
     * @param Event       $event        Event object.
     * @param string|null $booking_date Specific booking date.
     *
     * @return bool
     */
    private function is_booking_allowed( Event $event, $booking_date = null ) {
        $event_date = $booking_date ?? $event->get_date();
        $event_time = $event->get_time();

        if ( empty( $event_date ) || empty( $event_time ) ) {
            return false;
        }

        $event_datetime = new \DateTime( $event_date . ' ' . $event_time );
        $now            = new \DateTime();

        // Check if event is in the past
        if ( $event_datetime <= $now ) {
            return false;
        }

        // TODO: Implement booking cutoff logic based on event meta
        // For now, allow booking until the event starts

        return true;
    }

    /**
     * Validate booking data
     *
     * @param array $data      Booking data.
     * @param bool  $is_update Whether this is an update operation.
     *
     * @throws \Exception When validation fails.
     */
    private function validate_booking_data( $data, $is_update = false ) {
        $errors = [];

        // Required fields for create
        if ( ! $is_update ) {
            if ( empty( $data['event_id'] ) ) {
                $errors[] = __( 'Event ID is required', 'nemtly-booking' );
            }

            if ( empty( $data['attendee_name'] ) ) {
                $errors[] = __( 'Attendee name is required', 'nemtly-booking' );
            }

            if ( empty( $data['attendee_email'] ) ) {
                $errors[] = __( 'Attendee email is required', 'nemtly-booking' );
            }
        }

        // Email validation
        if ( ! empty( $data['attendee_email'] ) && ! is_email( $data['attendee_email'] ) ) {
            $errors[] = __( 'Invalid email address', 'nemtly-booking' );
        }

        // Status validation
        if ( isset( $data['booking_status'] ) ) {
            $allowed_statuses = [ 'pending', 'confirmed', 'cancelled', 'rejected' ];
            if ( ! in_array( $data['booking_status'], $allowed_statuses, true ) ) {
                $errors[] = __( 'Invalid booking status', 'nemtly-booking' );
            }
        }

        // Date validation
        if ( isset( $data['booking_date'] ) && ! $this->is_valid_date( $data['booking_date'] ) ) {
            $errors[] = __( 'Invalid booking date format', 'nemtly-booking' );
        }

        if ( ! empty( $errors ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new \Exception( implode( ', ', $errors ) );
        }
    }

    /**
     * Validate date format
     *
     * @param string $date Date string.
     *
     * @return bool
     */
    private function is_valid_date( $date ) {
        $d = \DateTime::createFromFormat( 'Y-m-d', $date );
        return $d && $d->format( 'Y-m-d' ) === $date;
    }

    /**
     * Get booking statistics
     *
     * @return array
     */
    public function get_booking_statistics() {
        return [
            'total_bookings'     => $this->booking_repository->count(),
            'pending_bookings'   => $this->booking_repository->count( [ 'status' => 'pending' ] ),
            'confirmed_bookings' => $this->booking_repository->count( [ 'status' => 'confirmed' ] ),
            'cancelled_bookings' => $this->booking_repository->count( [ 'status' => 'cancelled' ] ),
        ];
    }
}
