<?php
/**
 * DESCRIPTION: Service for generating time slots from event availability schedules
 * and checking per-slot booking availability.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Core\Status;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;

/**
 * Slot Service class
 *
 * @since PBOOKING_SINCE
 */
class Slot_Service {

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
	 * Recurrence calculator
	 *
	 * @var Recurrence_Calculator
	 */
	private $recurrence_calculator;

	/**
	 * Staff service
	 *
	 * @var Staff_Service
	 */
	private $staff_service;

	/**
	 * Slot-based event types
	 *
	 * @var array
	 */
	private const SLOT_BASED_TYPES = [ 'one-on-one', 'group' ];

	/**
	 * Day-of-week mapping from PHP's N format (1=Mon) to availability keys
	 *
	 * @var array
	 */
	private const DAY_MAP = [
		1 => 'mon',
		2 => 'tue',
		3 => 'wed',
		4 => 'thu',
		5 => 'fri',
		6 => 'sat',
		7 => 'sun',
	];

	/**
	 * Constructor
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Booking_Repository    $booking_repository    The booking repository instance.
	 * @param Event_Repository      $event_repository      The event repository instance.
	 * @param Recurrence_Calculator $recurrence_calculator The recurrence calculator instance.
	 * @param Staff_Service         $staff_service         The staff service instance.
	 */
	public function __construct(
		Booking_Repository $booking_repository,
		Event_Repository $event_repository,
		Recurrence_Calculator $recurrence_calculator,
		Staff_Service $staff_service
	) {
		$this->booking_repository    = $booking_repository;
		$this->event_repository      = $event_repository;
		$this->recurrence_calculator = $recurrence_calculator;
		$this->staff_service         = $staff_service;
	}

	/**
	 * Check if an event type uses slot-based scheduling.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $event_type Event type key (e.g., 'one-on-one', 'group', 'event').
	 *
	 * @return bool
	 */
	public function is_slot_based( string $event_type ): bool {
		return in_array( $event_type, self::SLOT_BASED_TYPES, true );
	}

	/**
	 * Get available time slots for an event on a specific date.
	 *
	 * For an event with no staff assigned, slots come from the event's own
	 * availability and are counted against the event's capacity — unchanged
	 * behaviour. Once staff are assigned, a slot is offered when at least one
	 * assigned staff member can actually take it: the event is open, that
	 * person is working, the whole appointment plus buffers fits, and they are
	 * not already booked on this or any other event.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int      $event_id Event ID (master event ID for recurring).
	 * @param string   $date     Date string (Y-m-d).
	 * @param int|null $staff_id Restrict to one staff member, or null for any available.
	 *
	 * @return array Array of slot arrays with keys: start, end, available, spots_remaining,
	 *               total_capacity, booking_count, available_staff.
	 */
	public function get_slots_for_date( int $event_id, string $date, ?int $staff_id = null ): array {
		$event = $this->event_repository->find( $event_id );
		if ( ! $event ) {
			return [];
		}

		// Only slot-based event types have time slots
		if ( ! $this->is_slot_based( $event->get_event_type() ) ) {
			return [];
		}

		// Determine day-of-week key for the requested date
		$day_key = $this->get_day_key( $date );
		if ( ! $day_key ) {
			return [];
		}

		// Get availability windows for this day
		$availability = $event->get_availability();
		$windows      = ! empty( $availability[ $day_key ] ) ? $availability[ $day_key ] : [];
		if ( empty( $windows ) ) {
			return [];
		}

		$staff = $this->staff_service->get_event_staff( $event );

		if ( empty( $staff ) ) {
			return $this->get_unstaffed_slots( $event, $date, $windows );
		}

		return $this->get_staffed_slots( $event, $date, $day_key, $windows, $staff, $staff_id );
	}

