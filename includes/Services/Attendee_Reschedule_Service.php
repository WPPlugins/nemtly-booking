<?php
/**
 * Attendee Reschedule Service
 *
 * Lets an attendee move their own booking to another date/time, subject to
 * the global reschedule settings and the event's live availability.
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Exceptions\Nemtly_Booking_Exception;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;

/**
 * Attendee Reschedule Service class
 *
 * @since PBOOKING_SINCE
 */
class Attendee_Reschedule_Service {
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
     * Booking service
     *
     * @var Booking_Service
     */
    private $booking_service;

    /**
     * Slot service
     *
     * @var Slot_Service
     */
    private $slot_service;

    /**
     * Settings service
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Cancellation service, shared for ownership and start-time rules.
     *
     * @var Attendee_Cancellation_Service
     */
    private $cancellation_service;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking_Repository            $booking_repository   Booking repository.
     * @param Event_Repository              $event_repository     Event repository.
     * @param Booking_Service               $booking_service      Booking service.
     * @param Slot_Service                  $slot_service         Slot service.
     * @param Settings_Service              $settings_service     Settings service.
     * @param Attendee_Cancellation_Service $cancellation_service Cancellation service.
     */
    public function __construct( Booking_Repository $booking_repository, Event_Repository $event_repository, Booking_Service $booking_service, Slot_Service $slot_service, Settings_Service $settings_service, Attendee_Cancellation_Service $cancellation_service ) {
        $this->booking_repository   = $booking_repository;
        $this->event_repository     = $event_repository;
        $this->booking_service      = $booking_service;
        $this->slot_service         = $slot_service;
        $this->settings_service     = $settings_service;
        $this->cancellation_service = $cancellation_service;
    }

    /**
     * Get the reason a booking cannot be rescheduled by its attendee.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return string|null `invalid_status`, `not_allowed`, `not_reschedulable`, `limit_reached`, `deadline_passed`, or null when reschedulable.
     */
    public function get_block_reason( Booking $booking ) {
        if ( ! $booking->is_confirmed() && ! $booking->is_pending() ) {
            return 'invalid_status';
        }
        if ( ! $this->settings_service->get_setting( 'reschedule_allowed' ) ) {
            return 'not_allowed';
        }

        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event || ! $this->is_event_reschedulable( $event ) ) {
            return 'not_reschedulable';
        }

        $meta  = $booking->get_booking_meta();
        $count = isset( $meta['reschedule_count'] ) ? (int) $meta['reschedule_count'] : 0;
        if ( $count >= (int) $this->settings_service->get_setting( 'reschedule_max' ) ) {
            return 'limit_reached';
        }

        // The deadline is measured from where the booking sits now, not the proposed time.
        $hours     = (int) $this->settings_service->get_setting( 'reschedule_deadline' );
        $timestamp = $this->cancellation_service->get_start_timestamp( $booking );
        if ( null === $timestamp || $timestamp - $hours * 3600 < time() ) {
            return 'deadline_passed';
        }

