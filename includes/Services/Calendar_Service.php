<?php
/**
 * DESCRIPTION: Calendar Service — validates the admin calendar window and maps bookings and events
 * DESCRIPTION: into the item shape the shared calendar views render.
 *
 * @package NemtlyBooking\Services
 * @since   PBOOKING_SINCE
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;

/**
 * Calendar Service class
 *
 * @since PBOOKING_SINCE
 */
class Calendar_Service {

	/**
	 * Longest window, in days, a single request may cover.
	 *
	 * @var int
	 */
	const MAX_RANGE_DAYS = 90;

	/**
	 * Duration, in minutes, given to a booking that has no end time.
	 *
	 * @var int
	 */
	const DEFAULT_DURATION = 60;

	/**
	 * Check that a window is two valid Y-m-d dates in order and within the size cap.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $start First day (Y-m-d).
	 * @param string $end   Last day (Y-m-d).
	 *
	 * @return bool
	 */
	public function is_valid_range( string $start, string $end ): bool {
		$from = \DateTime::createFromFormat( '!Y-m-d', $start );
		$to   = \DateTime::createFromFormat( '!Y-m-d', $end );

		if ( ! $from || ! $to || $from->format( 'Y-m-d' ) !== $start || $to->format( 'Y-m-d' ) !== $end ) {
			return false;
		}

		if ( $to < $from ) {
			return false;
		}

		return (int) $from->diff( $to )->days <= self::MAX_RANGE_DAYS;
	}

	/**
	 * Decide whether a booking status belongs on the calendar.
	 *
	 * With no status filter, cancelled bookings are hidden.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $booking_status Status of the booking.
	 * @param string $filter         Status the user filtered by, empty for the default view.
	 *
	 * @return bool
	 */
	public function status_visible( string $booking_status, string $filter ): bool {
		if ( '' === $filter ) {
			return Status::BOOKING_CANCELLED !== $booking_status;
		}

		return $booking_status === $filter;
	}

	/**
	 * Map one booking row to a calendar item.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $booking     Booking as returned by Booking::to_array().
	 * @param string $event_title Title of the booked event.
	 * @param string $admin_url   Admin URL that opens the booking editor.
	 * @param string $timezone    Site timezone identifier the booking times are stored in.
	 *
	 * @return array
	 */
	public function booking_to_item( array $booking, string $event_title, string $admin_url, string $timezone ): array {
		$date  = (string) ( $booking['booking_date'] ?? '' );
		$start = $this->time_part( (string) ( $booking['booking_start'] ?? '' ) );
		$end   = $this->time_part( (string) ( $booking['booking_end'] ?? '' ) );

		$duration = self::DEFAULT_DURATION;
		if ( '' !== $start && '' !== $end ) {
			$minutes = $this->minutes( $end ) - $this->minutes( $start );
			if ( $minutes > 0 ) {
				$duration = $minutes;
			}
		}

		$name   = (string) ( $booking['attendee_name'] ?? '' );
		$status = (string) ( $booking['booking_status'] ?? '' );

		return [
			'id'             => 'booking-' . (int) ( $booking['id'] ?? 0 ),
			'kind'           => 'booking',
			'title'          => '' !== $name ? $name : $event_title,
			'event_title'    => $event_title,
			'date'           => $date,
			'time'           => $start,
			'end_date'       => $date,
			'date_utc'       => $date,
			'time_utc'       => $start,
			'duration'       => '' === $start ? 0 : $duration,
			'timezone'       => $timezone,
			'status'         => $status,
			'event_id'       => (int) ( $booking['event_id'] ?? 0 ),
			'staff_id'       => (int) ( $booking['staff_id'] ?? 0 ),
			'admin_url'      => $admin_url,
			'is_past'        => $this->is_past( $date, '' !== $end ? $end : $start, $timezone ),
			'is_bookable'    => false,
			'is_unlimited'   => true,
			'categories'     => [],
			'attendee_email' => (string) ( $booking['attendee_email'] ?? '' ),
		];
	}

	/**
	 * Decorate an event row from the public calendar feed for the admin calendar.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $event     Event row from the events calendar feed.
	 * @param string $admin_url Admin URL that opens the event editor.
	 *
	 * @return array
	 */
	public function event_to_item( array $event, string $admin_url ): array {
		$event['kind']        = 'event';
		$event['admin_url']   = $admin_url;
		$event['is_bookable'] = false;

		return $event;
	}

	/**
	 * Extract the H:i part of a time or datetime string.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $value Time (H:i[:s]) or datetime (Y-m-d H:i[:s]).
	 *
	 * @return string H:i, or an empty string when there is no time.
	 */
	private function time_part( string $value ): string {
		if ( preg_match( '/(\d{1,2}):(\d{2})(?::\d{2})?\s*$/', $value, $m ) ) {
			return sprintf( '%02d:%s', (int) $m[1], $m[2] );
		}

		return '';
	}

	/**
	 * Convert H:i to minutes after midnight.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $time Time (H:i).
	 *
	 * @return int
	 */
	private function minutes( string $time ): int {
		[ $h, $m ] = array_map( 'intval', explode( ':', $time ) );

		return $h * 60 + $m;
	}

	/**
	 * Whether a booking's end has passed.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $date Date (Y-m-d).
	 * @param string $time Time (H:i), empty for an all-day booking.
	 * @param string $zone Timezone identifier the date and time are in.
	 *
	 * @return bool
	 */
	private function is_past( string $date, string $time, string $zone ): bool {
		if ( '' === $date ) {
			return false;
		}

		try {
			$now = new \DateTime( 'now', new \DateTimeZone( $zone ) );
		} catch ( \Exception $e ) {
			$now = new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
		}

		return $now->format( 'Y-m-d H:i' ) > $date . ' ' . ( '' === $time ? '23:59' : $time );
	}
}