	/**
	 * Build slots for an event with no staff assigned.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event  $event   The event.
	 * @param string $date    Date string (Y-m-d).
	 * @param array  $windows Availability windows for the day.
	 *
	 * @return array Slot arrays.
	 */
	private function get_unstaffed_slots( Event $event, string $date, array $windows ): array {
		$raw_slots = $this->drop_closed_slots(
			$event,
			$date,
			$this->build_grid( $windows, $event->get_duration(), $event->get_buffer_before(), $event->get_buffer_after() )
		);
		if ( empty( $raw_slots ) ) {
			return [];
		}

		$max_attendees = $event->get_max_attendees();

		// Fetch all existing bookings for this event+date in one query
		$existing_bookings = $this->booking_repository->find_bookings_for_date( $event->get_id(), $date );

		// Count bookings per slot start time.
		// booking_start is stored as datetime (e.g., "2026-03-20 10:00:00"),
		// so extract just the H:i portion to match against slot start times.
		$booking_counts = [];
		foreach ( $existing_bookings as $booking ) {
			$start_raw = $booking->get_booking_start();
			if ( ! empty( $start_raw ) ) {
				// Handle both "H:i" and "Y-m-d H:i:s" formats
				$start = ( strlen( $start_raw ) > 5 ) ? gmdate( 'H:i', strtotime( $start_raw ) ) : $start_raw;
				if ( ! isset( $booking_counts[ $start ] ) ) {
					$booking_counts[ $start ] = 0;
				}
				++$booking_counts[ $start ];
			}
		}

		// Busy times from the site's calendar (Google), when that's switched on.
		$external = $this->external_busy( 0, $date );

		// Build slot response with availability info
		$slots = [];
		foreach ( $raw_slots as $slot ) {
			$booked          = isset( $booking_counts[ $slot['start'] ] ) ? $booking_counts[ $slot['start'] ] : 0;
			$is_unlimited    = 0 === $max_attendees;
			$spots_remaining = $is_unlimited ? 999 : ( $max_attendees - $booked );
			$available       = ( $is_unlimited || $spots_remaining > 0 ) && ! $this->slot_is_externally_busy( $external, $event, $slot['start'], $slot['end'] );

			$slots[] = [
				'start'           => $slot['start'],
				'end'             => $slot['end'],
				'available'       => $available,
				'spots_remaining' => $spots_remaining,
				'total_capacity'  => $max_attendees,
				'booking_count'   => $booked,
				'available_staff' => [],
			];
		}

		return $slots;
	}

