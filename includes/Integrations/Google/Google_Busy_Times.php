<?php
/**
 * DESCRIPTION: Reads Busy entries from Google Calendar (the site account, or a staff member's own)
 * and answers the nemtly_booking_busy_times filter so overlapping slots are hidden.
 *
 * @package NemtlyBooking\Integrations\Google
 */

namespace NemtlyBooking\Integrations\Google;

use Google\Service\Calendar;

/**
 * Google busy times.
 *
 * Uses events.list rather than freebusy so Nemtly's own entries (tagged with
 * the private extended property `nemtly`) aren't counted twice.
 *
 * @since PBOOKING_SINCE
 */
class Google_Busy_Times {

    /**
     * Private extended property set on every event Nemtly creates in Google.
     */
    const OWN_EVENT_PROPERTY = 'nemtly';

    /**
     * Transient set when Google couldn't be read, for the admin notice.
     */
    const ERROR_TRANSIENT = 'nemtly_gcal_busy_error';

    /**
     * How long busy times are cached per account and day.
     */
    const CACHE_SECONDS = 300; // 5 minutes

    /**
     * OAuth provider.
     *
     * @var Google_OAuth_Provider
     */
    private $oauth_provider;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Google_OAuth_Provider $oauth_provider OAuth provider.
     */
    public function __construct( Google_OAuth_Provider $oauth_provider ) {
        $this->oauth_provider = $oauth_provider;
    }

    /**
     * Hook in when busy times are switched on.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function register(): void {
        $settings = get_option( 'nemtly_booking_settings', [] );
        if ( empty( $settings['gcal_busy_enabled'] ) ) {
            return;
        }

        add_filter( 'nemtly_booking_busy_times', [ $this, 'busy_times' ], 10, 4 );
        add_action( 'admin_notices', [ $this, 'error_notice' ] );
    }

    /**
     * Add Google busy times for one account and day.
     *
     * @since PBOOKING_SINCE
     *
     * @param array  $busy    Intervals so far.
     * @param int    $user_id Staff user ID, or 0 for the site account.
     * @param string $date    Date (Y-m-d).
     * @param bool   $fresh   Skip the cache.
     *
     * @return array
     */
    public function busy_times( $busy, $user_id, $date, $fresh ) {
        $user_id = (int) $user_id;
        // A staff member who hasn't connected Google isn't blocked by anything in Google.
        if ( ! $this->oauth_provider->is_connected( $user_id ) ) {
            return $busy;
        }

        $key    = 'nemtly_busy_' . md5( $user_id . '|' . $date );
        $cached = $fresh ? false : get_transient( $key );
        if ( false === $cached ) {
            $cached = $this->fetch( $user_id, (string) $date );
            if ( null === $cached ) {
                // Google unreachable: show times as if busy times were off.
                return $busy;
            }
            set_transient( $key, $cached, self::CACHE_SECONDS );
        }

        return array_merge( (array) $busy, $cached );
    }

    /**
     * Turn Google events into busy intervals within one day. Pure.
     *
     * @since PBOOKING_SINCE
     *
     * @param array         $events Events as arrays: `start`/`end` (`dateTime` or `date`), `transparency`, `status`, `own`.
     * @param string        $date   Day (Y-m-d) in the site timezone.
     * @param \DateTimeZone $tz     Site timezone.
     *
     * @return array Intervals as [ 'start' => 'H:i', 'end' => 'H:i' ] (end '24:00' when it runs past midnight).
     */
    public static function intervals( array $events, string $date, \DateTimeZone $tz ): array {
        $day_start = new \DateTimeImmutable( $date . ' 00:00:00', $tz );
        $day_end   = $day_start->modify( '+1 day' );
        $intervals = [];

        foreach ( $events as $event ) {
            // Free entries (including Google's default for all-day events), cancelled ones and our own don't block.
            if ( 'transparent' === ( $event['transparency'] ?? '' ) || 'cancelled' === ( $event['status'] ?? '' ) || ! empty( $event['own'] ) ) {
                continue;
            }

            $start = self::moment( $event['start'] ?? [], $tz );
            $end   = self::moment( $event['end'] ?? [], $tz );
            if ( ! $start || ! $end || $end <= $day_start || $start >= $day_end ) {
                continue;
            }

            $intervals[] = [
                'start' => $start <= $day_start ? '00:00' : $start->format( 'H:i' ),
                'end'   => $end >= $day_end ? '24:00' : $end->format( 'H:i' ),
            ];
        }

        return $intervals;
    }

