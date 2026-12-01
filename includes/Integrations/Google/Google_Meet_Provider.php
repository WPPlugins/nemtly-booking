<?php
/**
 * DESCRIPTION: Creates Google Meet links: one host event with a Meet conference per session, in the
 * booking's staff member's own Google account when connected, otherwise in the site's account.
 *
 * @package NemtlyBooking\Integrations\Google
 */

namespace NemtlyBooking\Integrations\Google;

use Google\Service\Calendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\EventDateTime;
use NemtlyBooking\Interfaces\Meeting_Provider_Interface;
use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;

/**
 * Google Meet provider.
 *
 * @since PBOOKING_SINCE
 */
class Google_Meet_Provider implements Meeting_Provider_Interface {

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
     * Provider ID.
     *
     * @return string
     */
    public function get_id(): string {
        return 'google_meet';
    }

    /**
     * Name shown in the event wizard.
     *
     * @return string
     */
    public function get_label(): string {
        return __( 'Google Meet', 'nemtly-booking' );
    }

    /**
     * Available when the site's Google account is connected.
     *
     * @return bool
     */
    public function is_available(): bool {
        return $this->oauth_provider->is_connected();
    }

    /**
     * Create a host event with a Meet conference for the booking's session.
     *
     * @param Event   $event   Event.
     * @param Booking $booking First confirmed booking in the session.
     *
     * @return array Meeting.
     * @throws \Exception When Google isn't connected or returns no link.
     */
    public function create( Event $event, Booking $booking ): array {
        $account = $this->account_for( $booking );
        if ( null === $account ) {
            throw new \Exception( 'Google is not connected.' );
        }

        $calendar_id = $this->oauth_provider->get_calendar_id( $account );
        $host        = $this->host_event( $event, $booking );
        $host->setConferenceData(
            new Calendar\ConferenceData(
                [
                    'createRequest' => [
                        'requestId'             => wp_generate_uuid4(),
                        'conferenceSolutionKey' => [ 'type' => 'hangoutsMeet' ],
                    ],
                ]
            )
        );

        $created = ( new Calendar( $this->oauth_provider->get_client( $account ) ) )->events->insert(
            $calendar_id,
            $host,
            [ 'conferenceDataVersion' => 1 ]
        );
        if ( ! $created->getHangoutLink() ) {
            throw new \Exception( 'Google returned no Meet link.' );
        }

        return [
            'provider'    => $this->get_id(),
            'url'         => $created->getHangoutLink(),
            'external_id' => $created->getId(),
            'account'     => $account,
            'calendar_id' => $calendar_id,
        ];
    }

    /**
     * Move the host event to the booking's new time, or make a new one if it was deleted in Google.
     *
     * @param array   $meeting Meeting.
     * @param Event   $event   Event.
     * @param Booking $booking Rescheduled booking.
     *
     * @return array Meeting.
     * @throws \Google\Service\Exception When Google refuses the change.
     */
    public function update( array $meeting, Event $event, Booking $booking ): array {
        $account = (int) ( $meeting['account'] ?? 0 );

        try {
            ( new Calendar( $this->oauth_provider->get_client( $account ) ) )->events->patch(
                (string) $meeting['calendar_id'],
                (string) $meeting['external_id'],
                $this->host_event( $event, $booking )
            );
        } catch ( \Google\Service\Exception $e ) {
            // Deleted by hand in Google: make a new one.
            if ( in_array( $e->getCode(), [ 404, 410 ], true ) ) {
                return $this->create( $event, $booking );
            }
            throw $e;
        }

        return $meeting;
    }

    /**
     * Delete the host event, which ends the Meet.
     *
     * @param array $meeting Meeting.
     *
     * @return void
     */
    public function delete( array $meeting ): void {
        $client = $this->oauth_provider->get_client( (int) ( $meeting['account'] ?? 0 ) );
        if ( ! $client || empty( $meeting['external_id'] ) ) {
            return;
        }

        try {
            ( new Calendar( $client ) )->events->delete( (string) $meeting['calendar_id'], (string) $meeting['external_id'] );
        } catch ( \Exception $e ) {
            error_log( 'Nemtly Google Meet delete failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- same logging as Google_Calendar_Service.
        }
    }

    /**
     * Whose Google hosts the meeting: the staff member's own account when connected, else the site's.
     *
     * @param Booking $booking Booking.
     *
     * @return int|null User ID, 0 for the site account, or null when neither is connected.
     */
    private function account_for( Booking $booking ): ?int {
        $staff_id = (int) $booking->get_staff_id();
        if ( $staff_id && $this->oauth_provider->is_connected( $staff_id ) ) {
            return $staff_id;
        }

        return $this->oauth_provider->is_connected() ? 0 : null;
    }

    /**
     * The host event: title and the session's times, tagged as Nemtly's own.
     *
     * @param Event   $event   Event.
     * @param Booking $booking Booking.
     *
     * @return GoogleEvent
     */
    private function host_event( Event $event, Booking $booking ): GoogleEvent {
        $tz = wp_timezone();
        if ( $booking->get_booking_start() && $booking->get_booking_end() ) {
            $start = new \DateTimeImmutable( $booking->get_booking_start(), $tz );
            $end   = new \DateTimeImmutable( $booking->get_booking_end(), $tz );
        } else {
            // Date-based events: the session is the event's own day and times.
            $start = new \DateTimeImmutable( $booking->get_booking_date() . ' ' . ( $event->get_time() ? $event->get_time() : '00:00' ), $tz );
            $end   = $event->get_end_time()
                ? new \DateTimeImmutable( $booking->get_booking_date() . ' ' . $event->get_end_time(), $tz )
                : $start->modify( '+' . max( 1, $event->get_duration() ) . ' minutes' );
            if ( $end <= $start ) {
                $end = $start->modify( '+1 hour' );
            }
        }

        $host = new GoogleEvent();
        $host->setSummary( $event->get_title() );
        $host->setStart( new EventDateTime( [ 'dateTime' => $start->format( \DATE_RFC3339 ) ] ) );
        $host->setEnd( new EventDateTime( [ 'dateTime' => $end->format( \DATE_RFC3339 ) ] ) );
        $host->setExtendedProperties(
            new Calendar\EventExtendedProperties( [ 'private' => [ Google_Busy_Times::OWN_EVENT_PROPERTY => 'meeting' ] ] )
        );

        return $host;
    }
}