	/**
	 * Build slots for an event with staff assigned.
	 *
	 * The grid boundaries come from the selected staff member's duration, or
	 * from the event's own duration when the customer has not chosen anyone.
	 * Each candidate start is then fit-checked against every staff member using
	 * that person's own duration, so a 90-minute stylist and a 60-minute one can
	 * share a grid without either being offered a slot they cannot finish.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event    $event    The event.
	 * @param string   $date     Date string (Y-m-d).
	 * @param string   $day_key  Day-of-week key (mon-sun).
	 * @param array    $windows  Event availability windows for the day.
	 * @param array    $staff    Staff rows from Staff_Service::get_event_staff().
	 * @param int|null $staff_id Restrict to one staff member, or null for any available.
	 *
	 * @return array Slot arrays.
	 */
	private function get_staffed_slots( Event $event, string $date, string $day_key, array $windows, array $staff, ?int $staff_id ): array {
		// A specific request for someone not on this event has no slots at all.
		if ( null !== $staff_id ) {
			$selected = $this->staff_service->find_staff_row( $staff, $staff_id );
			if ( ! $selected ) {
				return [];
			}
			$staff = [ $selected ];
		}

		$grid_duration = ( null !== $staff_id )
			? $this->staff_service->resolve_duration( $event, $staff[0] )
			: $event->get_duration();

		$buffer_before = $event->get_buffer_before();
		$buffer_after  = $event->get_buffer_after();

		$raw_slots = $this->drop_closed_slots( $event, $date, $this->build_grid( $windows, $grid_duration, $buffer_before, $buffer_after ) );
		if ( empty( $raw_slots ) ) {
			return [];
		}

		// Working windows per staff member, already intersected with the event's.
		$staff_windows = [];
		foreach ( $staff as $row ) {
			// Time off: no windows at all that day.
			$staff_windows[ $row['user_id'] ] = $this->staff_service->is_off( (int) $row['user_id'], $date ) ? [] : $this->resolve_staff_windows( $windows, $row['user_id'], $day_key );
		}

		// One query for every candidate staff member, across every event.
		$busy = $this->booking_repository->find_busy_intervals_for_staff(
			wp_list_pluck( $staff, 'user_id' ),
			$date
		);
		foreach ( $staff as $row ) {
			$busy[ $row['user_id'] ] = array_merge( $busy[ $row['user_id'] ] ?? [], $this->external_busy( (int) $row['user_id'], $date ) );
		}

		// One-on-one: each staff member is their own capacity of one, so a slot is
		// full only once every staff member is taken. Group events keep a single
		// shared capacity across all staff.
		$per_staff      = Status::EVENT_TYPE_ONE_ON_ONE === $event->get_event_type();
		$max_attendees  = $event->get_max_attendees();
		$booking_counts = $this->count_bookings_by_start( $event->get_id(), $date );

		$slots = [];
		foreach ( $raw_slots as $slot ) {
			$slot_start_min = $this->to_minutes( $slot['start'] );

			$available_staff = [];
			$anyone_working  = false;
			foreach ( $staff as $row ) {
				$duration     = $this->staff_service->resolve_duration( $event, $row );
				$slot_end_min = $slot_start_min + $duration;

				if ( ! $this->fits_windows( $staff_windows[ $row['user_id'] ], $slot_start_min, $slot_end_min ) ) {
					continue;
				}

				$anyone_working = true;

				$busy_for_staff = $this->without_own_session( isset( $busy[ $row['user_id'] ] ) ? $busy[ $row['user_id'] ] : [], $event, $slot['start'] );
				if ( $this->overlaps_busy( $busy_for_staff, $slot_start_min - $buffer_before, $slot_end_min + $buffer_after ) ) {
					continue;
				}

				$available_staff[] = $row['user_id'];
			}

			// Nobody works then (a lunch break, say): that's no slot at all, not a full one.
			if ( ! $anyone_working ) {
				continue;
			}

			$booked = isset( $booking_counts[ $slot['start'] ] ) ? $booking_counts[ $slot['start'] ] : 0;

			if ( $per_staff ) {
				$spots_remaining = count( $available_staff );
				$total_capacity  = count( $staff );
				$has_capacity    = true;
			} else {
				$is_unlimited    = 0 === $max_attendees;
				$spots_remaining = $is_unlimited ? 999 : ( $max_attendees - $booked );
				$total_capacity  = $max_attendees;
				$has_capacity    = $is_unlimited || $spots_remaining > 0;
			}

			$slots[] = [
				'start'           => $slot['start'],
				'end'             => $slot['end'],
				'available'       => $has_capacity && ! empty( $available_staff ),
				'spots_remaining' => $spots_remaining,
				'total_capacity'  => $total_capacity,
				'booking_count'   => $booked,
				'available_staff' => $available_staff,
			];
		}

		return $slots;
	}

