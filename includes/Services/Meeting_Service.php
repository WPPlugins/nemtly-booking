<?php
/**
 * DESCRIPTION: Gives confirmed bookings on online events a meeting link from the event's provider:
 * one meeting per session, reused by everyone in it, moved on reschedule, deleted when the last booking leaves.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Interfaces\Meeting_Provider_Interface;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;
use WP_Error;

/**
 * Meeting Service class
 *
 * The meeting lives in `booking_meta.meeting` on every booking in the session,
 * so finding a session's meeting is a look at that date's bookings.
 *
 * @since PBOOKING_SINCE
 */
class Meeting_Service {

    /**
     * Booking repository.
     *
     * @var Booking_Repository
     */
    private $booking_repository;

    /**
     * Event repository.
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Built-in providers, before the filter.
     *
     * @var Meeting_Provider_Interface[]
     */
    private $default_providers;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking_Repository           $booking_repository Booking repository.
     * @param Event_Repository             $event_repository   Event repository.
     * @param Meeting_Provider_Interface[] $providers          Built-in providers.
     */
    public function __construct( Booking_Repository $booking_repository, Event_Repository $event_repository, array $providers ) {
        $this->booking_repository = $booking_repository;
        $this->event_repository   = $event_repository;
        $this->default_providers  = $providers;
    }

