<?php
/**
 * DESCRIPTION: Pushes, moves and removes events in Google Calendar when bookings are confirmed, rescheduled or cancelled,
 * in the site's calendar and the staff member's own; stores each event ID on the booking meta.
 *
 * @package NemtlyBooking\Integrations\Google
 */

namespace NemtlyBooking\Integrations\Google;

use Google\Service\Calendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\EventDateTime;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Repositories\Event_Repository;

/**
 * Google Calendar Service
 *
 * Handles creating and deleting Google Calendar events in response
 * to Nemtly booking lifecycle hooks.
 *
 * @since PBOOKING_SINCE
 */
class Google_Calendar_Service {

    /**
     * Booking meta key used to store the Google Calendar event ID.
     */
    const GCAL_EVENT_META_KEY = 'google_calendar_event_id';

    /**
     * Booking meta key for the event in the staff member's own Google Calendar.
     */
    const GCAL_STAFF_EVENT_META_KEY = 'google_calendar_staff_event_id';

    /**
     * OAuth provider instance.
     *
     * @var Google_OAuth_Provider
     */
    private $oauth_provider;

    /**
     * Event repository instance.
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Google_OAuth_Provider $oauth_provider   OAuth provider instance.
     * @param Event_Repository      $event_repository Event repository instance.
     */
    public function __construct( Google_OAuth_Provider $oauth_provider, Event_Repository $event_repository ) {
        $this->oauth_provider   = $oauth_provider;
        $this->event_repository = $event_repository;
    }

    /**
     * Push a confirmed booking to Google Calendar.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data array from the booking confirmed hook.
     *
     * @return void
     */
    public function push_booking( $booking_data ) {
        $booking = new Booking( $booking_data );
        $this->push_to( $booking, $this->targets( $booking ) );
    }

    /**
     * Insert the booking into the given calendars and store the new event IDs.
     *
     * @param Booking $booking Booking.
     * @param array   $targets Map of booking meta key => account, from targets().
     *
     * @return void
     */
    private function push_to( Booking $booking, array $targets ): void {
        $event = $targets ? $this->event_repository->find( $booking->get_event_id() ) : null;
        if ( ! $event ) {
            return;
        }

        $ids = [];
        foreach ( $targets as $meta_key => $account ) {
            try {
                $service          = new Calendar( $this->oauth_provider->get_client( $account ) );
                $created          = $service->events->insert( $this->oauth_provider->get_calendar_id( $account ), $this->build_google_event( $booking, $event ) );
                $ids[ $meta_key ] = $created->getId();
            } catch ( \Exception $e ) {
                // Log but do not surface to end users — calendar sync failure must not break booking flow.
                error_log( 'Nemtly Google Calendar push failed: ' . $e->getMessage() );
            }
        }
        if ( ! $ids ) {
            return;
        }

        // Re-read the booking: other listeners (the Meet link) may have saved meta since the hook fired.
        $booking_repo = new \NemtlyBooking\Repositories\Booking_Repository();
        $fresh        = $booking_repo->find( $booking->get_id() );
        $fresh        = $fresh ? $fresh : $booking;
        $fresh->set_booking_meta( array_merge( (array) $fresh->get_booking_meta(), $ids ) );
        $booking_repo->update( $fresh );
    }

    /**
     * Delete a cancelled booking from Google Calendar.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data array from the booking cancelled hook.
     *
     * @return void
     */
    public function remove_booking( $booking_data ) {
        $booking = new Booking( $booking_data );
        $meta    = $booking->get_booking_meta();

        foreach ( $this->targets( $booking ) as $meta_key => $account ) {
            if ( ! is_array( $meta ) || empty( $meta[ $meta_key ] ) ) {
                continue;
            }

            try {
                $service = new Calendar( $this->oauth_provider->get_client( $account ) );
                $service->events->delete( $this->oauth_provider->get_calendar_id( $account ), $meta[ $meta_key ] );
            } catch ( \Exception $e ) {
                error_log( 'Nemtly Google Calendar delete failed: ' . $e->getMessage() );
            }
        }
    }

