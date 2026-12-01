<?php
/**
 * DESCRIPTION: Staff service resolving bookable staff members, their weekly
 * working hours, and their per-event price and duration overrides.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Booking_Repository;
use WP_Error;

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
	 * User meta key for time off: a list of `{ from, to, note }` date ranges (Y-m-d, inclusive).
	 *
	 * @var string
	 */
	public const META_TIME_OFF = 'nemtly_staff_time_off';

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
	 * Capability letting a staff member confirm, cancel and reschedule their own bookings.
	 *
	 * @var string
	 */
	public const CAP_MANAGE_OWN = 'nemtly_manage_own_bookings';

	/**
	 * Role for people who run bookings for the site owner (Team panel managers).
	 *
	 * @var string
	 */
	public const ROLE_MANAGER = 'nemtly_manager';

	/**
	 * Manager capabilities: every booking, staff, events and payments.
	 */
	public const CAP_MANAGE_BOOKINGS = 'nemtly_manage_bookings';
	public const CAP_MANAGE_STAFF    = 'nemtly_manage_staff';
	public const CAP_EDIT_EVENTS     = 'nemtly_edit_events';
	public const CAP_MANAGE_PAYMENTS = 'nemtly_manage_payments';

	/**
	 * Valid day keys, matching Slot_Service::DAY_MAP.
	 *
	 * @var array
	 */
	private const DAY_KEYS = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];

	/**
	 * Booking repository.
	 *
	 * @var Booking_Repository
	 */
	private $booking_repository;

	/**
	 * Constructor.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param Booking_Repository $booking_repository Booking repository.
	 */
	public function __construct( Booking_Repository $booking_repository ) {
		$this->booking_repository = $booking_repository;
	}

	/**
	 * Why a staff member can't stop being bookable yet, if anything.
	 *
	 * Removing someone with bookings ahead would strand those customers.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id WordPress user ID.
	 *
	 * @return WP_Error|null Null when they have no upcoming bookings.
	 */
	public function upcoming_bookings_error( int $user_id ): ?WP_Error {
		$upcoming = $this->booking_repository->find_all(
			[
				'staff_id'  => $user_id,
				'status'    => [ 'pending', 'confirmed' ],
				'date_from' => current_time( 'Y-m-d' ),
				'per_page'  => 100,
			]
		);

		if ( ! $upcoming ) {
			return null;
		}

		return new WP_Error(
			'has_upcoming_bookings',
			/* translators: %d: number of bookings */
			sprintf( _n( '%d upcoming booking needs another staff member first.', '%d upcoming bookings need another staff member first.', count( $upcoming ), 'nemtly-booking' ), count( $upcoming ) ),
			[ 'status' => 409 ]
		);
	}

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
		// add_role() leaves an existing role alone, so capabilities added later go on separately.
		$staff = get_role( self::ROLE );
		if ( $staff ) {
			$staff->add_cap( self::CAP_MANAGE_OWN );
		}

		add_role(
			self::ROLE_MANAGER,
			__( 'Nemtly Manager', 'nemtly-booking' ),
			[
				'read'                    => true,
				// The reused event editor uploads images and may add categories.
				'upload_files'            => true,
				'manage_categories'       => true,
				self::CAP_MANAGE_BOOKINGS => true,
				self::CAP_MANAGE_STAFF    => true,
				self::CAP_EDIT_EVENTS     => true,
				self::CAP_MANAGE_PAYMENTS => true,
			]
		);

		// Administrators are deliberately not given these capabilities: they reach
		// every booking through manage_options, and granting CAP_VIEW_OWN would put
		// a personal "My Bookings" screen in front of people who own the real one.
	}

	/**
	 * Whether the current user may use the Team panel, and as what.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return string `manager`, `staff`, or '' for no access. Administrators count as managers.
	 */
	public static function team_role(): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		if ( current_user_can( 'manage_options' ) || current_user_can( self::CAP_MANAGE_BOOKINGS ) ) {
			return 'manager';
		}

		return current_user_can( self::CAP_VIEW_OWN ) ? 'staff' : '';
	}

	/**
	 * Check whether a user is bookable.
	 *
	 * The flag is stored as the string '1', and compared as such so that this
	 * test and the "every bookable staff member" query agree on who is staff.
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

		return '1' === (string) get_user_meta( $user_id, self::META_ENABLED, true );
	}

	/**
	 * Keep only the staff rows naming a user who is still bookable.
	 *
	 * A person who stops being available for bookings is not staff for the
	 * event any more: the booking form ignores them, so every list that shows
	 * the event's staff must ignore them too.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $rows Staff rows, each carrying a 'user_id'.
	 *
	 * @return array The rows whose user is still bookable.
	 */
	public function get_bookable_staff_rows( array $rows ): array {
		$bookable = [];

		foreach ( $rows as $row ) {
			if ( ! isset( $row['user_id'] ) ) {
				continue;
			}

			$user_id = (int) $row['user_id'];
			if ( ! $this->is_staff( $user_id ) ) {
				continue;
			}

			$bookable[] = $row;
		}

		return $bookable;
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
	 * A staff member's time off.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int $user_id WordPress user ID.
	 *
	 * @return array List of `{ from, to, note }`, earliest first.
	 */
	public function get_time_off( int $user_id ): array {
		$time_off = get_user_meta( $user_id, self::META_TIME_OFF, true );

		return is_array( $time_off ) ? $time_off : [];
	}

	/**
	 * Store a staff member's time off.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int   $user_id  WordPress user ID.
	 * @param array $time_off List of `{ from, to, note }`.
	 *
	 * @return void
	 */
	public function set_time_off( int $user_id, array $time_off ): void {
		update_user_meta( $user_id, self::META_TIME_OFF, self::sanitize_time_off( $time_off ) );
	}

	/**
	 * Clean submitted time off: valid Y-m-d dates, `to` not before `from`, sorted. Pure.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param array $time_off Raw input.
	 *
	 * @return array
	 */
	public static function sanitize_time_off( array $time_off ): array {
		$clean = [];
		foreach ( $time_off as $range ) {
			$from = (string) ( $range['from'] ?? '' );
			$to   = (string) ( $range['to'] ?? $from );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $to < $from ) {
				continue;
			}
			$clean[] = [
				'from' => $from,
				'to'   => $to,
				'note' => sanitize_text_field( (string) ( $range['note'] ?? '' ) ),
			];
		}
		usort(
			$clean,
			function ( $a, $b ) {
				return strcmp( $a['from'], $b['from'] );
			}
		);

		return $clean;
	}

	/**
	 * Whether a staff member is off on a date.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $date    Date (Y-m-d).
	 *
	 * @return bool
	 */
	public function is_off( int $user_id, string $date ): bool {
		foreach ( $this->get_time_off( $user_id ) as $range ) {
			if ( $date >= $range['from'] && $date <= $range['to'] ) {
				return true;
			}
		}

		return false;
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
	 * Which events each staff member is assigned to.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return array Map of user ID => event IDs.
	 */
	public function get_event_assignments(): array {
		$map = [];
		foreach ( $this->all_event_ids() as $event_id ) {
			$rows = json_decode( (string) get_post_meta( $event_id, \NemtlyBooking\Core\Event_Creator::META_STAFF, true ), true );
			foreach ( is_array( $rows ) ? $rows : [] as $row ) {
				$map[ (int) ( $row['user_id'] ?? 0 ) ][] = $event_id;
			}
		}

		return $map;
	}

	/**
	 * Put a staff member on exactly these events, keeping their price and duration on events they stay on.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param int   $user_id   Staff user ID.
	 * @param int[] $event_ids Events they work on.
	 *
	 * @return void
	 */
	public function set_event_assignments( int $user_id, array $event_ids ): void {
		foreach ( $this->all_event_ids() as $event_id ) {
			$rows    = json_decode( (string) get_post_meta( $event_id, \NemtlyBooking\Core\Event_Creator::META_STAFF, true ), true );
			$rows    = is_array( $rows ) ? $rows : [];
			$has     = in_array( $user_id, array_map( 'intval', array_column( $rows, 'user_id' ) ), true );
			$wants   = in_array( $event_id, $event_ids, true );
			$changed = false;
			if ( $wants && ! $has ) {
				$rows[]  = [
					'user_id'  => $user_id,
					'price'    => null,
					'duration' => null,
				];
				$changed = true;
			} elseif ( ! $wants && $has ) {
				$rows    = array_values(
					array_filter(
						$rows,
						function ( $row ) use ( $user_id ) {
							return (int) ( $row['user_id'] ?? 0 ) !== $user_id;
						}
					)
				);
				$changed = true;
			}
			if ( $changed ) {
				update_post_meta( $event_id, \NemtlyBooking\Core\Event_Creator::META_STAFF, wp_json_encode( $rows ) );
			}
		}
	}

	/**
	 * Every event's ID, published or not.
	 *
	 * @return int[]
	 */
	private function all_event_ids(): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'      => 'nemtly_event',
					'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
					'posts_per_page' => -1,
					'fields'         => 'ids',
				]
			)
		);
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
		foreach ( $this->get_bookable_staff_rows( $assigned ) as $row ) {
			$user_id = (int) $row['user_id'];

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