	/**
	 * Check whether a staff member can take a slot.
	 *
	 * Used at booking time to re-validate what the booking form offered. The
	 * final word on double-booking is the guarded insert in the repository;
	 * this is the check that produces a readable error before we get there.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event  $event              The event.
	 * @param int    $staff_id           Staff user ID.
	 * @param string $date               Date string (Y-m-d).
	 * @param string $start              Slot start (H:i).
	 * @param int    $exclude_booking_id Booking to ignore, used when rescheduling.
	 *
	 * @return bool True when the staff member is free and working.
	 */
	public function is_staff_free( Event $event, int $staff_id, string $date, string $start, int $exclude_booking_id = 0 ): bool {
		$day_key = $this->get_day_key( $date );
		if ( ! $day_key ) {
			return false;
		}

		$availability = $event->get_availability();
		$windows      = ! empty( $availability[ $day_key ] ) ? $availability[ $day_key ] : [];
		if ( empty( $windows ) ) {
			return false;
		}

		$staff_row = $this->staff_service->find_staff_row(
			$this->staff_service->get_event_staff( $event ),
			$staff_id
		);
		if ( ! $staff_row ) {
			return false;
		}

		$duration      = $this->staff_service->resolve_duration( $event, $staff_row );
		$start_minutes = $this->to_minutes( $start );
		$end_minutes   = $start_minutes + $duration;

		if ( $this->staff_service->is_off( $staff_id, $date ) || ! $this->fits_windows( $this->resolve_staff_windows( $windows, $staff_id, $day_key ), $start_minutes, $end_minutes ) ) {
			return false;
		}

		$busy = $this->booking_repository->find_busy_intervals_for_staff( [ $staff_id ], $date, $exclude_booking_id );
		// Booking time: ask Google again rather than trust the cached busy times.
		$busy = array_merge( $busy[ $staff_id ] ?? [], $this->external_busy( $staff_id, $date, true ) );

		return ! $this->overlaps_busy(
			$this->without_own_session( $busy, $event, $start ),
			$start_minutes - $event->get_buffer_before(),
			$end_minutes + $event->get_buffer_after()
		);
	}

	/**
	 * Check that the site's own calendar is free for a slot on an event without staff.
	 *
	 * Used at booking time; it asks Google again instead of using cached busy times.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event  $event The event.
	 * @param string $date  Date (Y-m-d).
	 * @param string $start Slot start (H:i).
	 *
	 * @return bool
	 */
	public function is_site_free( Event $event, string $date, string $start ): bool {
		$end = $this->to_minutes( $start ) + $event->get_duration();

		return ! $this->slot_is_externally_busy( $this->external_busy( 0, $date, true ), $event, $start, sprintf( '%02d:%02d', intdiv( $end, 60 ), $end % 60 ) );
	}

	/**
	 * Busy times from outside Nemtly (such as Google Calendar) for one account and day.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $user_id Staff user ID, or 0 for the site account.
	 * @param string $date    Date (Y-m-d).
	 * @param bool   $fresh   Skip any cache (booking time).
	 *
	 * @return array Intervals as [ 'start' => 'H:i', 'end' => 'H:i' ] (end may be '24:00').
	 */
	private function external_busy( int $user_id, string $date, bool $fresh = false ): array {
		/**
		 * Filters the busy times that block slots, from calendars outside Nemtly.
		 *
		 * @since PBOOKING_SINCE
		 *
		 * @param array  $busy    Intervals as [ 'start' => 'H:i', 'end' => 'H:i' ], site time, within $date. Empty by default.
		 * @param int    $user_id Staff user ID whose slots are being worked out, or 0 for an event without staff.
		 * @param string $date    Date (Y-m-d).
		 * @param bool   $fresh   True at booking time: don't serve cached data.
		 */
		return (array) apply_filters( 'nemtly_booking_busy_times', [], $user_id, $date, $fresh );
	}

	/**
	 * Whether a slot, with the event's buffers, overlaps any outside busy time.
	 *
	 * @param array  $external Intervals from external_busy().
	 * @param Event  $event    The event.
	 * @param string $start    Slot start (H:i).
	 * @param string $end      Slot end (H:i).
	 *
	 * @return bool
	 */
	private function slot_is_externally_busy( array $external, Event $event, string $start, string $end ): bool {
		return $external && $this->overlaps_busy( $external, $this->to_minutes( $start ) - $event->get_buffer_before(), $this->to_minutes( $end ) + $event->get_buffer_after() );
	}

	/**
	 * Resolve a staff member's bookable windows for a day.
	 *
	 * The event's availability is the outer bound: a staff member is never
	 * bookable outside the hours the event itself offers. A staff member who
	 * keeps no schedule inherits the event's windows unchanged.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $event_windows Event availability windows for the day.
	 * @param int    $staff_id      Staff user ID.
	 * @param string $day_key       Day-of-week key (mon-sun).
	 *
	 * @return array Windows as [ 'start' => minutes, 'end' => minutes ] pairs.
	 */
	private function resolve_staff_windows( array $event_windows, int $staff_id, string $day_key ): array {
		$event_minutes = $this->windows_to_minutes( $event_windows );

		$staff_availability = $this->staff_service->get_availability( $staff_id );
		if ( empty( $staff_availability ) ) {
			return $event_minutes;
		}

		$staff_day = ! empty( $staff_availability[ $day_key ] ) ? $staff_availability[ $day_key ] : [];
		if ( empty( $staff_day ) ) {
			return [];
		}

		return $this->intersect_windows( $event_minutes, $this->windows_to_minutes( $staff_day ) );
	}