    /**
     * Move a rescheduled booking's Google Calendar event to its new time.
     *
     * A confirmed booking that was never pushed (for example, confirmed before
     * Google was connected) is pushed now instead.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data array from the booking rescheduled hook.
     *
     * @return void
     */
    public function update_booking( $booking_data ) {
        $booking = new Booking( $booking_data );
        $meta    = $booking->get_booking_meta();
        $targets = $this->targets( $booking );

        // A confirmed booking missing from a connected calendar (for example, confirmed
        // before Google was connected) is pushed there now instead.
        $missing = array_filter(
            $targets,
            function ( $meta_key ) use ( $meta ) {
                return empty( $meta[ $meta_key ] );
            },
            ARRAY_FILTER_USE_KEY
        );
        if ( $missing && $booking->is_confirmed() ) {
            $this->push_to( $booking, $missing );
        }

        $event = $targets ? $this->event_repository->find( $booking->get_event_id() ) : null;
        if ( ! $event ) {
            return;
        }

        foreach ( $targets as $meta_key => $account ) {
            if ( empty( $meta[ $meta_key ] ) ) {
                continue;
            }

            try {
                $service = new Calendar( $this->oauth_provider->get_client( $account ) );
                $service->events->patch(
                    $this->oauth_provider->get_calendar_id( $account ),
                    $meta[ $meta_key ],
                    $this->build_google_event( $booking, $event )
                );
            } catch ( \Exception $e ) {
                error_log( 'Nemtly Google Calendar update failed: ' . $e->getMessage() );
            }
        }
    }

    /**
     * The connected calendars a booking belongs in: the site's, and the staff member's own.
     *
     * @param Booking $booking Booking.
     *
     * @return array Map of booking meta key => account (0 for the site, else the staff user ID).
     */
    private function targets( Booking $booking ): array {
        $targets = [];
        if ( $this->oauth_provider->is_connected() ) {
            $targets[ self::GCAL_EVENT_META_KEY ] = 0;
        }

        $staff_id = (int) $booking->get_staff_id();
        if ( $staff_id && $this->oauth_provider->is_connected( $staff_id ) ) {
            $targets[ self::GCAL_STAFF_EVENT_META_KEY ] = $staff_id;
        }

        return $targets;
    }

    /**
     * Build a Google Calendar Event object from a Nemtly booking + event.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking                                 $booking Booking model.
     * @param \NemtlyBooking\Models\Event             $event   Event model.
     *
     * @return GoogleEvent
     */
    private function build_google_event( Booking $booking, $event ) {
        $google_event = new GoogleEvent();
        $google_event->setSummary( $event->get_title() );

        $description_parts = [
            /* translators: %s: attendee full name */
            sprintf( __( 'Attendee: %s', 'nemtly-booking' ), $booking->get_attendee_name() ),
            /* translators: %s: attendee email address */
            sprintf( __( 'Email: %s', 'nemtly-booking' ), $booking->get_attendee_email() ),
            /* translators: %s: booking reference UUID */
            sprintf( __( 'Booking Reference: %s', 'nemtly-booking' ), $booking->get_booking_uuid() ),
        ];

        if ( $booking->get_attendee_phone() ) {
            /* translators: %s: attendee phone number */
            $description_parts[] = sprintf( __( 'Phone: %s', 'nemtly-booking' ), $booking->get_attendee_phone() );
        }

        $google_event->setDescription( implode( "\n", $description_parts ) );

        $location = get_post_meta( $event->get_id(), 'nemtly_location', true );
        if ( $location ) {
            $google_event->setLocation( $location );
        }

        // Use booking start/end datetimes when available, otherwise fall back to event date + time.
        $start_datetime = $booking->get_booking_start();
        $end_datetime   = $booking->get_booking_end();

        if ( $start_datetime && $end_datetime ) {
            $start = new EventDateTime();
            $start->setDateTime( gmdate( 'c', strtotime( $start_datetime ) ) );
            $start->setTimeZone( wp_timezone_string() );

            $end = new EventDateTime();
            $end->setDateTime( gmdate( 'c', strtotime( $end_datetime ) ) );
            $end->setTimeZone( wp_timezone_string() );
        } else {
            // Fall back to event date + time metadata for all-day or legacy events.
            $event_date = get_post_meta( $event->get_id(), 'nemtly_event_date', true );
            $event_time = get_post_meta( $event->get_id(), 'nemtly_event_time', true );

            $start_str = $event_date . ( $event_time ? 'T' . $event_time . ':00' : '' );

            $start = new EventDateTime();
            $start->setDateTime( gmdate( 'c', strtotime( $start_str ) ) );
            $start->setTimeZone( wp_timezone_string() );

            // Default duration: 1 hour.
            $end = new EventDateTime();
            $end->setDateTime( gmdate( 'c', strtotime( $start_str ) + HOUR_IN_SECONDS ) );
            $end->setTimeZone( wp_timezone_string() );
        }

        $google_event->setStart( $start );
        $google_event->setEnd( $end );

        // Tag it as ours so busy times (Google_Busy_Times) don't count the booking twice.
        $google_event->setExtendedProperties(
            new \Google\Service\Calendar\EventExtendedProperties(
                [ 'private' => [ Google_Busy_Times::OWN_EVENT_PROPERTY => $booking->get_booking_uuid() ] ]
            )
        );

        return apply_filters( 'nemtly_google_calendar_event', $google_event, $booking, $event );
    }
}
