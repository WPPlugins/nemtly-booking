<?php
/**
 * DESCRIPTION: Builds RFC 5545 calendar files (.ics) and add-to-calendar links for bookings,
 * and attaches the file to customer booking emails through nemtly_booking_email_attachments.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;

/**
 * Ics Service
 *
 * @since PBOOKING_SINCE
 */
class Ics_Service {

    /**
     * Email types that carry a calendar file by default.
     *
     * The pending "received" email (booking_confirmation) is left out on
     * purpose: the booking isn't locked in yet.
     */
    const ATTACH_TYPES = [ 'booking_confirmed', 'booking_rescheduled', 'booking_cancelled' ];

    /**
     * Temp files written for attachments, deleted at shutdown.
     *
     * @var string[]
     */
    private $temp_files = [];

    /**
     * Hook the attachment into plugin emails.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function register() {
        add_filter( 'nemtly_booking_email_attachments', [ $this, 'attach_to_email' ], 10, 4 );
    }

    /**
     * Add booking.ics to customer emails about a confirmed, moved or cancelled booking.
     *
     * The file is written to a temp path because every mail transport honours
     * wp_mail()'s $attachments, including API-based ones that skip PHPMailer.
     * A write failure skips the attachment; the email still goes out.
     *
     * @since PBOOKING_SINCE
     *
     * @param string[] $attachments File paths to attach.
     * @param string   $type        Email type key.
     * @param Booking  $booking     The booking the email is about.
     * @param Event    $event       The booked event.
     *
     * @return string[] File paths to attach.
     */
    public function attach_to_email( $attachments, $type, $booking, $event ) {
        $settings = get_option( 'nemtly_booking_settings', [] );
        $enabled  = ! isset( $settings['email_attach_ics'] ) || (bool) $settings['email_attach_ics'];

        /**
         * Filters whether an email gets the booking's calendar file.
         *
         * @since PBOOKING_SINCE
         *
         * @param bool    $attach  Default: on for confirmed, rescheduled and cancelled emails when the setting is on.
         * @param string  $type    Email type key, e.g. booking_confirmed or admin_notification.
         * @param Booking $booking The booking the email is about.
         */
        if ( ! apply_filters( 'nemtly_booking_ics_attach', $enabled && in_array( $type, self::ATTACH_TYPES, true ), $type, $booking ) ) {
            return $attachments;
        }

        $method = Status::BOOKING_CANCELLED === $booking->get_booking_status() ? 'CANCEL' : 'REQUEST';
        $ics    = $this->build( $this->get_event_props( $booking, $event ), $method );

        $dir  = get_temp_dir() . 'nemtly-' . wp_generate_password( 12, false );
        $path = $dir . '/booking.ics';

        // phpcs:disable WordPress.WP.AlternativeFunctions -- A throwaway temp file; WP_Filesystem may need credentials.
        if ( ! wp_mkdir_p( $dir ) || false === file_put_contents( $path, $ics ) ) {
            error_log( 'Nemtly booking: could not write calendar attachment to ' . $dir ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return $attachments;
        }
        // phpcs:enable WordPress.WP.AlternativeFunctions

        if ( empty( $this->temp_files ) ) {
            add_action( 'shutdown', [ $this, 'delete_temp_files' ] );
        }
        $this->temp_files[] = $path;

        $attachments[] = $path;

        return $attachments;
    }

    /**
     * Delete the attachment files written during this request.
     *
     * @since PBOOKING_SINCE
     *
     * @return void
     */
    public function delete_temp_files() {
        foreach ( $this->temp_files as $path ) {
            wp_delete_file( $path );
            @rmdir( dirname( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best-effort cleanup of an empty temp dir.
        }

        $this->temp_files = [];
    }

    /**
     * Collect the calendar entry fields for a booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The booking.
     * @param Event   $event   The booked event.
     *
     * @return array Fields for build(): uid, summary, start, end, all_day, location, description,
     *               organizer_name, organizer_email, attendee_name, attendee_email, sequence, cancelled.
     */
    public function get_event_props( Booking $booking, Event $event ): array {
        $times = self::get_times( $booking, $event, wp_timezone_string() );
        $meta  = $booking->get_booking_meta();

        $meeting_url = ! empty( $meta['meeting']['url'] ) ? (string) $meta['meeting']['url'] : $event->get_virtual_url();
        $location    = '' !== $meeting_url ? $meeting_url : $event->get_location();

        $description = [];
        if ( ! empty( $meta['staff_name'] ) ) {
            /* translators: %s: staff member name */
            $description[] = sprintf( __( 'With: %s', 'nemtly-booking' ), $meta['staff_name'] );
        }
        if ( '' !== $meeting_url ) {
            /* translators: %s: online meeting URL */
            $description[] = sprintf( __( 'Join: %s', 'nemtly-booking' ), $meeting_url );
        }
        /* translators: %s: booking reference UUID */
        $description[] = sprintf( __( 'Booking reference: %s', 'nemtly-booking' ), $booking->get_booking_uuid() );

        $manage_url = $this->get_manage_url();
        if ( '' !== $manage_url ) {
            /* translators: %s: customer dashboard URL */
            $description[] = sprintf( __( 'Manage your booking: %s', 'nemtly-booking' ), $manage_url );
        }

        $props = [
            'uid'             => $booking->get_booking_uuid() . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
            'summary'         => $event->get_title(),
            'start'           => $times['start'],
            'end'             => $times['end'],
            'all_day'         => $times['all_day'],
            'location'        => $location,
            'description'     => implode( "\n", $description ),
            'organizer_name'  => get_bloginfo( 'name' ),
            'organizer_email' => get_option( 'admin_email' ),
            'attendee_name'   => $booking->get_attendee_name(),
            'attendee_email'  => $booking->get_attendee_email(),
            'sequence'        => (int) ( $meta['calendar_sequence'] ?? 0 ),
            'cancelled'       => Status::BOOKING_CANCELLED === $booking->get_booking_status(),
        ];

        /**
         * Filters the calendar entry fields before the .ics file or links are built.
         *
         * @since PBOOKING_SINCE
         *
         * @param array   $props   Fields, see Ics_Service::get_event_props().
         * @param Booking $booking The booking.
         * @param Event   $event   The booked event.
         */
        return apply_filters( 'nemtly_booking_ics_event', $props, $booking, $event );
    }

    /**
     * Work out when a booking starts and ends, in UTC.
     *
     * Booking and event times are wall-clock times in the event's timezone.
     * Slot bookings use booking_start/booking_end. Date-based bookings (single
     * events and each session of a recurring one) take the event's start time
     * on the booked date and keep the event's own length. With no time at all
     * the entry is an all-day one.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking     The booking.
     * @param Event   $event       The booked event.
     * @param string  $fallback_tz Timezone to use when the event has none.
     *
     * @return array [ 'start' => 'Ymd\THis\Z' or 'Ymd', 'end' => same, 'all_day' => bool ]
     */
    public static function get_times( Booking $booking, Event $event, string $fallback_tz ): array {
        $tz_name = '' !== $event->get_timezone() ? $event->get_timezone() : $fallback_tz;

        try {
            $tz = new \DateTimeZone( '' !== $tz_name ? $tz_name : 'UTC' );
        } catch ( \Exception $e ) {
            $tz = new \DateTimeZone( 'UTC' );
        }
        $utc  = new \DateTimeZone( 'UTC' );
        $date = '' !== (string) $booking->get_booking_date() ? $booking->get_booking_date() : $event->get_date();

        if ( $booking->get_booking_start() ) {
            $start = new \DateTimeImmutable( $booking->get_booking_start(), $tz );
            $end   = $booking->get_booking_end()
                ? new \DateTimeImmutable( $booking->get_booking_end(), $tz )
                : $start->modify( '+' . $event->get_duration() . ' minutes' );
        } elseif ( '' !== $event->get_time() ) {
            $start = new \DateTimeImmutable( $date . ' ' . $event->get_time(), $tz );

            $event_start = new \DateTimeImmutable( $event->get_date() . ' ' . $event->get_time(), $tz );
            $end_date    = '' !== $event->get_end_date() ? $event->get_end_date() : $event->get_date();
            $length      = '' !== $event->get_end_time()
                ? ( new \DateTimeImmutable( $end_date . ' ' . $event->get_end_time(), $tz ) )->getTimestamp() - $event_start->getTimestamp()
                : 0;
            if ( $length <= 0 ) {
                $length = $event->get_duration() * 60;
            }

            $end = $start->modify( '+' . $length . ' seconds' );
        } else {
            // All-day: DTEND is exclusive, so it is the day after the last day.
            $last = '' !== $event->get_end_date() && $event->get_end_date() > $event->get_date() ? $event->get_end_date() : $date;

            return [
                'start'   => gmdate( 'Ymd', strtotime( $date . ' 00:00:00 UTC' ) ),
                'end'     => gmdate( 'Ymd', strtotime( $last . ' 00:00:00 UTC +1 day' ) ),
                'all_day' => true,
            ];
        }

        return [
            'start'   => $start->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
            'end'     => $end->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
            'all_day' => false,
        ];
    }

    /**
     * Build the text of an .ics file.
     *
     * Pure: no WordPress calls, so it can be unit-tested directly.
     *
     * @since PBOOKING_SINCE
     *
     * @param array  $props  Fields from get_event_props().
     * @param string $method `REQUEST` to add or update the entry, `CANCEL` to remove it.
     *
     * @return string RFC 5545 calendar text with CRLF line endings.
     */
    public function build( array $props, string $method = 'REQUEST' ): string {
        $cancel = 'CANCEL' === $method;
        $date   = ! empty( $props['all_day'] ) ? ';VALUE=DATE' : '';

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Nemtly Booking//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:' . ( $cancel ? 'CANCEL' : 'REQUEST' ),
            'BEGIN:VEVENT',
            'UID:' . self::escape( $props['uid'] ?? '' ),
            'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
            'DTSTART' . $date . ':' . ( $props['start'] ?? '' ),
            'DTEND' . $date . ':' . ( $props['end'] ?? '' ),
            'SEQUENCE:' . (int) ( $props['sequence'] ?? 0 ),
            'STATUS:' . ( $cancel ? 'CANCELLED' : 'CONFIRMED' ),
            'SUMMARY:' . self::escape( $props['summary'] ?? '' ),
        ];

        if ( ! empty( $props['location'] ) ) {
            $lines[] = 'LOCATION:' . self::escape( $props['location'] );
        }
        if ( ! empty( $props['description'] ) ) {
            $lines[] = 'DESCRIPTION:' . self::escape( $props['description'] );
        }
        if ( ! empty( $props['organizer_email'] ) ) {
            $lines[] = 'ORGANIZER;CN=' . self::quote( $props['organizer_name'] ?? '' ) . ':mailto:' . $props['organizer_email'];
        }
        if ( ! empty( $props['attendee_email'] ) ) {
            $lines[] = 'ATTENDEE;CN=' . self::quote( $props['attendee_name'] ?? '' ) . ';ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:' . $props['attendee_email'];
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode( "\r\n", array_map( [ self::class, 'fold' ], $lines ) ) . "\r\n";
    }

    /**
     * Add-to-calendar links for a booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The booking.
     * @param Event   $event   The booked event.
     *
     * @return array [ 'google' => url, 'outlook' => url, 'ics' => signed download url ]
     */
    public function get_calendar_links( Booking $booking, Event $event ): array {
        $props = $this->get_event_props( $booking, $event );

        if ( $props['all_day'] ) {
            $outlook_start = substr( $props['start'], 0, 4 ) . '-' . substr( $props['start'], 4, 2 ) . '-' . substr( $props['start'], 6, 2 );
            $outlook_end   = substr( $props['end'], 0, 4 ) . '-' . substr( $props['end'], 4, 2 ) . '-' . substr( $props['end'], 6, 2 );
        } else {
            $outlook_start = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $props['start'] ) );
            $outlook_end   = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $props['end'] ) );
        }