        return null;
    }

    /**
     * Whether the attendee can currently reschedule this booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool
     */
    public function can_reschedule( Booking $booking ) {
        return null === $this->get_block_reason( $booking );
    }

    /**
     * Whether moving this booking means picking a time slot as well as a date.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return bool
     */
    public function needs_slot( Booking $booking ) {
        $event = $this->event_repository->find( $booking->get_event_id() );

        return $event && $this->slot_service->is_slot_based( $event->get_event_type() );
    }

    /**
     * Reschedule a booking on behalf of the attendee who owns it.
     *
     * @since PBOOKING_SINCE
     *
     * @param int         $booking_id    Booking ID.
     * @param string      $email         Attendee email from the session.
     * @param string      $booking_date  New date (Y-m-d).
     * @param string|null $booking_start New slot start (H:i); required for slot-based events.
     *
     * @return Booking Rescheduled booking.
     * @throws Nemtly_Booking_Exception When the booking is missing, not owned, not reschedulable, or the new time is unavailable.
     */
    public function reschedule( int $booking_id, $email, string $booking_date, ?string $booking_start = null ): Booking {
        $booking = $this->booking_repository->find( $booking_id );
        if ( ! $booking ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Booking not found', 'nemtly-booking' ), 'booking_not_found', [], 404 );
        }
        if ( ! $this->cancellation_service->is_owner( $booking, (string) $email ) ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'You cannot reschedule this booking.', 'nemtly-booking' ), 'forbidden', [], 403 );
        }

        $this->assert_allowed( $this->get_block_reason( $booking ) );

        $event = $this->event_repository->find( $booking->get_event_id() );
        $this->assert_target_available( $booking, $event, $booking_date, $booking_start );

        try {
            return $this->booking_service->reschedule_booking( $booking_id, $booking_date, $booking_start, [ 'actor' => 'customer' ] );
        } catch ( \Exception $e ) {
            throw new Nemtly_Booking_Exception( esc_html( $e->getMessage() ), 'reschedule_failed', [], 500 );
        }
    }

    /**
     * Whether an event's bookings can be moved at all.
     *
     * Slot-based events and recurring events have more than one bookable
     * time; a one-off date-based event has nowhere to move to.
     *
     * @since PBOOKING_SINCE
     *
     * @param Event $event Event.
     *
     * @return bool
     */
    private function is_event_reschedulable( Event $event ) {
        return $this->slot_service->is_slot_based( $event->get_event_type() ) || $event->get_is_recurring();
    }

    /**
     * Turn a block reason into the matching exception.
     *
     * @since PBOOKING_SINCE
     *
     * @param string|null $reason Reason from get_block_reason().
     *
     * @return void
     * @throws Nemtly_Booking_Exception When the reason is not null.
     */
    private function assert_allowed( $reason ) {
        $messages = [
            'invalid_status'    => [ __( 'This booking can no longer be rescheduled.', 'nemtly-booking' ), 409 ],
            'not_allowed'       => [ __( 'Rescheduling is not allowed for bookings.', 'nemtly-booking' ), 403 ],
            'not_reschedulable' => [ __( 'This booking cannot be rescheduled.', 'nemtly-booking' ), 403 ],
            'limit_reached'     => [ __( 'This booking has already been rescheduled the maximum number of times.', 'nemtly-booking' ), 403 ],
            'deadline_passed'   => [ __( 'The rescheduling deadline has passed.', 'nemtly-booking' ), 403 ],
        ];
        if ( null !== $reason && isset( $messages[ $reason ] ) ) {
            throw new Nemtly_Booking_Exception( esc_html( $messages[ $reason ][0] ), esc_html( $reason ), [], absint( $messages[ $reason ][1] ) );
        }
    }

    /**
     * Confirm the proposed date/time is open, ignoring the booking being moved.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking     $booking       Booking being moved.
     * @param Event|null  $event         Its event.
     * @param string      $booking_date  Proposed date (Y-m-d).
     * @param string|null $booking_start Proposed slot start (H:i).
     *
     * @return void
     * @throws Nemtly_Booking_Exception When the target is invalid or unavailable.
     */
    private function assert_target_available( Booking $booking, $event, string $booking_date, ?string $booking_start ) {
        $parsed = \DateTime::createFromFormat( 'Y-m-d', $booking_date );
        if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $booking_date ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Invalid booking date format', 'nemtly-booking' ), 'invalid_date', [], 400 );
        }

        $slot_based = $this->slot_service->is_slot_based( $event->get_event_type() );
        if ( $slot_based && ( null === $booking_start || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $booking_start ) ) ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'Please choose a time slot.', 'nemtly-booking' ), 'invalid_start', [], 400 );
        }
        if ( ! $slot_based ) {
            $booking_start = null;
        }

        $current_start = $booking->get_booking_start() ? gmdate( 'H:i', strtotime( $booking->get_booking_start() ) ) : null;
        if ( $booking_date === $booking->get_booking_date() && $booking_start === $current_start ) {
            throw new Nemtly_Booking_Exception( esc_html__( 'That is already the time of your booking.', 'nemtly-booking' ), 'unchanged', [], 400 );
        }

        $taken = new Nemtly_Booking_Exception( esc_html__( 'That time is no longer available. Please pick another.', 'nemtly-booking' ), 'slot_unavailable', [], 409 );

        if ( $event->get_is_recurring() && ! in_array( $booking_date, $this->slot_service->get_bookable_dates( $event->get_id(), 120 ), true ) ) {
            throw $taken;
        }

        if ( ! $slot_based ) {
            // Recurring date-based event: the date is bookable, now check that day's capacity.
            if ( $booking_date < current_time( 'Y-m-d' ) || ! $this->booking_service->check_availability( $event->get_id(), $booking_date, null ) ) {
                throw $taken;
            }
            return;
        }

        $staff_id = $booking->get_staff_id();
        $slots    = $this->slot_service->get_slots_for_date( $event->get_id(), $booking_date, $staff_id ? $staff_id : null );
        $slot     = null;
        foreach ( $slots as $candidate ) {
            if ( $candidate['start'] === $booking_start ) {
                $slot = $candidate;
                break;
            }
        }
        if ( ! $slot ) {
            throw $taken;
        }

        if ( $staff_id ) {
            // The slot list counts this booking as busy; ask the staff check to ignore it.
            $free = $this->slot_service->is_staff_free( $event, $staff_id, $booking_date, $booking_start, $booking->get_id() );
            // One-on-one capacity is the person themselves; group capacity is shared.
            $has_room = Status::EVENT_TYPE_ONE_ON_ONE === $event->get_event_type() || $slot['spots_remaining'] > 0;
            if ( ! $free || ! $has_room ) {
                throw $taken;
            }
            return;
        }

        if ( empty( $slot['available'] ) ) {
            throw $taken;
        }
    }
}