    /**
     * Show a notice in the admin while Google can't be read.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function error_notice(): void {
        if ( ! current_user_can( 'manage_options' ) || ! get_transient( self::ERROR_TRANSIENT ) ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__( 'Nemtly Booking couldn\'t read busy times from Google Calendar. Booking times are shown as if busy times were off until Google can be reached. Check the connection under Settings → Integrations.', 'nemtly-booking' )
        );
    }

    /**
     * Read one account's events for a day from Google.
     *
     * @param int    $user_id Staff user ID, or 0 for the site account.
     * @param string $date    Date (Y-m-d).
     *
     * @return array|null Intervals, or null when Google couldn't be read.
     */
    private function fetch( int $user_id, string $date ): ?array {
        $client = $this->oauth_provider->get_client( $user_id );
        if ( ! $client ) {
            return null;
        }

        $tz        = wp_timezone();
        $day_start = new \DateTimeImmutable( $date . ' 00:00:00', $tz );
        // The site account also checks the calendar bookings sync to; staff only their main one.
        $calendars = array_unique( [ 'primary', $this->oauth_provider->get_calendar_id( $user_id ) ] );
        $events    = [];

        try {
            $service = new Calendar( $client );
            foreach ( $calendars as $calendar_id ) {
                $page = null;
                do {
                    $result = $service->events->listEvents(
                        $calendar_id,
                        [
                            'timeMin'      => $day_start->format( \DATE_RFC3339 ),
                            'timeMax'      => $day_start->modify( '+1 day' )->format( \DATE_RFC3339 ),
                            'singleEvents' => true,
                            'maxResults'   => 250,
                            'pageToken'    => $page,
                        ]
                    );
                    foreach ( $result->getItems() as $item ) {
                        $events[] = self::to_array( $item );
                    }
                    $page = $result->getNextPageToken();
                } while ( $page );
            }
        } catch ( \Exception $e ) {
            error_log( 'Nemtly Google busy times failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- same logging as Google_Calendar_Service.
            set_transient( self::ERROR_TRANSIENT, 1, HOUR_IN_SECONDS );
            return null;
        }

        delete_transient( self::ERROR_TRANSIENT );

        return self::intervals( $events, $date, $tz );
    }

    /**
     * The fields intervals() needs from a Google event.
     *
     * @param \Google\Service\Calendar\Event $item Event.
     *
     * @return array
     */
    private static function to_array( $item ): array {
        $private = $item->getExtendedProperties() ? (array) $item->getExtendedProperties()->getPrivate() : [];

        return [
            'start'        => [
                'dateTime' => $item->getStart() ? $item->getStart()->getDateTime() : null,
                'date'     => $item->getStart() ? $item->getStart()->getDate() : null,
            ],
            'end'          => [
                'dateTime' => $item->getEnd() ? $item->getEnd()->getDateTime() : null,
                'date'     => $item->getEnd() ? $item->getEnd()->getDate() : null,
            ],
            'transparency' => (string) $item->getTransparency(),
            'status'       => (string) $item->getStatus(),
            'own'          => ! empty( $private[ self::OWN_EVENT_PROPERTY ] ),
        ];
    }

    /**
     * A Google start/end as a moment in the site timezone. All-day dates start at midnight.
     *
     * @param array         $when `dateTime` (RFC 3339) or `date` (Y-m-d).
     * @param \DateTimeZone $tz   Site timezone.
     *
     * @return \DateTimeImmutable|null
     */
    private static function moment( array $when, \DateTimeZone $tz ): ?\DateTimeImmutable {
        try {
            if ( ! empty( $when['dateTime'] ) ) {
                return ( new \DateTimeImmutable( $when['dateTime'] ) )->setTimezone( $tz );
            }
            if ( ! empty( $when['date'] ) ) {
                return new \DateTimeImmutable( $when['date'] . ' 00:00:00', $tz );
            }
        } catch ( \Exception $e ) {
            return null;
        }

        return null;
    }
}