        return [
            'google'  => add_query_arg(
                rawurlencode_deep(
                    [
                        'action'   => 'TEMPLATE',
                        'text'     => $props['summary'],
                        'dates'    => $props['start'] . '/' . $props['end'],
                        'location' => $props['location'],
                        'details'  => $props['description'],
                    ]
                ),
                'https://calendar.google.com/calendar/render'
            ),
            'outlook' => add_query_arg(
                rawurlencode_deep(
                    [
                        'path'     => '/calendar/action/compose',
                        'rru'      => 'addevent',
                        'subject'  => $props['summary'],
                        'startdt'  => $outlook_start,
                        'enddt'    => $outlook_end,
                        'allday'   => $props['all_day'] ? 'true' : 'false',
                        'location' => $props['location'],
                        'body'     => $props['description'],
                    ]
                ),
                'https://outlook.live.com/calendar/0/deeplink/compose'
            ),
            'ics'     => $this->get_download_url( $booking ),
        ];
    }

    /**
     * Signed URL that downloads the booking's .ics file.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The booking.
     *
     * @return string URL.
     */
    public function get_download_url( Booking $booking ): string {
        return add_query_arg(
            'sig',
            self::sign( $booking->get_booking_uuid() ),
            rest_url( 'nemtly-booking/v1/bookings/uuid/' . $booking->get_booking_uuid() . '/ics' )
        );
    }

    /**
     * Signature that authorises downloading a booking's .ics file.
     *
     * The file carries the customer's name and email, so knowing the UUID
     * alone is not enough.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $uuid Booking UUID.
     *
     * @return string Hex HMAC.
     */
    public static function sign( string $uuid ): string {
        return hash_hmac( 'sha256', 'ics|' . $uuid, wp_salt( 'auth' ) );
    }

    /**
     * Customer dashboard URL for the "Manage your booking" line, if a page is set.
     *
     * @since PBOOKING_SINCE
     *
     * @return string URL, or '' when no dashboard page is configured.
     */
    private function get_manage_url(): string {
        $settings = get_option( 'nemtly_booking_settings', [] );
        $page_id  = (int) ( $settings['dashboard_page_id'] ?? 0 );
        $url      = $page_id > 0 ? get_permalink( $page_id ) : '';

        return $url ? (string) $url : '';
    }

    /**
     * Escape a TEXT value (RFC 5545 §3.3.11).
     *
     * @since PBOOKING_SINCE
     *
     * @param string $text Raw text.
     *
     * @return string Escaped text.
     */
    private static function escape( string $text ): string {
        $text = str_replace( [ '\\', ';', ',' ], [ '\\\\', '\\;', '\\,' ], $text );

        return str_replace( [ "\r\n", "\r", "\n" ], '\\n', $text );
    }

    /**
     * Quote a parameter value such as CN (RFC 5545 §3.2), which can't hold double quotes.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $value Raw value.
     *
     * @return string Quoted value.
     */
    private static function quote( string $value ): string {
        return '"' . str_replace( [ '"', "\r", "\n" ], [ "'", ' ', ' ' ], $value ) . '"';
    }

    /**
     * Fold a content line at 75 octets without splitting a UTF-8 character (RFC 5545 §3.1).
     *
     * @since PBOOKING_SINCE
     *
     * @param string $line Unfolded line.
     *
     * @return string Folded line, continuation lines starting with a space.
     */
    private static function fold( string $line ): string {
        if ( strlen( $line ) <= 75 ) {
            return $line;
        }

        $parts  = [];
        $limit  = 75;
        $length = strlen( $line );
        while ( $length > $limit ) {
            $chunk   = mb_strcut( $line, 0, $limit, 'UTF-8' );
            $parts[] = $chunk;
            $line    = substr( $line, strlen( $chunk ) );
            $length  = strlen( $line );
            $limit   = 74; // Continuation lines spend one octet on the leading space.
        }
        $parts[] = $line;

        return implode( "\r\n ", $parts );
    }
}
