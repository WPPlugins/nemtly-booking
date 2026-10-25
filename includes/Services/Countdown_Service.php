<?php
/**
 * DESCRIPTION: Countdown Service — resolves the next start time of an event and renders the
 * DESCRIPTION: countdown markup shared by the nemtly/event-countdown block and [nemtly_countdown].
 *
 * @package NemtlyBooking\Services
 * @since   PBOOKING_SINCE
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Event_Creator;

/**
 * Countdown Service class
 *
 * @since PBOOKING_SINCE
 */
class Countdown_Service {

    /**
     * Allowed display styles.
     *
     * @var string[]
     */
    const STYLES = [ 'card', 'inline', 'minimal' ];

    /**
     * Pick the start timestamp the countdown should aim at.
     *
     * Returns the first occurrence that has not started yet. When every
     * occurrence is in the past the last one is returned, so callers can tell
     * the event is over. Non-recurring events pass no $dates and get $first_start.
     *
     * @since PBOOKING_SINCE
     *
     * @param int           $now         Current Unix timestamp.
     * @param int           $first_start Start timestamp of the event itself.
     * @param string[]      $dates       Occurrence dates (Y-m-d) in the event timezone.
     * @param string        $time        Local start time (H:i) applied to each date.
     * @param \DateTimeZone $tz          Event timezone.
     *
     * @return int Unix timestamp.
     */
    public static function resolve_next_start( $now, $first_start, array $dates, $time, \DateTimeZone $tz ) {
        $best = $first_start;

        foreach ( $dates as $date ) {
            try {
                $candidate = ( new \DateTime( $date . ' ' . ( $time ? $time : '00:00' ), $tz ) )->getTimestamp();
            } catch ( \Exception $e ) {
                continue;
            }

            if ( $candidate >= $now ) {
                return $candidate;
            }

            $best = max( $best, $candidate );
        }

        return ( $first_start >= $now ) ? $first_start : $best;
    }

    /**
     * Split a number of seconds into days, hours, minutes and seconds.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $seconds Remaining seconds (negative values count as zero).
     *
     * @return int[] Keys: days, hours, minutes, seconds.
     */
    public static function split_remaining( $seconds ) {
        $seconds = max( 0, (int) $seconds );

        return [
            'days'    => intdiv( $seconds, 86400 ),
            'hours'   => intdiv( $seconds % 86400, 3600 ),
            'minutes' => intdiv( $seconds % 3600, 60 ),
            'seconds' => $seconds % 60,
        ];
    }

