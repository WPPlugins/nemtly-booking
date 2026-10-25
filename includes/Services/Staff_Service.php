<?php
/**
 * DESCRIPTION: Staff service resolving bookable staff members, their weekly
 * working hours, and their per-event price and duration overrides.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Models\Event;

/**
 * Staff Service class
 *
 * A staff member is a WordPress user carrying the staff meta below. There is
 * no separate staff record, so a staff member always has an account.
 *
 * @since PBOOKING_SINCE
 */
class Staff_Service {

	/**
	 * User meta flag marking a user as bookable.
	 *
	 * @var string
	 */
	public const META_ENABLED = 'nemtly_staff_enabled';

	/**
	 * User meta holding the weekly working hours.
	 *
	 * Same shape as the event availability meta: [ 'mon' => [ [ 'start', 'end' ] ] ].
	 *
	 * @var string
	 */
	public const META_AVAILABILITY = 'nemtly_staff_availability';

	/**
	 * Role granted to staff members.
	 *
	 * @var string
	 */
	public const ROLE = 'nemtly_staff';

	/**
	 * Capability letting a staff member read their own bookings.
	 *
	 * @var string
	 */
	public const CAP_VIEW_OWN = 'nemtly_view_own_bookings';

	/**
	 * Valid day keys, matching Slot_Service::DAY_MAP.
	 *
	 * @var array
	 */
	private const DAY_KEYS = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];

	/**
	 * Register the staff role.
	 *
	 * Called on activation. Safe to call repeatedly.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public static function register_role(): void {
		add_role(
			self::ROLE,
			__( 'Nemtly Staff', 'nemtly-booking' ),
			[
				'read'             => true,
				self::CAP_VIEW_OWN => true,
			]
		);

		// Administrators are deliberately not given this capability: they reach
		// every booking through manage_options, and granting it here would put
		// a personal "My Bookings" screen in front of people who own the real one.
	}

	/**
	 * Check whether a user is bookable.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id WordPress user ID.
	 *
	 * @return bool
	 */
	public function is_staff( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		return (bool) get_user_meta( $user_id, self::META_ENABLED, true );
	}

	/**
	 * Mark a user as bookable, or stop them taking new bookings.
	 *
	 * Disabling never touches existing bookings; it only removes the person
	 * from future slot resolution.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int  $user_id WordPress user ID.
	 * @param bool $enabled Whether the user should be bookable.
	 *
	 * @return void
	 */
	public function set_staff_enabled( int $user_id, bool $enabled ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		if ( $enabled ) {
			update_user_meta( $user_id, self::META_ENABLED, '1' );

			$user = get_userdata( $user_id );
			if ( $user && ! in_array( self::ROLE, (array) $user->roles, true ) ) {
				$user->add_role( self::ROLE );
			}
			return;
		}

		delete_user_meta( $user_id, self::META_ENABLED );

		$user = get_userdata( $user_id );
		if ( $user && in_array( self::ROLE, (array) $user->roles, true ) ) {
			$user->remove_role( self::ROLE );
		}
	}

	/**
	 * Put the staff role back after a role change on an enabled staff member.
	 *
	 * WP_User::set_role() replaces every role, so the profile form's Role
	 * dropdown (applied by core after the profile update hooks run) or a bulk
	 * "Change role to" would otherwise strip the staff role while the user is
	 * still bookable, hiding their My Bookings screen. Hooked to set_user_role.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id WordPress user ID.
	 *
	 * @return void
	 */
	public function keep_staff_role( $user_id ): void {
		$user_id = (int) $user_id;
		if ( ! $this->is_staff( $user_id ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( $user && ! in_array( self::ROLE, (array) $user->roles, true ) ) {
			$user->add_role( self::ROLE );
		}
	}

	/**
	 * Get a staff member's weekly working hours.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id WordPress user ID.
	 *
	 * @return array Availability keyed by day, empty when the person keeps no schedule.
	 */
	public function get_availability( int $user_id ): array {
		$availability = get_user_meta( $user_id, self::META_AVAILABILITY, true );

		return is_array( $availability ) ? $availability : [];
	}

	/**
	 * Store a staff member's weekly working hours.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int   $user_id      WordPress user ID.
	 * @param array $availability Availability keyed by day.
	 *
	 * @return void
	 */
	public function set_availability( int $user_id, array $availability ): void {
		update_user_meta( $user_id, self::META_AVAILABILITY, $this->sanitize_availability( $availability ) );
	}

	/**
	 * Sanitize a submitted availability schedule.
	 *
	 * Drops unknown day keys and any window missing a start or end.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $availability Raw availability input.
	 *
	 * @return array Sanitized availability.
	 */
	public function sanitize_availability( array $availability ): array {
		$clean = [];

		foreach ( self::DAY_KEYS as $day ) {
			if ( empty( $availability[ $day ] ) || ! is_array( $availability[ $day ] ) ) {
				continue;
			}

			$windows = [];
			foreach ( $availability[ $day ] as $window ) {
				if ( empty( $window['start'] ) || empty( $window['end'] ) ) {
					continue;
				}

				$start = sanitize_text_field( $window['start'] );
				$end   = sanitize_text_field( $window['end'] );

				if ( ! preg_match( '/^\d{2}:\d{2}$/', $start ) || ! preg_match( '/^\d{2}:\d{2}$/', $end ) ) {
					continue;
				}

				if ( $start >= $end ) {
					continue;
				}

				$windows[] = [
					'start' => $start,
					'end'   => $end,
				];
			}

			if ( ! empty( $windows ) ) {
				$clean[ $day ] = $windows;
			}
		}

		return $clean;
	}

	/**
	 * Get the staff assigned to an event, in the order the admin listed them.
	 *
	 * Rows for users who are no longer bookable are dropped, so a disabled
	 * staff member disappears from booking forms without the event needing
	 * to be re-saved.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event $event The event.
	 *
	 * @return array List of [ 'user_id', 'name', 'price', 'duration' ] rows.
	 */
	public function get_event_staff( Event $event ): array {
		$assigned = $event->get_staff();
		if ( empty( $assigned ) ) {
			return [];
		}

		$staff = [];
		foreach ( $assigned as $row ) {
			$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
			if ( ! $this->is_staff( $user_id ) ) {
				continue;
			}

			$user = get_userdata( $user_id );
			if ( ! $user ) {
				continue;
			}

			$staff[] = [
				'user_id'  => $user_id,
				'name'     => $user->display_name,
				'email'    => $user->user_email,
				'price'    => ( null === $row['price'] || '' === $row['price'] ) ? null : (float) $row['price'],
				'duration' => empty( $row['duration'] ) ? null : (int) $row['duration'],
			];
		}

		/**
		 * Filter the staff considered bookable for an event.
		 *
		 * Runs before availability is checked, so returning fewer rows removes
		 * those people from the booking form entirely.
		 *
		 * @since PBOOKING_SINCE
		 *
		 * @param array $staff List of staff rows.
		 * @param Event $event The event being booked.
		 */
		return apply_filters( 'nemtly_booking_event_staff', $staff, $event );
	}

	/**
	 * Resolve the duration that applies to a staff member on an event.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event      $event      The event.
	 * @param array|null $staff_row  Staff row from get_event_staff(), or null for no staff.
	 *
	 * @return int Duration in minutes.
	 */
	public function resolve_duration( Event $event, ?array $staff_row ): int {
		if ( ! empty( $staff_row['duration'] ) ) {
			return (int) $staff_row['duration'];
		}

		return $event->get_duration();
	}

	/**
	 * Resolve the price that applies to a staff member on an event.
	 *
	 * Always call this server side. The client sends a staff ID, never a price.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Event      $event     The event.
	 * @param array|null $staff_row Staff row from get_event_staff(), or null for no staff.
	 *
	 * @return float Price to charge.
	 */
	public function resolve_price( Event $event, ?array $staff_row ): float {
		if ( isset( $staff_row['price'] ) && null !== $staff_row['price'] ) {
			return (float) $staff_row['price'];
		}

		return $event->get_price();
	}

	/**
	 * Find a staff row by user ID within a list from get_event_staff().
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $staff    Staff rows.
	 * @param int   $user_id  Staff user ID to look for.
	 *
	 * @return array|null The matching row, or null when the person is not on the event.
	 */
	public function find_staff_row( array $staff, int $user_id ): ?array {
		foreach ( $staff as $row ) {
			if ( (int) $row['user_id'] === $user_id ) {
				return $row;
			}
		}

		return null;
	}
}