    /**
     * Hook into the booking lifecycle, before the emails (priority 10) so they carry the link.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function register(): void {
        add_action( 'nemtly_booking_event_booking_confirmed', [ $this, 'on_confirmed' ], 5 );
        add_action( 'nemtly_booking_event_booking_cancelled', [ $this, 'on_left' ], 5 );
        add_action( 'nemtly_booking_event_booking_rejected', [ $this, 'on_left' ], 5 );
        add_action( 'nemtly_booking_event_booking_rescheduled', [ $this, 'on_rescheduled' ], 5, 2 );
        add_filter( 'nemtly_google_calendar_event', [ $this, 'add_link_to_synced_event' ], 10, 2 );
        add_action( 'admin_notices', [ $this, 'paused_notice' ] );
    }

    /**
     * Warn on Nemtly screens when events use a provider that can't create links now.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function paused_notice(): void {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! current_user_can( 'manage_options' ) || ! $screen || false === strpos( (string) $screen->id, 'nemtly' ) ) {
            return;
        }

        foreach ( $this->providers() as $provider ) {
            if ( $provider->is_available() ) {
                continue;
            }
            $in_use = get_posts(
                [
                    'post_type'      => 'nemtly_event',
                    'post_status'    => 'publish',
                    'fields'         => 'ids',
                    'posts_per_page' => 1,
                    'meta_key'       => \NemtlyBooking\Core\Event_Creator::META_MEETING_PROVIDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, Nemtly screens only.
                    'meta_value'     => $provider->get_id(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one row, Nemtly screens only.
                ]
            );
            if ( $in_use ) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html(
                        sprintf(
                            /* translators: %s: provider name, e.g. Google Meet */
                            __( '%s links paused: reconnect Google Calendar under Settings → Integrations. New bookings won\'t get a link until you do; links already sent keep working.', 'nemtly-booking' ),
                            $provider->get_label()
                        )
                    )
                );
            }
        }
    }

    /**
     * Registered providers, keyed by ID.
     *
     * @since PBOOKING_SINCE
     *
     * @return Meeting_Provider_Interface[]
     */
    public function providers(): array {
        $providers = [];
        foreach ( $this->default_providers as $provider ) {
            $providers[ $provider->get_id() ] = $provider;
        }

        /**
         * Filters the meeting providers events can choose.
         *
         * @since PBOOKING_SINCE
         *
         * @param Meeting_Provider_Interface[] $providers Providers keyed by ID.
         */
        $providers = (array) apply_filters( 'nemtly_booking_meeting_providers', $providers );

        return array_filter(
            $providers,
            function ( $provider ) {
                return $provider instanceof Meeting_Provider_Interface;
            }
        );
    }

    /**
     * Which bookings share one meeting. Pure apart from the filter.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     * @param Event   $event   Event.
     *
     * @return string
     */
    public static function session_key( Booking $booking, Event $event ): string {
        switch ( $event->get_event_type() ) {
            case Status::EVENT_TYPE_ONE_ON_ONE:
                $key = 'booking:' . $booking->get_id();
                break;
            case Status::EVENT_TYPE_GROUP:
                $key = implode( '|', [ $event->get_id(), $booking->get_booking_date(), (string) $booking->get_booking_start(), (int) $booking->get_staff_id() ] );
                break;
            default:
                $key = $event->get_id() . '|' . $booking->get_booking_date();
        }

        /**
         * Filters how bookings group into one meeting.
         *
         * @since PBOOKING_SINCE
         *
         * @param string  $key     Session key.
         * @param Booking $booking Booking.
         * @param Event   $event   Event.
         */
        return (string) apply_filters( 'nemtly_booking_meeting_session_key', $key, $booking, $event );
    }

    /**
     * A booking was confirmed: join its session's meeting, or create it.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data.
     *
     * @return void
     */
    public function on_confirmed( $booking_data ): void {
        $booking = $this->booking_repository->find( (int) ( $booking_data['id'] ?? 0 ) );
        if ( $booking && empty( $booking->get_booking_meta()['meeting'] ) ) {
            $this->attach( $booking );
        }
    }

    /**
     * A booking was cancelled or rejected: delete its meeting if nobody else is in it.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data.
     *
     * @return void
     */
    public function on_left( $booking_data ): void {
        $booking = new Booking( $booking_data );
        $meeting = $booking->get_booking_meta()['meeting'] ?? null;
        if ( is_array( $meeting ) ) {
            $this->release( $meeting, $booking );
        }
    }

    /**
     * A booking moved: one-on-one meetings move with it; shared ones are left and the new session joined.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data after the move.
     * @param array $previous     Booking data before the move.
     *
     * @return void
     */
    public function on_rescheduled( $booking_data, $previous ): void {
        $booking = $this->booking_repository->find( (int) ( $booking_data['id'] ?? 0 ) );
        $event   = $booking ? $this->event_repository->find( $booking->get_event_id() ) : null;
        $meeting = $booking ? ( $booking->get_booking_meta()['meeting'] ?? null ) : null;
        if ( ! $booking || ! $event ) {
            return;
        }

        if ( is_array( $meeting ) ) {
            $provider = $this->providers()[ $meeting['provider'] ?? '' ] ?? null;

            // Same session (a one-on-one booking is its own): move the meeting to the new time.
            if ( ( $meeting['session_key'] ?? '' ) === self::session_key( $booking, $event ) ) {
                if ( $provider ) {
                    try {
                        $this->save_meeting( $booking, $provider->update( $meeting, $event, $booking ) + [ 'session_key' => $meeting['session_key'] ] );
                    } catch ( \Exception $e ) {
                        error_log( 'Nemtly meeting update failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- integration failures are logged, never shown to customers.
                    }
                }
                return;
            }

            $meta = $booking->get_booking_meta();
            unset( $meta['meeting'] );
            $booking->set_booking_meta( $meta );
            $this->booking_repository->update( $booking );
            $this->release( $meeting, new Booking( (array) $previous ) );
        }

        if ( $booking->is_confirmed() ) {
            $this->attach( $booking );
        }
    }

    /**
     * Give a confirmed booking its session's meeting. Used by the hooks and the admin "Create link".
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return array|WP_Error|null The meeting, an error from the provider, or null when the event has no provider.
     */
    public function attach( Booking $booking ) {
        $event    = $this->event_repository->find( $booking->get_event_id() );
        $provider = $event ? ( $this->providers()[ $event->get_meeting_provider() ] ?? null ) : null;
        if ( ! $provider || ! $booking->is_confirmed() ) {
            return null;
        }

        $key  = self::session_key( $booking, $event );
        $lock = null;

        try {
            // Two bookings confirmed at once in one session must share one meeting.
            $lock    = $this->booking_repository->acquire_lock( 'meeting|' . $key );
            $meeting = $this->find_session_meeting( $booking, $event, $key );
            if ( ! $meeting ) {
                $meeting = $provider->create( $event, $booking ) + [ 'session_key' => $key ];

                /**
                 * Fires after a meeting is created for a session.
                 *
                 * @since PBOOKING_SINCE
                 *
                 * @param array   $meeting Meeting.
                 * @param Booking $booking The booking that started the session.
                 * @param Event   $event   Event.
                 */
                do_action( 'nemtly_booking_meeting_created', $meeting, $booking, $event );
            }
            $this->save_meeting( $booking, $meeting );
        } catch ( \Exception $e ) {
            error_log( 'Nemtly meeting create failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- integration failures are logged, never shown to customers.
            $meeting = new WP_Error( 'meeting_failed', __( 'The meeting link could not be created. Check the Google connection and try again.', 'nemtly-booking' ), [ 'status' => 502 ] );
        } finally {
            if ( $lock ) {
                $this->booking_repository->release_capacity_lock( $lock );
            }
        }

        return $meeting;
    }

    /**
     * Put the session's Meet link on the booking's own synced Google entry.
     *
     * @since PBOOKING_SINCE
     *
     * @param \Google\Service\Calendar\Event $google_event Synced event.
     * @param Booking                        $booking      Booking (as passed to the hook; re-read for the meeting).
     *
     * @return \Google\Service\Calendar\Event
     */
    public function add_link_to_synced_event( $google_event, $booking ) {
        $fresh = $booking instanceof Booking ? $this->booking_repository->find( $booking->get_id() ) : null;
        $url   = $fresh ? (string) ( $fresh->get_booking_meta()['meeting']['url'] ?? '' ) : '';
        if ( '' !== $url ) {
            $google_event->setLocation( $url );
            /* translators: %s: meeting URL */
            $google_event->setDescription( trim( $google_event->getDescription() . "\n" . sprintf( __( 'Join: %s', 'nemtly-booking' ), $url ) ) );
        }

        return $google_event;
    }

    /**
     * The meeting another confirmed booking in the session already has.
     *
     * @param Booking $booking Booking.
     * @param Event   $event   Event.
     * @param string  $key     Session key.
     *
     * @return array|null
     */
    private function find_session_meeting( Booking $booking, Event $event, string $key ): ?array {
        foreach ( $this->session_bookings( $booking, $event, $key ) as $other ) {
            $meeting = $other->get_booking_meta()['meeting'] ?? null;
            if ( is_array( $meeting ) && ( $meeting['provider'] ?? '' ) === $event->get_meeting_provider() ) {
                return $meeting;
            }
        }

        return null;
    }

    /**
     * Delete a meeting when no other confirmed booking still uses it.
     *
     * @param array   $meeting Meeting the booking had.
     * @param Booking $booking The booking that left (its old date and time).
     *
     * @return void
     */
    private function release( array $meeting, Booking $booking ): void {
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( $event ) {
            foreach ( $this->session_bookings( $booking, $event, (string) ( $meeting['session_key'] ?? '' ) ) as $other ) {
                if ( ( $other->get_booking_meta()['meeting']['external_id'] ?? null ) === ( $meeting['external_id'] ?? '' ) ) {
                    return;
                }
            }
        }

        $provider = $this->providers()[ $meeting['provider'] ?? '' ] ?? null;
        if ( $provider ) {
            $provider->delete( $meeting );
        }

        /**
         * Fires after the last booking leaves a session and its meeting is deleted.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $meeting Meeting.
         */
        do_action( 'nemtly_booking_meeting_deleted', $meeting );
    }

    /**
     * Other confirmed bookings in the same session.
     *
     * @param Booking $booking Booking (excluded).
     * @param Event   $event   Event.
     * @param string  $key     Session key.
     *
     * @return Booking[]
     */
    private function session_bookings( Booking $booking, Event $event, string $key ): array {
        $others = [];
        foreach ( $this->booking_repository->find_bookings_for_date( $event->get_id(), $booking->get_booking_date() ) as $other ) {
            if ( $other->get_id() !== $booking->get_id() && $other->is_confirmed() && self::session_key( $other, $event ) === $key ) {
                $others[] = $other;
            }
        }

        return $others;
    }

    /**
     * Store the meeting on the booking.
     *
     * @param Booking $booking Booking.
     * @param array   $meeting Meeting.
     *
     * @return void
     */
    private function save_meeting( Booking $booking, array $meeting ): void {
        $meta            = $booking->get_booking_meta();
        $meta['meeting'] = $meeting + [ 'created_at' => current_time( 'mysql', true ) ];
        $booking->set_booking_meta( $meta );
        $this->booking_repository->update( $booking );
    }
}
