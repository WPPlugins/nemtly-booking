<?php
/**
 * DESCRIPTION: Booking service handling booking CRUD, availability checks, and cutoff validation.
 * Owns every status change and reschedule, firing lifecycle hooks via Event_Manager and WordPress actions.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Event_Manager;
use NemtlyBooking\Core\Status;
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
     * Staff service
     *
     * @var Staff_Service
     */
    private $staff_service;

    /**
     * Slot service
     *
     * @var Slot_Service
     */
    private $slot_service;

    /**
     * Constructor
     *
     * @param Booking_Repository $booking_repository The booking repository instance.
     * @param Event_Repository   $event_repository   The event repository instance.
     * @param Event_Manager      $event_manager      The event manager instance.
     * @param Staff_Service      $staff_service      The staff service instance.
     * @param Slot_Service       $slot_service       The slot service instance.
     */
    public function __construct( Booking_Repository $booking_repository, Event_Repository $event_repository, Event_Manager $event_manager, Staff_Service $staff_service, Slot_Service $slot_service ) {
        $this->booking_repository = $booking_repository;
        $this->event_repository   = $event_repository;
        $this->event_manager      = $event_manager;
        $this->staff_service      = $staff_service;
        $this->slot_service       = $slot_service;
    }

    /**
     * Resolve which staff member takes a booking, and on what terms.
     *
     * The price and duration returned here are the only ones that may be used;
     * anything the client sent is ignored. When no staff member is requested the
     * first free person in the event's own ordering is chosen.
     *
     * @since PBOOKING_SINCE
     *
     * @param Event $event The event being booked.
     * @param array $data  Booking data, optionally carrying staff_id, booking_date and booking_start.
     *
     * @return array [ 'staff_id' => int|null, 'staff_name' => string, 'price' => float, 'duration' => int ]
     * @throws \Exception When a requested staff member cannot take the slot, or nobody is free.
     */
    public function resolve_booking_terms( Event $event, array $data ): array {
        $staff = $this->staff_service->get_event_staff( $event );

        if ( empty( $staff ) ) {
            // Recheck the site's Google busy times; the slot list may be a few minutes old.
            $start = ! empty( $data['booking_start'] ) ? substr( sanitize_text_field( $data['booking_start'] ), 0, 5 ) : '';
            if ( '' !== $start && $this->slot_service->is_slot_based( $event->get_event_type() )
                && ! $this->slot_service->is_site_free( $event, sanitize_text_field( $data['booking_date'] ?? $event->get_date() ), $start ) ) {
                throw new \Exception( esc_html__( 'That time is no longer available.', 'nemtly-booking' ) );
            }

            return [
                'staff_id'   => null,
                'staff_name' => '',
                'price'      => (float) $event->get_price(),
                'duration'   => $event->get_duration(),
            ];
        }

        $date      = sanitize_text_field( $data['booking_date'] ?? $event->get_date() );
        $start     = ! empty( $data['booking_start'] ) ? substr( sanitize_text_field( $data['booking_start'] ), 0, 5 ) : '';
        $requested = isset( $data['staff_id'] ) ? (int) $data['staff_id'] : 0;
        $exclude   = isset( $data['exclude_booking_id'] ) ? (int) $data['exclude_booking_id'] : 0;

        if ( $requested > 0 ) {
            $row = $this->staff_service->find_staff_row( $staff, $requested );
            if ( ! $row ) {
                throw new \Exception( esc_html__( 'That staff member is not available for this event.', 'nemtly-booking' ) );
            }

            if ( '' !== $start && ! $this->slot_service->is_staff_free( $event, $requested, $date, $start, $exclude ) ) {
                throw new \Exception( esc_html__( 'That staff member is no longer free at this time.', 'nemtly-booking' ) );
            }

            return $this->terms_from_row( $event, $row );
        }

        // "Any available" — first free person in the order the admin listed them.
        foreach ( $staff as $row ) {
            if ( '' === $start || $this->slot_service->is_staff_free( $event, (int) $row['user_id'], $date, $start, $exclude ) ) {
                return $this->terms_from_row( $event, $row );
            }
        }

        throw new \Exception( esc_html__( 'No staff member is available at this time.', 'nemtly-booking' ) );
    }

    /**
     * The event whose seats share one session with one instructor.
     *
     * @since PBOOKING_SINCE
     *
     * @param Event $event The event.
     *
     * @return int The event ID for group classes and events, 0 for one-on-one.
     */
    private function shared_session_event_id( Event $event ): int {
        return Status::EVENT_TYPE_ONE_ON_ONE === $event->get_event_type() ? 0 : $event->get_id();
    }

    /**
     * Build the resolved terms array for a staff row.
     *
     * @since PBOOKING_SINCE
     *
     * @param Event $event The event.
     * @param array $row   Staff row from Staff_Service::get_event_staff().
     *
     * @return array Resolved terms.
     */
    private function terms_from_row( Event $event, array $row ): array {
        return [
            'staff_id'   => (int) $row['user_id'],
            'staff_name' => $row['name'],
            'price'      => $this->staff_service->resolve_price( $event, $row ),
            'duration'   => $this->staff_service->resolve_duration( $event, $row ),
        ];
    }

    /**
     * Create a new booking
     *
     * The caller decides the starting status: `pending` (the default) or
     * `confirmed`. A booking created as confirmed fires the confirmed hooks
     * right after the created ones.
     *
     * @param array $data    Booking data. `booking_status` may be `pending` or `confirmed`.
     * @param array $context Who is acting: `{ actor, reason }`, see transition_status().
     *
     * @return Booking
     * @throws \Exception When booking creation fails.
     */
    public function create_booking( array $data, array $context = [] ): Booking {
        // Validate booking data
        $this->validate_booking_data( $data );

        // Check event exists and is bookable
        $event = $this->event_repository->find( $data['event_id'] );
        if ( ! $event ) {
            throw new \Exception( esc_html__( 'Event not found', 'nemtly-booking' ) );
        }

        // Count and save under one lock, so two requests can't both take the last seat.
        $capacity_lock = $this->booking_repository->acquire_capacity_lock( (int) $data['event_id'] );
        try {
            // Check availability
            if ( ! $this->check_availability( $data['event_id'], $data['booking_date'] ?? null, $data['booking_start'] ?? null ) ) {
                throw new \Exception( esc_html__( 'Event is fully booked', 'nemtly-booking' ) );
            }

            // Check booking cutoff time
            if ( ! $this->is_booking_allowed( $event, $data['booking_date'] ?? null, $data['booking_start'] ?? null ) ) {
                throw new \Exception( esc_html__( 'Booking deadline has passed', 'nemtly-booking' ) );
            }

            // Resolve who takes this booking, and on what terms. Price and duration
            // come from here, never from the request.
            $terms = $this->resolve_booking_terms( $event, $data );

            $booking_date  = sanitize_text_field( $data['booking_date'] ?? $event->get_date() );
            $booking_start = $this->build_datetime( $booking_date, $data['booking_start'] ?? null );

            // With staff assigned the end time follows that person's duration, so a
            // client-supplied end cannot stretch or shrink the slot they occupy.
            if ( null !== $terms['staff_id'] && ! empty( $booking_start ) ) {
                $booking_end = gmdate( 'Y-m-d H:i:s', strtotime( $booking_start ) + ( $terms['duration'] * 60 ) );
            } else {
                $booking_end = $this->build_datetime( $booking_date, $data['booking_end'] ?? null );
            }

            $booking_meta = $this->sanitize_booking_meta( $data['booking_meta'] ?? [], $data );
            if ( null !== $terms['staff_id'] ) {
                $booking_meta['staff_name'] = $terms['staff_name'];
            }

            $initial_status = Status::BOOKING_CONFIRMED === ( $data['booking_status'] ?? '' )
                ? Status::BOOKING_CONFIRMED
                : Status::BOOKING_PENDING;

            // Create booking object
            $booking = new Booking(
                [
                    'event_id'       => (int) $data['event_id'],
                    'user_id'        => empty( $data['user_id'] ) ? get_current_user_id() : null,
                    'staff_id'       => $terms['staff_id'],
                    'attendee_name'  => sanitize_text_field( $data['attendee_name'] ),
                    'attendee_email' => sanitize_email( $data['attendee_email'] ),
                    'attendee_phone' => ! empty( $data['attendee_phone'] ) ? sanitize_text_field( $data['attendee_phone'] ) : null,
                    'booking_date'   => $booking_date,
                    'booking_start'  => $booking_start,
                    'booking_end'    => $booking_end,
                    'booking_meta'   => $booking_meta,
                    'booking_status' => $initial_status,
                ]
            );

            // Dispatch before create booking event
            $this->event_manager->dispatch( 'booking.before_create', $booking->to_array() );

            // Save booking. With staff assigned the conflict test runs inside the
            // INSERT, so two concurrent requests cannot both claim the same person.
            if ( null !== $terms['staff_id'] && ! empty( $booking_start ) && ! empty( $booking_end ) ) {
                $saved_booking = $this->booking_repository->create_if_staff_free(
                    $booking,
                    gmdate( 'Y-m-d H:i:s', strtotime( $booking_start ) - ( $event->get_buffer_before() * 60 ) ),
                    gmdate( 'Y-m-d H:i:s', strtotime( $booking_end ) + ( $event->get_buffer_after() * 60 ) ),
                    $this->shared_session_event_id( $event )
                );

                if ( ! $saved_booking ) {
                    throw new \Exception( esc_html__( 'That time was just taken. Please pick another slot.', 'nemtly-booking' ) );
                }
            } else {
                $saved_booking = $this->booking_repository->create( $booking );
                if ( ! $saved_booking ) {
                    throw new \Exception( esc_html__( 'Failed to create booking', 'nemtly-booking' ) );
                }
            }
        } finally {
            $this->booking_repository->release_capacity_lock( $capacity_lock );
        }

        if ( null !== $terms['staff_id'] ) {
            /**
             * Fires once a staff member has been assigned to a booking.
             *
             * @since PBOOKING_SINCE
             *
             * @param array $booking  The stored booking, as an array.
             * @param int   $staff_id Assigned staff user ID.
             */
            do_action( 'nemtly_booking_staff_assigned', $saved_booking->to_array(), $terms['staff_id'] );
        }

        // Dispatch through internal Event_Manager for subscribers (e.g., Activation_Milestones).
        $this->event_manager->dispatch( 'booking.created', $saved_booking->to_array() );

        // Also fire a WordPress action so services registered via add_action can react.
        // Email_Notification_Service listens here to send confirmation emails.
        // Two dispatch mechanisms exist because the internal event system supports
        // subscriber priority/ordering while WP actions provide third-party extensibility.
        do_action( 'nemtly_booking_event_booking_created', $saved_booking->to_array() );

        if ( Status::BOOKING_CONFIRMED === $saved_booking->get_booking_status() ) {
            $this->fire_status_hooks( $saved_booking, '', $this->normalize_context( $context ) );
        }

        return $saved_booking;
    }

    /**
     * Create a waitlist entry for a full event.
     *
     * Waitlist entries are bookings with the `waitlisted` status: they hold a
     * place in the queue without decrementing availability or collecting
     * payment. Promotion to a confirmed seat (when a spot opens) is handled
     * separately.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $data Booking data (event_id, attendee_name, attendee_email
     *                    and optional attendee_phone / booking_date /
     *                    booking_start / booking_end / booking_meta).
     *
     * @return Booking
     * @throws \Exception When the event is missing or the entry cannot be saved.
     */
    public function create_waitlist_entry( array $data ): Booking {
        $event = $this->event_repository->find( (int) ( $data['event_id'] ?? 0 ) );
        if ( ! $event ) {
            throw new \Exception( esc_html__( 'Event not found', 'nemtly-booking' ) );
        }

        if ( ! $event->get_allow_waitlist() ) {
            throw new \Exception( esc_html__( 'This event does not have a waitlist', 'nemtly-booking' ) );
        }

        if ( empty( $data['attendee_name'] ) || empty( $data['attendee_email'] ) ) {
            throw new \Exception( esc_html__( 'Name and email are required to join the waitlist', 'nemtly-booking' ) );
        }

        $booking = new Booking(
            [
                'event_id'       => (int) $data['event_id'],
                'user_id'        => empty( $data['user_id'] ) ? get_current_user_id() : null,
                'attendee_name'  => sanitize_text_field( $data['attendee_name'] ),
                'attendee_email' => sanitize_email( $data['attendee_email'] ),
                'attendee_phone' => ! empty( $data['attendee_phone'] ) ? sanitize_text_field( $data['attendee_phone'] ) : null,
                'booking_date'   => sanitize_text_field( $data['booking_date'] ?? $event->get_date() ),
                'booking_start'  => $this->build_datetime( $data['booking_date'] ?? $event->get_date(), $data['booking_start'] ?? null ),
                'booking_end'    => $this->build_datetime( $data['booking_date'] ?? $event->get_date(), $data['booking_end'] ?? null ),
                'booking_meta'   => $this->sanitize_booking_meta( $data['booking_meta'] ?? [], $data ),
                'booking_status' => Status::BOOKING_WAITLISTED,
            ]
        );

        $saved_booking = $this->booking_repository->create( $booking );
        if ( ! $saved_booking ) {
            throw new \Exception( esc_html__( 'Failed to join the waitlist', 'nemtly-booking' ) );
        }

        $booking_data = $saved_booking->to_array();

        $this->event_manager->dispatch( 'booking.waitlisted', $booking_data );

        /**
         * Fires after a visitor joins an event waitlist.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $booking_data The waitlisted booking data.
         */
        do_action( 'nemtly_booking_event_booking_waitlisted', $booking_data );

        return $saved_booking;
    }

    /**
     * Sanitize booking meta before it is persisted.
     *
     * Applies a default deep sanitizer ({@see sanitize_text_field()} on
     * scalar string values, and per-row sanitizing of the `custom_fields`
     * answer list built by {@see Booking_Form_Service::resolve_answers()}) and
     * exposes a filter so developer-injected custom fields registered via
     * the `nemtly_booking.booking.attendee_fields` JS filter can be
     * sanitized according to their own field types.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $meta Raw booking meta from the request.
     * @param array $data Full booking request data.
     *
     * @return array Sanitized booking meta.
     */
    private function sanitize_booking_meta( array $meta, array $data ): array {
        $sanitized = [];

        foreach ( $meta as $key => $value ) {
            if ( 'custom_fields' === $key && is_array( $value ) ) {
                $sanitized[ $key ] = $this->sanitize_custom_fields( $value );
                continue;
            }

            if ( is_bool( $value ) ) {
                $sanitized[ $key ] = $value;
            } elseif ( is_scalar( $value ) ) {
                $sanitized[ $key ] = sanitize_text_field( (string) $value );
            } else {
                $sanitized[ $key ] = $value;
            }
        }

        /**
         * Filters sanitized booking meta before it is persisted.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $sanitized Sanitized booking meta, keyed by meta key.
         * @param array $data      Full booking request data.
         */
        return apply_filters( 'nemtly_booking_sanitize_booking_meta', $sanitized, $data );
    }

    /**
     * Sanitize booking form answers into `[ key, label, type, value ]` rows.
     *
     * A plain `key => value` entry is turned into a row labelled with its key.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $fields Answer rows, or answers keyed by field key.
     *
     * @return array Sanitized answer rows.
     */
    private function sanitize_custom_fields( array $fields ): array {
        $rows = [];

        foreach ( $fields as $field_key => $field ) {
            if ( is_scalar( $field ) ) {
                $field = [
                    'key'   => $field_key,
                    'label' => $field_key,
                    'type'  => 'text',
                    'value' => $field,
                ];
            }

            if ( ! is_array( $field ) || ! isset( $field['key'], $field['value'] ) || ! is_scalar( $field['value'] ) ) {
                continue;
            }

            $value = $field['value'];
            if ( ! is_bool( $value ) ) {
                $value = sanitize_textarea_field( (string) $value );
            }

            $rows[] = [
                'key'   => sanitize_key( (string) $field['key'] ),
                'label' => sanitize_text_field( (string) ( $field['label'] ?? $field['key'] ) ),
                'type'  => sanitize_key( (string) ( $field['type'] ?? 'text' ) ),
                'value' => $value,
            ];
        }

        return $rows;
    }

    /**
     * Update a booking
     *
     * Attendee fields and meta are saved here. A changed date or start time is
     * handed to reschedule_booking() and a changed status to transition_status(),
     * so those keep their conflict checks and lifecycle hooks.
     *
     * @param int   $id      Booking ID.
     * @param array $data    Booking data.
     * @param array $context Who is acting: `{ actor, reason }`, see transition_status().
     *
     * @return Booking
     * @throws \Exception When booking update fails.
     */
    public function update_booking( int $id, array $data, array $context = [] ): Booking {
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

        // Move before changing status, so re-activating a booking checks the
        // time it ends up at rather than the one it is leaving.
        if ( isset( $data['booking_date'] ) || isset( $data['booking_start'] ) ) {
            $updated_booking = $this->reschedule_booking(
                $id,
                (string) ( $data['booking_date'] ?? $updated_booking->get_booking_date() ),
                $data['booking_start'] ?? $updated_booking->get_booking_start(),
                $context
            );
        }

        if ( isset( $data['booking_status'] ) ) {
            $updated_booking = $this->transition_status( $id, (string) $data['booking_status'], $context );
        }

        return $updated_booking;
    }

    /**
     * Move a booking to a new status.
     *
     * The single place a booking's status changes after creation. Moving to the
     * status a booking already has does nothing and fires nothing, which makes
     * repeated payment webhooks harmless.
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $id      Booking ID.
     * @param string $to      Target status, one of Status::booking_statuses().
     * @param array  $context Who is acting: `actor` is customer|admin|staff|system|payment, `reason` is optional free text.
     *
     * @return Booking The booking after the change.
     * @throws \Exception When the booking or status is invalid, or a re-activated booking's time is taken.
     */
    public function transition_status( int $id, string $to, array $context = [] ): Booking {
        if ( ! in_array( $to, Status::booking_statuses(), true ) ) {
            throw new \Exception( esc_html__( 'Invalid booking status', 'nemtly-booking' ) );
        }

        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        $from = $booking->get_booking_status();
        if ( $from === $to ) {
            return $booking;
        }

        // Re-activating takes a seat again (a waitlist promotion, say): check and
        // save under the capacity lock, like a new booking.
        $active        = [ Status::BOOKING_PENDING, Status::BOOKING_CONFIRMED ];
        $reactivating  = in_array( $to, $active, true ) && ! in_array( $from, $active, true );
        $capacity_lock = $reactivating ? $this->booking_repository->acquire_capacity_lock( $booking->get_event_id() ) : '';
        try {
            if ( $reactivating ) {
                $this->assert_time_free( $booking );
            }

            $booking->set_booking_status( $to );
            if ( in_array( $to, [ Status::BOOKING_CANCELLED, Status::BOOKING_REJECTED ], true ) ) {
                $this->bump_calendar_sequence( $booking );
            }

            // Manual approval (spec 10): any decision ends the wait, and a rejection
            // keeps its reason for the customer's email and the admin screens.
            $meta = $booking->get_booking_meta();
            unset( $meta['awaiting_approval'] );
            $reason = trim( (string) ( $context['reason'] ?? '' ) );
            if ( Status::BOOKING_REJECTED === $to && '' !== $reason ) {
                $meta['rejection_reason'] = sanitize_textarea_field( $reason );
            }
            $booking->set_booking_meta( $meta );

            if ( Status::BOOKING_CONFIRMED === $to ) {
                $this->event_manager->dispatch( 'booking.before_confirm', $booking->to_array() );
            } elseif ( Status::BOOKING_CANCELLED === $to ) {
                $this->event_manager->dispatch( 'booking.before_cancel', $booking->to_array() );
            }

            $saved = $this->booking_repository->update( $booking );
            if ( ! $saved ) {
                throw new \Exception( esc_html__( 'Failed to update booking status', 'nemtly-booking' ) );
            }
        } finally {
            if ( $reactivating ) {
                $this->booking_repository->release_capacity_lock( $capacity_lock );
            }
        }

        $this->fire_status_hooks( $saved, $from, $this->normalize_context( $context ) );

        return $saved;
    }

    /**
     * Move a booking to another date and start time.
     *
     * Keeps the booking's length, staff member and status. With a staff member
     * the conflict check runs inside the UPDATE; otherwise the new slot's
     * capacity is checked first. Deadlines and cutoffs are the caller's job.
     *
     * @since PBOOKING_SINCE
     *
     * @param int         $id      Booking ID.
     * @param string      $date    New booking date (Y-m-d).
     * @param string|null $start   New start time (H:i, H:i:s or a full datetime), or null for date-only events.
     * @param array       $context Who is acting, see transition_status().
     *
     * @return Booking The booking after the move, or unchanged when nothing moved.
     * @throws \Exception When the booking, event or date is invalid, or the new time is taken.
     */
    public function reschedule_booking( int $id, string $date, ?string $start, array $context = [] ): Booking {
        $booking = $this->booking_repository->find( $id );
        if ( ! $booking ) {
            throw new \Exception( esc_html__( 'Booking not found', 'nemtly-booking' ) );
        }

        if ( ! $this->is_valid_date( $date ) ) {
            throw new \Exception( esc_html__( 'Invalid booking date format', 'nemtly-booking' ) );
        }

        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            throw new \Exception( esc_html__( 'Event not found', 'nemtly-booking' ) );
        }

        // A full datetime carries its own date; only its time applies to the new date.
        $time = null === $start || '' === $start ? null : ( strlen( $start ) > 8 ? substr( $start, 11, 8 ) : $start );

        $old_start = $booking->get_booking_start();
        $old_end   = $booking->get_booking_end();
        $new_start = $this->build_datetime( $date, $time );

        if ( $date === $booking->get_booking_date() && $new_start === $old_start ) {
            return $booking;
        }

        $length  = ( $old_start && $old_end ) ? strtotime( $old_end ) - strtotime( $old_start ) : $event->get_duration() * 60;
        $new_end = $new_start ? gmdate( 'Y-m-d H:i:s', strtotime( $new_start ) + $length ) : null;

        $previous = [
            'booking_date'  => $booking->get_booking_date(),
            'booking_start' => $old_start,
            'booking_end'   => $old_end,
            'staff_id'      => $booking->get_staff_id(),
        ];

        $booking->set_booking_date( $date );
        $booking->set_booking_start( $new_start );
        $booking->set_booking_end( $new_end );
        $this->bump_calendar_sequence( $booking );

        $meta                       = $booking->get_booking_meta();
        $history                    = isset( $meta['reschedule_history'] ) && is_array( $meta['reschedule_history'] ) ? $meta['reschedule_history'] : [];
        $history[]                  = [
            'from' => $old_start ? $old_start : $previous['booking_date'],
            'to'   => $new_start ?? $date,
            'at'   => gmdate( 'Y-m-d H:i:s' ),
        ];
        $meta['reschedule_history'] = $history;
        $meta['reschedule_count']   = isset( $meta['reschedule_count'] ) ? (int) $meta['reschedule_count'] + 1 : 1;
        // A reminder sent for the old time must not suppress the one for the new time.
        unset( $meta['reminder_sent'], $meta['reminder_sent_at'] );
        $booking->set_booking_meta( $meta );

        $this->event_manager->dispatch( 'booking.before_reschedule', $booking->to_array() );

        $occupies_time = in_array( $booking->get_booking_status(), [ Status::BOOKING_PENDING, Status::BOOKING_CONFIRMED ], true );

        $capacity_lock = $this->booking_repository->acquire_capacity_lock( $event->get_id() );
        try {
            // Capacity first, staffed or not: a group class's instructor no longer
            // blocks its own session, so the seat count is what stops overbooking.
            // Staffed one-on-one events always pass here and are held per person below.
            if ( $occupies_time && ! $this->check_availability( $event->get_id(), $date, $new_start ? substr( $new_start, 11, 5 ) : null ) ) {
                throw new \Exception( esc_html__( 'That time is fully booked.', 'nemtly-booking' ) );
            }

            if ( $occupies_time && $booking->get_staff_id() && $new_start && $new_end ) {
                if ( ! $this->slot_service->is_staff_free( $event, $booking->get_staff_id(), $date, substr( $new_start, 11, 5 ), $id ) ) {
                    throw new \Exception( esc_html__( 'That staff member is not free at this time.', 'nemtly-booking' ) );
                }

                $saved = $this->booking_repository->move_if_staff_free(
                    $booking,
                    gmdate( 'Y-m-d H:i:s', strtotime( $new_start ) - ( $event->get_buffer_before() * 60 ) ),
                    gmdate( 'Y-m-d H:i:s', strtotime( $new_end ) + ( $event->get_buffer_after() * 60 ) ),
                    $this->shared_session_event_id( $event )
                );

                if ( ! $saved ) {
                    throw new \Exception( esc_html__( 'That time was just taken. Please pick another slot.', 'nemtly-booking' ) );
                }
            } else {
                $saved = $this->booking_repository->update( $booking );
                if ( ! $saved ) {
                    throw new \Exception( esc_html__( 'Failed to reschedule booking', 'nemtly-booking' ) );
                }
            }
        } finally {
            $this->booking_repository->release_capacity_lock( $capacity_lock );
        }

        $context = $this->normalize_context( $context );
        $data    = $saved->to_array();

        $this->event_manager->dispatch(
            'booking.rescheduled',
            [
                'booking'  => $data,
                'previous' => $previous,
                'context'  => $context,
            ]
        );

        try {
            /**
             * Fires after a booking moves to a new date or time.
             *
             * @since PBOOKING_SINCE
             *
             * @param array $data     The booking after the move, as an array.
             * @param array $previous The old booking_date, booking_start, booking_end and staff_id.
             * @param array $context  Who moved it: `{ actor, reason }`.
             */
            do_action( 'nemtly_booking_event_booking_rescheduled', $data, $previous, $context );
        } catch ( \Throwable $e ) {
            // The move is saved; a failing listener must not report it as failed.
            error_log( 'Nemtly booking rescheduled listener failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        return $saved;
    }

    /**
     * Cancel a booking
     *
     * @param int   $id      Booking ID.
     * @param array $context Who is acting, see transition_status().
     *
     * @return Booking
     * @throws \Exception When booking cancellation fails.
     */
    public function cancel_booking( int $id, array $context = [] ): Booking {
        return $this->transition_status( $id, Status::BOOKING_CANCELLED, $context );
    }

    /**
     * Confirm a booking
     *
     * @param int   $id      Booking ID.
     * @param array $context Who is acting, see transition_status().
     *
     * @return Booking
     * @throws \Exception When booking confirmation fails.
     */
    public function confirm_booking( int $id, array $context = [] ): Booking {
        return $this->transition_status( $id, Status::BOOKING_CONFIRMED, $context );
    }

    /**
     * Fire the internal events and WordPress actions for a status change.
     *
     * Runs after the booking is saved. A listener that throws is logged and
     * skipped, because the change has already happened.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The saved booking, already carrying its new status.
     * @param string  $from    Previous status, or '' for a booking created in this status.
     * @param array   $context Normalised context.
     *
     * @return void
     */
    private function fire_status_hooks( Booking $booking, string $from, array $context ): void {
        $data = $booking->to_array();
        $to   = $booking->get_booking_status();

        $internal = [
            Status::BOOKING_CONFIRMED => 'booking.confirmed',
            Status::BOOKING_CANCELLED => 'booking.cancelled',
        ];
        $public   = [
            Status::BOOKING_CONFIRMED => 'nemtly_booking_event_booking_confirmed',
            Status::BOOKING_CANCELLED => 'nemtly_booking_event_booking_cancelled',
            Status::BOOKING_REJECTED  => 'nemtly_booking_event_booking_rejected',
        ];

        if ( isset( $internal[ $to ] ) ) {
            $this->event_manager->dispatch( $internal[ $to ], $data );
        }

        $this->event_manager->dispatch(
            'booking.status_changed',
            [
                'booking'    => $data,
                'old_status' => $from,
                'new_status' => $to,
                'context'    => $context,
            ]
        );

        try {
            if ( isset( $public[ $to ] ) ) {
                do_action( $public[ $to ], $data, $context );
            }

            /**
             * Fires after any booking status change, including the specific
             * confirmed, cancelled and rejected actions.
             *
             * @since PBOOKING_SINCE
             *
             * @param array  $data    The booking after the change, as an array.
             * @param string $from    Previous status, or '' for a booking created in this status.
             * @param string $to      New status.
             * @param array  $context Who changed it: `{ actor, reason }`.
             */
            do_action( 'nemtly_booking_booking_status_changed', $data, $from, $to, $context );
        } catch ( \Throwable $e ) {
            error_log( 'Nemtly booking status listener failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Fill in the context keys every lifecycle hook receives.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $context Context from the caller.
     *
     * @return array `{ actor, reason }` plus anything else the caller passed.
     */
    private function normalize_context( array $context ): array {
        return array_merge(
            [
                'actor'  => 'system',
                'reason' => '',
            ],
            $context
        );
    }

    /**
     * Increase booking_meta.calendar_sequence so calendar clients replace,
     * rather than duplicate, the booking's entry.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking to update in memory; the caller saves it.
     *
     * @return void
     */
    private function bump_calendar_sequence( Booking $booking ): void {
        $meta                      = $booking->get_booking_meta();
        $meta['calendar_sequence'] = (int) ( $meta['calendar_sequence'] ?? 0 ) + 1;
        $booking->set_booking_meta( $meta );
    }

    /**
     * Make sure an inactive booking can take its time again before it is
     * re-activated (cancelled → confirmed, waitlisted → pending, and so on).
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The booking about to be re-activated.
     *
     * @return void
     * @throws \Exception When the time has since been taken.
     */
    private function assert_time_free( Booking $booking ): void {
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }

        $start = $booking->get_booking_start() ? substr( $booking->get_booking_start(), 11, 5 ) : null;

        // Seats first: a group class's instructor doesn't block their own session,
        // so the count is what stops a full class taking more. Staffed one-on-one
        // events always pass the count and are held per person.
        $free = $this->check_availability( $event->get_id(), $booking->get_booking_date(), $start )
            && ( ! $booking->get_staff_id() || ! $start
                || $this->slot_service->is_staff_free( $event, $booking->get_staff_id(), $booking->get_booking_date(), $start, $booking->get_id() ) );

        if ( ! $free ) {
            throw new \Exception( esc_html__( 'That time is no longer available.', 'nemtly-booking' ) );
        }
    }

    /**
     * Delete a booking
     *
     * @param int $id Booking ID.
     *
     * @return bool
     * @throws \Exception When booking deletion fails.
     */
    public function delete_booking( int $id ): bool {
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
    public function get_booking( int $id ): ?Booking {
        return $this->booking_repository->find( $id );
    }

    /**
     * Get booking by UUID
     *
     * @param string $uuid Booking UUID.
     *
     * @return Booking|null
     */
    public function get_booking_by_uuid( string $uuid ): ?Booking {
        return $this->booking_repository->find_by_uuid( $uuid );
    }

    /**
     * Get all bookings
     *
     * @param array $args Query arguments.
     *
     * @return Booking[]
     */
    public function get_bookings( array $args = [] ): array {
        return $this->booking_repository->find_all( $args );
    }

    /**
     * Get bookings for event
     *
     * @param int $event_id Event ID.
     *
     * @return Booking[]
     */
    public function get_bookings_for_event( int $event_id ): array {
        return $this->booking_repository->find_by_event_id( $event_id );
    }

    /**
     * Get bookings for user
     *
     * @param int $user_id User ID.
     *
     * @return Booking[]
     */
    public function get_bookings_for_user( int $user_id ): array {
        return $this->booking_repository->find_by_user_id( $user_id );
    }

    /**
     * Check availability for event, optionally at the slot level.
     *
     * For slot-based events (one-on-one, group) with a booking_start provided,
     * checks per-slot capacity. For recurring events with a booking_date, checks
     * per-instance capacity. Otherwise checks overall event capacity.
     *
     * @since PBOOKING_SINCE
     *
     * @param int         $event_id      Event ID.
     * @param string|null $booking_date  Specific booking date (Y-m-d).
     * @param string|null $booking_start Slot start time (H:i) for slot-based events.
     *
     * @return bool
     */
    public function check_availability( int $event_id, ?string $booking_date = null, ?string $booking_start = null ): bool {
        $event = $this->event_repository->find( $event_id );
        if ( ! $event ) {
            return false;
        }

        // A staffed one-on-one event has no shared capacity: each staff member
        // takes one booking at a time, enforced per person by resolve_booking_terms()
        // and the guarded insert. Counting all bookings here would block the
        // second staff member once the first is booked.
        if ( Status::EVENT_TYPE_ONE_ON_ONE === $event->get_event_type() && ! empty( $this->staff_service->get_event_staff( $event ) ) ) {
            return true;
        }

        $max_attendees = $event->get_max_attendees();

        // max_attendees = 0 means unlimited capacity (convention used across all event types).
        if ( 0 === $max_attendees ) {
            return true;
        }

        // For slot-based events with a specific slot, check per-slot capacity.
        $slot_based_types = [ 'one-on-one', 'group' ];
        if ( in_array( $event->get_event_type(), $slot_based_types, true ) && null !== $booking_date && null !== $booking_start ) {
            $current_bookings = $this->booking_repository->count_bookings_for_slot( $event_id, $booking_date, $booking_start );
            return $current_bookings < $max_attendees;
        }

        // For recurring events each occurrence has its own capacity pool, so we
        // must count bookings for the specific date rather than the event overall.
        // Single events pass null which counts all bookings against the event.
        if ( null !== $booking_date ) {
            $current_bookings = $this->booking_repository->count_bookings_for_event( $event_id, $booking_date );
        } else {
            $current_bookings = $this->booking_repository->count_bookings_for_event( $event_id );
        }

        return $current_bookings < $max_attendees;
    }

    /**
     * Check if booking is allowed (considering cutoff time).
     *
     * For recurring events the master event date may be in the past, so we use
     * the booking_date (specific instance date) instead. For slot-based events
     * the booking_start time is used as the reference time.
     *
     * @since PBOOKING_SINCE
     *
     * @param Event       $event         Event object.
     * @param string|null $booking_date  Specific booking date.
     * @param string|null $booking_start Slot start time (H:i) for slot-based events.
     *
     * @return bool
     */
    private function is_booking_allowed( Event $event, ?string $booking_date = null, ?string $booking_start = null ): bool {
        $event_date = $booking_date ?? $event->get_date();
        $event_time = $booking_start ?? $event->get_time();

        if ( empty( $event_date ) || empty( $event_time ) ) {
            // For date-based events without a time, just check the date is in the future
            if ( ! empty( $event_date ) ) {
                return $event_date >= gmdate( 'Y-m-d' );
            }
            return false;
        }

        // Past starts and the event's "close bookings N hours ahead" both reject.
        return ! $event->is_booking_closed( $event_date, $event_time );
    }

    /**
     * Validate booking data
     *
     * @param array $data      Booking data.
     * @param bool  $is_update Whether this is an update operation.
     *
     * @throws \Exception When validation fails.
     */
    private function validate_booking_data( array $data, bool $is_update = false ): void {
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
            $allowed_statuses = Status::booking_statuses();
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
    private function is_valid_date( string $date ): bool {
        $d = \DateTime::createFromFormat( 'Y-m-d', $date );
        return $d && $d->format( 'Y-m-d' ) === $date;
    }

    /**
     * Build a full datetime string from a date and a time value.
     *
     * The booking_start and booking_end columns are DATETIME, so we need to
     * combine the booking date (Y-m-d) with the time (H:i) into a full
     * datetime string (Y-m-d H:i:s).
     *
     * @since PBOOKING_SINCE
     *
     * @param string      $date Date string (Y-m-d).
     * @param string|null $time Time string (H:i or H:i:s), or null.
     *
     * @return string|null Full datetime string or null if time is empty.
     */
    private function build_datetime( string $date, ?string $time ): ?string {
        if ( empty( $time ) ) {
            return null;
        }

        // If it already looks like a full datetime, return as-is
        if ( strlen( $time ) > 8 ) {
            return $time;
        }

        // Append seconds if not present (H:i → H:i:00)
        if ( 5 === strlen( $time ) ) {
            $time .= ':00';
        }

        return $date . ' ' . $time;
    }

    /**
     * Get booking statistics
     *
     * @return array
     */
    public function get_booking_statistics(): array {
        return [
            'total_bookings'     => $this->booking_repository->count(),
            'pending_bookings'   => $this->booking_repository->count( [ 'status' => Status::BOOKING_PENDING ] ),
            'confirmed_bookings' => $this->booking_repository->count( [ 'status' => Status::BOOKING_CONFIRMED ] ),
            'cancelled_bookings' => $this->booking_repository->count( [ 'status' => Status::BOOKING_CANCELLED ] ),
        ];
    }
}