	/**
	 * Intersect two sets of windows.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $a First set, as minute pairs.
	 * @param array $b Second set, as minute pairs.
	 *
	 * @return array Overlapping regions, as minute pairs.
	 */
	private function intersect_windows( array $a, array $b ): array {
		$result = [];

		foreach ( $a as $left ) {
			foreach ( $b as $right ) {
				$start = max( $left['start'], $right['start'] );
				$end   = min( $left['end'], $right['end'] );

				if ( $start < $end ) {
					$result[] = [
						'start' => $start,
						'end'   => $end,
					];
				}
			}
		}

		return $result;
	}

	/**
	 * Check whether a span sits entirely inside one of the given windows.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $windows Windows as minute pairs.
	 * @param int   $start   Span start in minutes from midnight.
	 * @param int   $end     Span end in minutes from midnight.
	 *
	 * @return bool
	 */
	private function fits_windows( array $windows, int $start, int $end ): bool {
		foreach ( $windows as $window ) {
			if ( $start >= $window['start'] && $end <= $window['end'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drop a shared session's own bookings from a staff member's busy times.
	 *
	 * In a group class or event every seat in a session has the same
	 * instructor, so the other seats are classmates, not clashes. Capacity
	 * is counted separately. One-on-one bookings are always clashes.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array  $busy  Busy intervals from find_busy_intervals_for_staff().
	 * @param Event  $event The event being booked.
	 * @param string $start Session start (H:i).
	 *
	 * @return array Busy intervals that block the session.
	 */
	private function without_own_session( array $busy, Event $event, string $start ): array {
		if ( Status::EVENT_TYPE_ONE_ON_ONE === $event->get_event_type() ) {
			return $busy;
		}

		return array_filter(
			$busy,
			function ( $interval ) use ( $event, $start ) {
				return ! ( isset( $interval['event_id'] ) && (int) $interval['event_id'] === $event->get_id() && substr( $interval['start'], 11, 5 ) === $start );
			}
		);
	}

	/**
	 * Check whether a span overlaps any busy interval.
	 *
	 * Half-open comparison, so a booking ending at 10:00 does not block one
	 * starting at 10:00.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $busy  Busy intervals as [ 'start', 'end' ] datetime strings.
	 * @param int   $start Span start in minutes from midnight, buffer included.
	 * @param int   $end   Span end in minutes from midnight, buffer included.
	 *
	 * @return bool
	 */
	private function overlaps_busy( array $busy, int $start, int $end ): bool {
		foreach ( $busy as $interval ) {
			$busy_start = $this->datetime_to_minutes( $interval['start'] );
			$busy_end   = $this->datetime_to_minutes( $interval['end'] );

			if ( null === $busy_start || null === $busy_end ) {
				continue;
			}

			if ( $start < $busy_end && $end > $busy_start ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Count existing bookings for an event keyed by slot start time.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $event_id Event ID.
	 * @param string $date     Date string (Y-m-d).
	 *
	 * @return array Map of 'H:i' => count.
	 */
	private function count_bookings_by_start( int $event_id, string $date ): array {
		$counts = [];

		foreach ( $this->booking_repository->find_bookings_for_date( $event_id, $date ) as $booking ) {
			$start_raw = $booking->get_booking_start();
			if ( empty( $start_raw ) ) {
				continue;
			}

			$start = ( strlen( $start_raw ) > 5 ) ? gmdate( 'H:i', strtotime( $start_raw ) ) : $start_raw;
			if ( ! isset( $counts[ $start ] ) ) {
				$counts[ $start ] = 0;
			}
			++$counts[ $start ];
		}

		return $counts;
	}

	/**
	 * Build a slot grid from availability windows.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $windows       Availability windows with 'start' and 'end' H:i strings.
	 * @param int   $duration      Slot duration in minutes.
	 * @param int   $buffer_before Buffer minutes before each slot.
	 * @param int   $buffer_after  Buffer minutes after each slot.
	 *
	 * @return array Array of [ 'start', 'end' ] H:i pairs.
	 */
	private function build_grid( array $windows, int $duration, int $buffer_before, int $buffer_after ): array {
		$raw_slots = [];

		foreach ( $windows as $window ) {
			if ( empty( $window['start'] ) || empty( $window['end'] ) ) {
				continue;
			}

			$raw_slots = array_merge(
				$raw_slots,
				$this->generate_slots_from_window( $window['start'], $window['end'], $duration, $buffer_before, $buffer_after )
			);
		}

		return $raw_slots;
	}

	/**
	 * Drop grid slots that can no longer be booked: already started, or inside
	 * the event's "close bookings N hours ahead" cutoff.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event  $event     The event.
	 * @param string $date      Date string (Y-m-d).
	 * @param array  $raw_slots Grid slots as [ 'start', 'end' ] H:i pairs.
	 *
	 * @return array The slots still open for booking.
	 */
	private function drop_closed_slots( Event $event, string $date, array $raw_slots ): array {
		return array_values(
			array_filter(
				$raw_slots,
				function ( $slot ) use ( $event, $date ) {
					return ! $event->is_booking_closed( $date, $slot['start'] );
				}
			)
		);
	}

	/**
	 * Convert H:i windows to minute pairs.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $windows Windows with 'start' and 'end' H:i strings.
	 *
	 * @return array Windows as [ 'start' => minutes, 'end' => minutes ].
	 */
	private function windows_to_minutes( array $windows ): array {
		$result = [];

		foreach ( $windows as $window ) {
			if ( empty( $window['start'] ) || empty( $window['end'] ) ) {
				continue;
			}

			$start = $this->to_minutes( $window['start'] );
			$end   = $this->to_minutes( $window['end'] );

			if ( $start < $end ) {
				$result[] = [
					'start' => $start,
					'end'   => $end,
				];
			}
		}

		return $result;
	}

	/**
	 * Convert an H:i time to minutes from midnight.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $time Time in H:i format.
	 *
	 * @return int Minutes from midnight.
	 */
	private function to_minutes( string $time ): int {
		$parts = explode( ':', $time );

		return ( (int) $parts[0] ) * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}

	/**
	 * Convert a stored booking time to minutes from midnight.
	 *
	 * Accepts both "H:i" and "Y-m-d H:i:s" forms, matching what the bookings
	 * table has historically held.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $value Stored time value.
	 *
	 * @return int|null Minutes from midnight, or null when unparseable.
	 */
	private function datetime_to_minutes( string $value ): ?int {
		if ( '' === $value ) {
			return null;
		}

		if ( strlen( $value ) <= 5 ) {
			return $this->to_minutes( $value );
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return null;
		}

		return ( (int) gmdate( 'H', $timestamp ) ) * 60 + (int) gmdate( 'i', $timestamp );
	}

	/**
	 * Get upcoming bookable dates for an event.
	 *
	 * For recurring events, returns upcoming instance dates. For single events,
	 * returns the event date if it's in the future. Filters to only dates where
	 * the day-of-week has availability windows configured (for slot-based events).
	 * On a staffed event, a date is kept only when the chosen staff member — or,
	 * for any available, at least one assigned staff member — works that day.
	 * This checks weekly working hours only, not whether the day is fully booked.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int      $event_id Event ID.
	 * @param int      $limit    Max dates to return.
	 * @param int|null $staff_id Restrict to one staff member, or null for any available.
	 *
	 * @return array Array of date strings (Y-m-d).
	 */
	public function get_bookable_dates( int $event_id, int $limit = 30, ?int $staff_id = null ): array {
		$event = $this->event_repository->find( $event_id );
		if ( ! $event ) {
			return [];
		}

		$is_slot_based   = $this->is_slot_based( $event->get_event_type() );
		$availability    = $event->get_availability();
		$today           = gmdate( 'Y-m-d' );
		$candidate_dates = [];

		if ( $event->get_is_recurring() ) {
			// Generate virtual instances for the next 90 days
			$end_date  = gmdate( 'Y-m-d', strtotime( '+90 days' ) );
			$instances = $this->recurrence_calculator->generate_virtual_instances( $event_id, $today, $end_date );

			foreach ( $instances as $instance ) {
				if ( method_exists( $instance, 'is_cancelled' ) && $instance->is_cancelled() ) {
					continue;
				}
				$instance_date = method_exists( $instance, 'get_date' ) ? $instance->get_date() : ( $instance->date ?? null );

				if ( empty( $instance_date ) ) {
					continue;
				}
				if ( $instance_date < $today ) {
					continue;
				}
				$candidate_dates[] = $instance_date;
			}
		} elseif ( $is_slot_based && ! empty( $availability ) ) {
			// Non-recurring slot-based event: generate dates from the availability
			// schedule for the next 90 days. The event date is the earliest bookable
			// date, and any future day matching the availability days is valid.
			$start_date = $event->get_date();
			$start      = ( ! empty( $start_date ) && $start_date >= $today ) ? $start_date : $today;
			$end        = gmdate( 'Y-m-d', strtotime( $start . ' +90 days' ) );

			// Collect which day keys have availability windows
			$available_days = [];
			foreach ( $availability as $day_key => $windows ) {
				if ( ! empty( $windows ) ) {
					$available_days[] = $day_key;
				}
			}

			// Walk through dates and collect those matching availability days
			$current = new \DateTime( $start );
			$end_dt  = new \DateTime( $end );
			while ( $current <= $end_dt ) {
				$day_key = self::DAY_MAP[ (int) $current->format( 'N' ) ] ?? null;
				if ( $day_key && in_array( $day_key, $available_days, true ) ) {
					$candidate_dates[] = $current->format( 'Y-m-d' );
				}
				$current->modify( '+1 day' );
			}
		} else {
			// Single date-based event — use the event date if it's in the future
			$event_date = $event->get_date();
			if ( ! empty( $event_date ) && $event_date >= $today ) {
				$candidate_dates[] = $event_date;
			}
		}

		// For slot-based events, filter to only dates where the day has availability windows
		if ( $is_slot_based && ! empty( $availability ) ) {
			$candidate_dates = array_filter(
				$candidate_dates,
				function ( $date ) use ( $availability ) {
					$day_key = $this->get_day_key( $date );
					return ! empty( $availability[ $day_key ] );
				}
			);
			$candidate_dates = array_values( $candidate_dates );

			$candidate_dates = $this->filter_dates_by_staff( $event, $candidate_dates, $availability, $staff_id );
			$candidate_dates = $this->drop_closed_dates( $event, $candidate_dates, $availability );
		}

		return array_slice( $candidate_dates, 0, $limit );
	}

	/**
	 * Drop dates whose every slot has closed: today once its last slot has
	 * started, and the days inside the event's booking cutoff.
	 *
	 * Only dates up to a day past the cutoff are checked; later ones always
	 * have open slots.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event $event        The event.
	 * @param array $dates        Candidate dates (Y-m-d).
	 * @param array $availability Event availability keyed by day.
	 *
	 * @return array Dates that still have at least one open slot.
	 */
	private function drop_closed_dates( Event $event, array $dates, array $availability ): array {
		$horizon = gmdate( 'Y-m-d', time() + ( $event->get_booking_cutoff() + 24 ) * 3600 );

		return array_values(
			array_filter(
				$dates,
				function ( $date ) use ( $event, $availability, $horizon ) {
					if ( $date > $horizon ) {
						return true;
					}

					// ponytail: uses the event's own duration; a staff member with a longer
					// one may end their day sooner. Check per staff if that ever matters.
					$windows = $availability[ $this->get_day_key( $date ) ] ?? [];
					$grid    = $this->build_grid( $windows, $event->get_duration(), $event->get_buffer_before(), $event->get_buffer_after() );

					return ! empty( $this->drop_closed_slots( $event, $date, $grid ) );
				}
			)
		);
	}

	/**
	 * Keep only the dates a staff member in scope works.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event    $event        The event.
	 * @param array    $dates        Candidate dates (Y-m-d).
	 * @param array    $availability Event availability keyed by day.
	 * @param int|null $staff_id     Restrict to one staff member, or null for any available.
	 *
	 * @return array Dates where at least one staff member in scope has working time.
	 */
	private function filter_dates_by_staff( Event $event, array $dates, array $availability, ?int $staff_id ): array {
		$staff = $this->staff_service->get_event_staff( $event );
		if ( empty( $staff ) ) {
			return $dates;
		}

		$staff_ids = array_map( 'intval', array_column( $staff, 'user_id' ) );
		if ( $staff_id ) {
			$staff_ids = in_array( $staff_id, $staff_ids, true ) ? [ $staff_id ] : [];
		}

		// Working days repeat weekly, so resolve each day key once.
		$works_on = [];

		return array_values(
			array_filter(
				$dates,
				function ( $date ) use ( $availability, $staff_ids, &$works_on ) {
					$day_key = $this->get_day_key( $date );
					foreach ( $staff_ids as $id ) {
						// Who works which weekday repeats, so resolve it once per person and day.
						if ( ! isset( $works_on[ $id ][ $day_key ] ) ) {
							$works_on[ $id ][ $day_key ] = ! empty( $this->resolve_staff_windows( $availability[ $day_key ] ?? [], $id, $day_key ) );
						}
						if ( $works_on[ $id ][ $day_key ] && ! $this->staff_service->is_off( $id, $date ) ) {
							return true;
						}
					}

					return false;
				}
			)
		);
	}

	/**
	 * Generate raw time slots from an availability window.
	 *
	 * Steps through the window by (buffer_before + duration + buffer_after) intervals
	 * and produces an array of bookable [start, end] pairs. Does not check bookings.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $window_start  Start time (H:i format).
	 * @param string $window_end    End time (H:i format).
	 * @param int    $duration      Slot duration in minutes.
	 * @param int    $buffer_before Buffer minutes before each slot.
	 * @param int    $buffer_after  Buffer minutes after each slot.
	 *
	 * @return array Array of ['start' => 'H:i', 'end' => 'H:i'] pairs.
	 */
	private function generate_slots_from_window( string $window_start, string $window_end, int $duration, int $buffer_before = 0, int $buffer_after = 0 ): array {
		if ( $duration <= 0 ) {
			return [];
		}

		// Use a reference date to do time math
		$base_date = '2000-01-01 ';
		$start_ts  = strtotime( $base_date . $window_start );
		$end_ts    = strtotime( $base_date . $window_end );

		if ( false === $start_ts || false === $end_ts || $start_ts >= $end_ts ) {
			return [];
		}

		$step  = ( $buffer_before + $duration + $buffer_after ) * 60; // Convert to seconds
		$slots = [];

		$current = $start_ts;
		while ( true ) {
			$slot_start = $current + ( $buffer_before * 60 );
			$slot_end   = $slot_start + ( $duration * 60 );

			// Stop if the slot end exceeds the availability window
			if ( $slot_end > $end_ts ) {
				break;
			}

			$slots[] = [
				'start' => gmdate( 'H:i', $slot_start ),
				'end'   => gmdate( 'H:i', $slot_end ),
			];

			$current += $step;
		}

		return $slots;
	}

	/**
	 * Get the availability day key for a given date.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $date Date string (Y-m-d).
	 *
	 * @return string|null Day key (mon-sun) or null if date is invalid.
	 */
	private function get_day_key( string $date ): ?string {
		$timestamp = strtotime( $date );
		if ( false === $timestamp ) {
			return null;
		}

		$day_number = (int) gmdate( 'N', $timestamp );

		return self::DAY_MAP[ $day_number ] ?? null;
	}
}