    /**
     * Get the timestamp the countdown for an event aims at.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $event_id Event post ID.
     *
     * @return int|null Unix timestamp, or null when the event has no fixed start.
     */
    public function get_start_timestamp( $event_id ) {
        $date_utc = get_post_meta( $event_id, Event_Creator::META_EVENT_DATE_UTC, true );
        $time_utc = get_post_meta( $event_id, Event_Creator::META_EVENT_TIME_UTC, true );

        if ( empty( $date_utc ) ) {
            return null;
        }

        try {
            $first_start = ( new \DateTime( $date_utc . ' ' . ( $time_utc ? $time_utc : '00:00' ), new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
        } catch ( \Exception $e ) {
            return null;
        }

        $pattern = get_post_meta( $event_id, Event_Creator::META_RECURRENCE_PATTERN, true );
        if ( empty( $pattern ) || 'none' === $pattern ) {
            return $first_start;
        }

        $timezone = get_post_meta( $event_id, Event_Creator::META_EVENT_TIMEZONE, true );
        try {
            $tz = new \DateTimeZone( $timezone ? $timezone : wp_timezone_string() );
        } catch ( \Exception $e ) {
            $tz = wp_timezone();
        }

        $now       = time();
        $instances = ( new Recurrence_Calculator() )->generate_virtual_instances(
            $event_id,
            wp_date( 'Y-m-d', $now - DAY_IN_SECONDS, $tz ),
            wp_date( 'Y-m-d', $now + YEAR_IN_SECONDS, $tz )
        );
        $dates     = array_map(
            function ( $instance ) {
                return $instance->get_datetime()->format( 'Y-m-d' );
            },
            array_values( $instances )
        );

        return self::resolve_next_start(
            $now,
            $first_start,
            array_filter( $dates ),
            get_post_meta( $event_id, Event_Creator::META_EVENT_TIME, true ),
            $tz
        );
    }

    /**
     * Render the countdown markup for an event.
     *
     * @since PBOOKING_SINCE
     *
     * @param int   $event_id Event post ID.
     * @param array $args     Display options: style, showSeconds, showLabels, endMessage, hideWhenPast.
     *
     * @return string HTML, or an empty string when there is nothing to show.
     */
    public function render( $event_id, array $args = [] ) {
        $event_id = absint( $event_id );

        if ( ! $event_id || 'nemtly_event' !== get_post_type( $event_id ) || 'publish' !== get_post_status( $event_id ) ) {
            return '';
        }

        $args = wp_parse_args(
            $args,
            [
                'style'        => 'card',
                'showSeconds'  => true,
                'showLabels'   => true,
                'endMessage'   => __( 'Event Started!', 'nemtly-booking' ),
                'hideWhenPast' => false,
            ]
        );

        $style = in_array( $args['style'], self::STYLES, true ) ? $args['style'] : 'card';
        $start = $this->get_start_timestamp( $event_id );
        if ( null === $start ) {
            return '';
        }

        $remaining = $start - time();
        $classes   = 'nemtly-countdown nemtly-countdown--' . $style;

        if ( $remaining <= 0 ) {
            if ( $args['hideWhenPast'] ) {
                return '';
            }

            return sprintf(
                '<div class="%1$s nemtly-countdown--ended"><span class="nemtly-countdown__end">%2$s</span></div>',
                esc_attr( $classes ),
                esc_html( $args['endMessage'] )
            );
        }

        $parts = self::split_remaining( $remaining );
        $units = [
            'days'    => [ __( 'Days', 'nemtly-booking' ), _x( 'd', 'days abbreviation', 'nemtly-booking' ) ],
            'hours'   => [ __( 'Hours', 'nemtly-booking' ), _x( 'h', 'hours abbreviation', 'nemtly-booking' ) ],
            'minutes' => [ __( 'Mins', 'nemtly-booking' ), _x( 'm', 'minutes abbreviation', 'nemtly-booking' ) ],
            'seconds' => [ __( 'Secs', 'nemtly-booking' ), _x( 's', 'seconds abbreviation', 'nemtly-booking' ) ],
        ];
        if ( ! $args['showSeconds'] ) {
            unset( $units['seconds'] );
        }

        $items = '';
        foreach ( $units as $key => $labels ) {
            $items .= sprintf(
                '<span class="nemtly-countdown__unit"><span class="nemtly-countdown__value" data-unit="%1$s">%2$s</span>%3$s</span>',
                esc_attr( $key ),
                esc_html( str_pad( (string) $parts[ $key ], 2, '0', STR_PAD_LEFT ) ),
                $this->label_markup( $style, $args['showLabels'], $labels )
            );
        }

        return sprintf(
            '<div class="%1$s" role="group" aria-label="%2$s" data-start="%3$d" data-show-seconds="%4$d" data-end-message="%5$s" data-hide-when-past="%6$d"><div class="nemtly-countdown__units" aria-live="off">%7$s</div></div>',
            esc_attr( $classes ),
            esc_attr( $this->accessible_label( $parts ) ),
            (int) $start,
            $args['showSeconds'] ? 1 : 0,
            esc_attr( $args['endMessage'] ),
            $args['hideWhenPast'] ? 1 : 0,
            $items
        );
    }

    /**
     * Build the label markup of one unit for the chosen style.
     *
     * @since PBOOKING_SINCE
     *
     * @param string   $style       Display style.
     * @param bool     $show_labels Whether labels are enabled.
     * @param string[] $labels      Long and abbreviated label.
     *
     * @return string HTML.
     */
    private function label_markup( $style, $show_labels, array $labels ) {
        if ( 'inline' === $style ) {
            return '<span class="nemtly-countdown__label">' . esc_html( $labels[1] ) . '</span>';
        }

        return $show_labels ? '<span class="nemtly-countdown__label">' . esc_html( $labels[0] ) . '</span>' : '';
    }

    /**
     * Build the static accessible label, e.g. "Starts in 3 days".
     *
     * @since PBOOKING_SINCE
     *
     * @param int[] $parts Remaining time as returned by split_remaining().
     *
     * @return string Label.
     */
    private function accessible_label( array $parts ) {
        if ( $parts['days'] > 0 ) {
            /* translators: %s: number of days, e.g. "3 days". */
            return sprintf( __( 'Starts in %s', 'nemtly-booking' ), sprintf( _n( '%d day', '%d days', $parts['days'], 'nemtly-booking' ), $parts['days'] ) );
        }

        if ( $parts['hours'] > 0 ) {
            /* translators: %s: number of hours, e.g. "5 hours". */
            return sprintf( __( 'Starts in %s', 'nemtly-booking' ), sprintf( _n( '%d hour', '%d hours', $parts['hours'], 'nemtly-booking' ), $parts['hours'] ) );
        }

        /* translators: %s: number of minutes, e.g. "12 minutes". */
        return sprintf( __( 'Starts in %s', 'nemtly-booking' ), sprintf( _n( '%d minute', '%d minutes', $parts['minutes'], 'nemtly-booking' ), $parts['minutes'] ) );
    }
}
