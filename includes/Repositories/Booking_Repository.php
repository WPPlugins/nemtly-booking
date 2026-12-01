<?php
/**
 * DESCRIPTION: Booking repository for CRUD operations on the nemtly_bookings custom table.
 * Handles query building with filtering, pagination, search, and date range support.
 *
 * @package NemtlyBooking\Repositories
 */

namespace NemtlyBooking\Repositories;

use NemtlyBooking\Models\Booking;

class Booking_Repository {
    /**
     * Table name
     *
     * @var string
     */
    private $table_name;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = nemtly_booking_get_bookings_table();
    }

    /**
     * Create a new booking
     *
     * @param Booking $booking The booking to create.
     *
     * @return Booking|false
     */
    public function create( Booking $booking ) {
        global $wpdb;
        $result = $wpdb->insert(
            $this->table_name,
            [
                'event_id'       => $booking->get_event_id(),
                'user_id'        => $booking->get_user_id(),
                'staff_id'       => $booking->get_staff_id(),
                'booking_uuid'   => $booking->get_booking_uuid(),
                'booking_status' => $booking->get_booking_status(),
                'attendee_name'  => $booking->get_attendee_name(),
                'attendee_email' => $booking->get_attendee_email(),
                'attendee_phone' => $booking->get_attendee_phone(),
                'booking_date'   => $booking->get_booking_date(),
                'booking_start'  => $booking->get_booking_start(),
                'booking_end'    => $booking->get_booking_end(),
                'booking_meta'   => wp_json_encode( $booking->get_booking_meta() ),
                'created_at'     => $booking->get_created_at(),
                'updated_at'     => $booking->get_updated_at(),
            ],
            [
                '%d', // event_id
                '%d', // user_id
                '%d', // staff_id
                '%s', // booking_uuid
                '%s', // booking_status
                '%s', // attendee_name
                '%s', // attendee_email
                '%s', // attendee_phone
                '%s', // booking_date
                '%s', // booking_start
                '%s', // booking_end
                '%s', // booking_meta
                '%s', // created_at
                '%s', // updated_at
            ]
        );
        if ( false === $result ) {
            return false;
        }
        return $this->find( $wpdb->insert_id );
    }

    /**
     * Find booking by ID
     *
     * @param int $id The booking ID to find.
     *
     * @return Booking|null
     */
    public function find( int $id ): ?Booking {
        global $wpdb;
        $result = $wpdb->get_row(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT * FROM {$this->table_name} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        if ( ! $result ) {
            return null;
        }
        return $this->map_to_booking( $result );
    }

    /**
     * Find booking by UUID
     *
     * @param string $uuid The booking UUID to find.
     *
     * @return Booking|null
     */
    public function find_by_uuid( string $uuid ): ?Booking {
        global $wpdb;
        $result = $wpdb->get_row(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT * FROM {$this->table_name} WHERE booking_uuid = %s",
                $uuid
            ),
            ARRAY_A
        );
        if ( ! $result ) {
            return null;
        }
        return $this->map_to_booking( $result );
    }

    /**
     * Update a booking
     *
     * @param Booking $booking The booking to update.
     *
     * @return Booking|false
     */
    public function update( Booking $booking ) {
        global $wpdb;
        $booking->touch(); // Update timestamp
        $result = $wpdb->update(
            $this->table_name,
            [
                'event_id'       => $booking->get_event_id(),
                'user_id'        => $booking->get_user_id(),
                'staff_id'       => $booking->get_staff_id(),
                'booking_status' => $booking->get_booking_status(),
                'attendee_name'  => $booking->get_attendee_name(),
                'attendee_email' => $booking->get_attendee_email(),
                'attendee_phone' => $booking->get_attendee_phone(),
                'booking_date'   => $booking->get_booking_date(),
                'booking_start'  => $booking->get_booking_start(),
                'booking_end'    => $booking->get_booking_end(),
                'booking_meta'   => wp_json_encode( $booking->get_booking_meta() ),
                'updated_at'     => $booking->get_updated_at(),
            ],
            [
                'id' => $booking->get_id(),
            ],
            [
                '%d', // event_id
                '%d', // user_id
                '%d', // staff_id
                '%s', // booking_status
                '%s', // attendee_name
                '%s', // attendee_email
                '%s', // attendee_phone
                '%s', // booking_date
                '%s', // booking_start
                '%s', // booking_end
                '%s', // booking_meta
                '%s', // updated_at
            ],
            [ '%d' ] // WHERE format
        );
        if ( false === $result ) {
            return false;
        }
        return $this->find( $booking->get_id() );
    }

    /**
     * Delete a booking
     *
     * @param int $id The booking ID to delete.
     *
     * @return bool
     */
    public function delete( int $id ): bool {
        global $wpdb;
        $result = $wpdb->delete(
            $this->table_name,
            [ 'id' => $id ],
            [ '%d' ]
        );
        return false !== $result && $result > 0;
    }

    /**
     * Find all bookings
     *
     * @param array $args Query arguments.
     *
     * @return Booking[]
     */
    public function find_all( array $args = [] ): array {
        global $wpdb;
        $defaults                        = [
            'per_page'       => 10,
            'page'           => 1,
            'orderby'        => 'created_at',
            'order'          => 'DESC',
            'status'         => '',
            'event_id'       => 0,
            'user_id'        => 0,
            'staff_id'       => 0,
            'search'         => '',
            'attendee_email' => '',
            'date_from'      => '',
            'date_to'        => '',
            'session_start'  => '',
            'balance_due'    => false,
        ];
        $args                            = wp_parse_args( $args, $defaults );
        [ $where_clause, $where_values ] = $this->build_where( $args );
        // Build ORDER BY clause
        $allowed_orderby = [ 'id', 'created_at', 'updated_at', 'booking_date', 'attendee_name' ];
        $orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
        $order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
        // Build LIMIT clause
        $limit  = absint( $args['per_page'] );
        $offset = ( absint( $args['page'] ) - 1 ) * $limit;
        // Construct the base query with proper preparation
        // Prepare the query with values - table name and column names are controlled by plugin
        if ( ! empty( $where_values ) ) {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and column names are controlled by plugin
                    "SELECT id, event_id, user_id, staff_id, booking_uuid, booking_status, attendee_name, attendee_email,
                            attendee_phone, booking_date, booking_start, booking_end, booking_meta, created_at, updated_at
                            FROM {$this->table_name} {$where_clause} " // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    . "ORDER BY {$orderby} {$order}, id {$order} " // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    . 'LIMIT %d OFFSET %d',
                    array_merge( $where_values, [ $limit, $offset ] )
                ),
                ARRAY_A
            );
        } else {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, event_id, user_id, staff_id, booking_uuid, booking_status, attendee_name, attendee_email,
                            attendee_phone, booking_date, booking_start, booking_end, booking_meta, created_at, updated_at
                            FROM {$this->table_name} {$where_clause} " // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    . "ORDER BY {$orderby} {$order}, id {$order} " // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    . 'LIMIT %d OFFSET %d',
                    [ $limit, $offset ]
                ),
                ARRAY_A
            );
        }
        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }
        return $bookings;
    }

    /**
     * Find bookings by event ID
     *
     * @param int $event_id Event ID.
     *
     * @return Booking[]
     */
    public function find_by_event_id( int $event_id ): array {
        global $wpdb;
        $query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
            "SELECT * FROM {$this->table_name} WHERE event_id = %d ORDER BY booking_date ASC",
            $event_id
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared above
        $results  = $wpdb->get_results( $query, ARRAY_A );
        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }
        return $bookings;
    }

    /**
     * Find bookings by user ID
     *
     * @param int $user_id User ID.
     *
     * @return Booking[]
     */
    public function find_by_user_id( int $user_id ): array {
        global $wpdb;
        $query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
            "SELECT * FROM {$this->table_name} WHERE user_id = %d ORDER BY booking_date DESC",
            $user_id
        );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared above
        $results  = $wpdb->get_results( $query, ARRAY_A );
        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }
        return $bookings;
    }

    /**
     * Find bookings by date range
     *
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date   End date (Y-m-d).
     *
     * @return Booking[]
     */
    public function find_by_date_range( string $start_date, string $end_date ): array {
        global $wpdb;
        $results = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT * FROM {$this->table_name} WHERE booking_date BETWEEN %s AND %s ORDER BY booking_date ASC",
                $start_date,
                $end_date
            ),
            ARRAY_A
        );
        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }
        return $bookings;
    }

    /**
     * Count active bookings for an event, optionally filtered by date.
     *
     * @since PBOOKING_SINCE
     *
     * @param int         $event_id     Event ID.
     * @param string|null $booking_date Optional booking date (Y-m-d) to filter by.
     *
     * @return int
     */
    public function count_bookings_for_event( int $event_id, ?string $booking_date = null ): int {
        global $wpdb;

        if ( null !== $booking_date ) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                    "SELECT COUNT(*) FROM {$this->table_name} WHERE event_id = %d AND booking_date = %s AND booking_status IN ('pending', 'confirmed')",
                    $event_id,
                    $booking_date
                )
            );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT COUNT(*) FROM {$this->table_name} WHERE event_id = %d AND booking_status IN ('pending', 'confirmed')",
                $event_id
            )
        );
    }

    /**
     * Count active bookings for a specific time slot.
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $event_id      Event ID.
     * @param string $booking_date  Booking date (Y-m-d).
     * @param string $booking_start Slot start time (H:i).
     *
     * @return int
     */
    public function count_bookings_for_slot( int $event_id, string $booking_date, string $booking_start ): int {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT COUNT(*) FROM {$this->table_name} WHERE event_id = %d AND booking_date = %s AND TIME(booking_start) = %s AND booking_status IN ('pending', 'confirmed')",
                $event_id,
                $booking_date,
                $booking_start
            )
        );
    }

    /**
     * Find all active bookings for an event on a specific date.
     *
     * Used by Slot_Service to batch-check slot availability in a single query.
     *
     * @since PBOOKING_SINCE
     *
     * @param int    $event_id     Event ID.
     * @param string $booking_date Booking date (Y-m-d).
     *
     * @return array Array of Booking objects.
     */
    public function find_bookings_for_date( int $event_id, string $booking_date ): array {
        global $wpdb;

        $results = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT * FROM {$this->table_name} WHERE event_id = %d AND booking_date = %s AND booking_status IN ('pending', 'confirmed') ORDER BY booking_start ASC",
                $event_id,
                $booking_date
            ),
            ARRAY_A
        );

        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }

        return $bookings;
    }

    /**
     * Find active bookings starting inside a time window, for reminder emails.
     *
     * Pending bookings count: an offline-paid booking stays pending until it is
     * marked as paid, which is usually after the appointment. The caller decides
     * which pending bookings are real appointments.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $from Window start (Y-m-d H:i:s, site timezone).
     * @param string $to   Window end (Y-m-d H:i:s, site timezone).
     *
     * @return Booking[]
     */
    public function find_starting_between( string $from, string $to ): array {
        global $wpdb;

        // ponytail: a date-based booking has no start time, so it counts from midnight and its
        // reminder can go out early. Read the event's time here if that ever matters.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, not user input
                "SELECT * FROM {$this->table_name} WHERE booking_status IN ('pending', 'confirmed') AND booking_date BETWEEN %s AND %s AND COALESCE( booking_start, CAST( booking_date AS DATETIME ) ) BETWEEN %s AND %s ORDER BY booking_date ASC, booking_start ASC",
                substr( $from, 0, 10 ),
                substr( $to, 0, 10 ),
                $from,
                $to
            ),
            ARRAY_A
        );

        $bookings = [];
        foreach ( $results as $result ) {
            $bookings[] = $this->map_to_booking( $result );
        }

        return $bookings;
    }

    /**
     * Find busy intervals for a set of staff members on a date.
     *
     * Scoped by staff rather than by event: a staff member booked on one event
     * must not be offered on another at the same time, so this deliberately
     * queries across every event.
     *
     * @since PBOOKING_SINCE
     *
     * @param int[]  $staff_ids          Staff user IDs to look up.
     * @param string $booking_date       Booking date (Y-m-d).
     * @param int    $exclude_booking_id Booking ID to ignore, used when rescheduling.
     *
     * @return array Map of staff_id => list of [ 'event_id' => int, 'start' => datetime, 'end' => datetime ].
     */
    public function find_busy_intervals_for_staff( array $staff_ids, string $booking_date, int $exclude_booking_id = 0 ): array {
        global $wpdb;

        $staff_ids = array_values( array_unique( array_filter( array_map( 'absint', $staff_ids ) ) ) );
        if ( empty( $staff_ids ) ) {
            return [];
        }

        $placeholders = implode( ', ', array_fill( 0, count( $staff_ids ), '%d' ) );
        $values       = $staff_ids;
        $values[]     = $booking_date;

        $exclude_sql = '';
        if ( $exclude_booking_id > 0 ) {
            $exclude_sql = ' AND id != %d';
            $values[]    = $exclude_booking_id;
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by the plugin; the IN() placeholders are generated from a count, never from input.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT staff_id, event_id, booking_start, booking_end FROM {$this->table_name}
                 WHERE staff_id IN ( {$placeholders} )
                   AND booking_date = %s
                   AND booking_status IN ( 'pending', 'confirmed' )
                   AND booking_start IS NOT NULL
                   AND booking_end IS NOT NULL{$exclude_sql}",
                $values
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $intervals = [];
        foreach ( $results as $row ) {
            $staff_id = (int) $row['staff_id'];
            if ( ! isset( $intervals[ $staff_id ] ) ) {
                $intervals[ $staff_id ] = [];
            }
            $intervals[ $staff_id ][] = [
                'event_id' => (int) $row['event_id'],
                'start'    => $row['booking_start'],
                'end'      => $row['booking_end'],
            ];
        }

        return $intervals;
    }

    /**
     * Take the capacity lock for one event.
     *
     * Counting seats and saving a booking are separate queries, so two
     * requests for the last seat could both pass the count. Whoever holds
     * this lock is the only one counting and saving for that event.
     * Always release it with release_capacity_lock(), in a finally block.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $event_id Event ID.
     *
     * @return string The lock name, for release_capacity_lock().
     * @throws \Exception When another request holds the lock for 10 seconds.
     */
    public function acquire_capacity_lock( int $event_id ): string {
        global $wpdb;

        // ponytail: MySQL named locks are per server, so a multi-primary cluster
        // (Galera) doesn't share them. Move to a transaction with SELECT ... FOR UPDATE
        // on a per-session row if that ever matters. One lock per event, not per
        // session: a single event may be booked with or without a date, and
        // bookings hold it for milliseconds. Names are capped at 64 characters.
        $name = 'nemtly_capacity_' . md5( $this->table_name . '|' . $event_id );

        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, 10 ) ) ) {
            throw new \Exception( esc_html__( 'Too many people are booking right now. Please try again.', 'nemtly-booking' ) );
        }

        return $name;
    }

    /**
     * Release a lock taken with acquire_capacity_lock().
     *
     * @since PBOOKING_SINCE
     *
     * @param string $name The lock name.
     *
     * @return void
     */
    public function release_capacity_lock( string $name ): void {
        global $wpdb;

        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
    }

    /**
     * Take a named lock, for work that must not run twice at once (one meeting per session).
     *
     * Same MySQL named locks as acquire_capacity_lock(). Release with release_capacity_lock().
     *
     * @since PBOOKING_SINCE
     *
     * @param string $key Anything identifying the work; hashed into the lock name.
     *
     * @return string The lock name.
     * @throws \Exception When another request holds the lock for 10 seconds.
     */
    public function acquire_lock( string $key ): string {
        global $wpdb;

        $name = 'nemtly_lock_' . md5( $this->table_name . '|' . $key );

        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, 10 ) ) ) {
            throw new \Exception( 'Lock timeout.' );
        }

        return $name;
    }

    /**
     * Insert a booking only if the assigned staff member is still free.
     *
     * The conflict test runs inside the INSERT so two concurrent requests
     * cannot both be told the same staff member is available. Callers must
     * treat a false return as "someone else took this slot", not as an error.
     *
     * Group-event capacity is not covered here; that remains a plain count.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking         Booking to insert. Must have staff_id, booking_start and booking_end set.
     * @param string  $window_start    Conflict window start (Y-m-d H:i:s), including buffer before.
     * @param string  $window_end      Conflict window end (Y-m-d H:i:s), including buffer after.
     * @param int     $shared_event_id Group or event whose seats share one session: its other bookings
     *                                 at the same start are classmates, not conflicts. 0 for none.
     *
     * @return Booking|false The stored booking, or false when the staff member was taken.
     */
    public function create_if_staff_free( Booking $booking, string $window_start, string $window_end, int $shared_event_id = 0 ) {
        global $wpdb;

        $staff_id = $booking->get_staff_id();
        if ( empty( $staff_id ) || empty( $booking->get_booking_start() ) || empty( $booking->get_booking_end() ) ) {
            return false;
        }

        // ponytail: MySQL allows INSERT ... SELECT referencing the target table.
        // If this ever needs to cover group capacity too, move to SELECT ... FOR UPDATE
        // inside an explicit transaction.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by the plugin; every value is a placeholder.
        $result = $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$this->table_name}
                    ( event_id, user_id, staff_id, booking_uuid, booking_status, attendee_name, attendee_email,
                      attendee_phone, booking_date, booking_start, booking_end, booking_meta, created_at, updated_at )
                 SELECT %d, %d, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s FROM DUAL
                 WHERE NOT EXISTS (
                     SELECT 1 FROM {$this->table_name} conflicting
                     WHERE conflicting.staff_id = %d
                       AND conflicting.booking_date = %s
                       AND conflicting.booking_status IN ( 'pending', 'confirmed' )
                       AND conflicting.booking_start IS NOT NULL
                       AND conflicting.booking_end IS NOT NULL
                       AND conflicting.booking_start < %s
                       AND conflicting.booking_end > %s
                       AND NOT ( conflicting.event_id = %d AND conflicting.booking_start = %s )
                 )",
                [
                    $booking->get_event_id(),
                    $booking->get_user_id(),
                    $staff_id,
                    $booking->get_booking_uuid(),
                    $booking->get_booking_status(),
                    $booking->get_attendee_name(),
                    $booking->get_attendee_email(),
                    $booking->get_attendee_phone(),
                    $booking->get_booking_date(),
                    $booking->get_booking_start(),
                    $booking->get_booking_end(),
                    wp_json_encode( $booking->get_booking_meta() ),
                    $booking->get_created_at(),
                    $booking->get_updated_at(),
                    $staff_id,
                    $booking->get_booking_date(),
                    $window_end,
                    $window_start,
                    $shared_event_id,
                    $booking->get_booking_start(),
                ]
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( ! $result ) {
            return false;
        }

        return $this->find( $wpdb->insert_id );
    }

    /**
     * Move a booking to new times only if its staff member is free then.
     *
     * The update counterpart of create_if_staff_free(): the conflict test runs
     * inside the UPDATE and ignores the booking being moved. A false return
     * means someone else holds the new time.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking         Booking carrying its new booking_date/start/end and meta.
     * @param string  $window_start    Conflict window start (Y-m-d H:i:s), including buffer before.
     * @param string  $window_end      Conflict window end (Y-m-d H:i:s), including buffer after.
     * @param int     $shared_event_id See create_if_staff_free(). 0 for none.
     *
     * @return Booking|false The stored booking, or false when the staff member was taken.
     */
    public function move_if_staff_free( Booking $booking, string $window_start, string $window_end, int $shared_event_id = 0 ) {
        global $wpdb;

        $staff_id = $booking->get_staff_id();
        if ( empty( $staff_id ) || empty( $booking->get_booking_start() ) || empty( $booking->get_booking_end() ) ) {
            return false;
        }

        $booking->touch();

        // MySQL rejects a subquery on the UPDATE's own table unless it is wrapped
        // in a derived table, which is materialised before the update runs.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by the plugin; every value is a placeholder.
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table_name}
                 SET booking_date = %s, booking_start = %s, booking_end = %s, booking_meta = %s, updated_at = %s
                 WHERE id = %d
                   AND NOT EXISTS (
                       SELECT 1 FROM (
                           SELECT event_id, booking_start, booking_end FROM {$this->table_name}
                           WHERE staff_id = %d
                             AND booking_date = %s
                             AND id != %d
                             AND booking_status IN ( 'pending', 'confirmed' )
                             AND booking_start IS NOT NULL
                             AND booking_end IS NOT NULL
                       ) conflicting
                       WHERE conflicting.booking_start < %s
                         AND conflicting.booking_end > %s
                         AND NOT ( conflicting.event_id = %d AND conflicting.booking_start = %s )
                   )",
                [
                    $booking->get_booking_date(),
                    $booking->get_booking_start(),
                    $booking->get_booking_end(),
                    wp_json_encode( $booking->get_booking_meta() ),
                    $booking->get_updated_at(),
                    $booking->get_id(),
                    $staff_id,
                    $booking->get_booking_date(),
                    $booking->get_id(),
                    $window_end,
                    $window_start,
                    $shared_event_id,
                    $booking->get_booking_start(),
                ]
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( ! $result ) {
            return false;
        }

        return $this->find( $booking->get_id() );
    }

    /**
     * Count total bookings
     *
     * @param array $args Query arguments for filtering.
     *
     * @return int
     */
    public function count( array $args = [] ): int {
        global $wpdb;
        [ $where_clause, $where_values ] = $this->build_where( $args );
        // Prepare the query with values - table name is controlled by plugin
        if ( ! empty( $where_values ) ) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin
                    "SELECT COUNT(*) FROM {$this->table_name} {$where_clause}",
                    $where_values
                )
            );
        } else {
            return (int) $wpdb->get_var(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin
                "SELECT COUNT(*) FROM {$this->table_name} {$where_clause}"
            );
        }
    }

    /**
     * Build the WHERE clause shared by list, count and export queries.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $args Query arguments. `status` may be a string or an array of statuses;
     *                    `session_start` (H:i) narrows to one start time.
     *
     * @return array{0: string, 1: array} The WHERE clause (empty when unfiltered) and its prepare() values.
     */
    private function build_where( array $args ): array {
        global $wpdb;
        $where_conditions = [];
        $where_values     = [];
        if ( ! empty( $args['status'] ) ) {
            $statuses = array_values( array_filter( (array) $args['status'], 'is_string' ) );
            if ( ! empty( $statuses ) ) {
                $where_conditions[] = 'booking_status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
                $where_values       = array_merge( $where_values, $statuses );
            }
        }
        if ( ! empty( $args['event_id'] ) ) {
            $where_conditions[] = 'event_id = %d';
            $where_values[]     = (int) $args['event_id'];
        }
        if ( ! empty( $args['user_id'] ) ) {
            $where_conditions[] = 'user_id = %d';
            $where_values[]     = (int) $args['user_id'];
        }
        if ( ! empty( $args['staff_id'] ) ) {
            $where_conditions[] = 'staff_id = %d';
            $where_values[]     = (int) $args['staff_id'];
        }
        if ( ! empty( $args['search'] ) ) {
            $search_term        = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where_conditions[] = '(attendee_name LIKE %s OR attendee_email LIKE %s OR booking_uuid LIKE %s)';
            $where_values[]     = $search_term;
            $where_values[]     = $search_term;
            $where_values[]     = $search_term;
        }
        if ( ! empty( $args['attendee_email'] ) ) {
            $where_conditions[] = 'attendee_email = %s';
            $where_values[]     = $args['attendee_email'];
        }
        if ( ! empty( $args['date_from'] ) ) {
            $where_conditions[] = 'booking_date >= %s';
            $where_values[]     = $args['date_from'];
        }
        if ( ! empty( $args['date_to'] ) ) {
            $where_conditions[] = 'booking_date <= %s';
            $where_values[]     = $args['date_to'];
        }
        if ( ! empty( $args['session_start'] ) ) {
            $where_conditions[] = 'TIME(booking_start) = %s';
            $where_values[]     = $args['session_start'];
        }
        if ( ! empty( $args['balance_due'] ) ) {
            // ponytail: LIKE on the JSON meta; add a real column if this list gets slow.
            $where_conditions[] = "booking_status <> 'cancelled' AND booking_meta LIKE %s";
            $where_values[]     = '%' . $wpdb->esc_like( '"balance_status":"due"' ) . '%';
        }

        $where_clause = ! empty( $where_conditions ) ? 'WHERE ' . implode( ' AND ', $where_conditions ) : '';

        return [ $where_clause, $where_values ];
    }

    /**
     * List the sessions (date and start time) an event has bookings for.
     *
     * @since PBOOKING_SINCE
     *
     * @param int      $event_id Event ID.
     * @param int      $staff_id Optional staff user ID to restrict to their own bookings.
     * @param string[] $statuses Optional booking statuses to count; every status when empty.
     *
     * @return array[] Rows of `[ date, start, count ]`, oldest first. `start` is H:i, empty when the booking has no time.
     */
    public function find_sessions( int $event_id, int $staff_id = 0, array $statuses = [] ): array {
        global $wpdb;

        if ( $event_id <= 0 ) {
            return [];
        }

        [ $where_clause, $where_values ] = $this->build_where(
            [
                'event_id' => $event_id,
                'staff_id' => $staff_id,
                'status'   => $statuses,
            ]
        );

        $results = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled by plugin, WHERE clause holds only placeholders
                "SELECT booking_date, TIME(booking_start) AS session_start, COUNT(*) AS total FROM {$this->table_name} {$where_clause} GROUP BY booking_date, TIME(booking_start) ORDER BY booking_date ASC, session_start ASC",
                $where_values
            ),
            ARRAY_A
        );

        $sessions = [];
        foreach ( (array) $results as $row ) {
            $sessions[] = [
                'date'  => (string) $row['booking_date'],
                'start' => empty( $row['session_start'] ) ? '' : substr( (string) $row['session_start'], 0, 5 ),
                'count' => (int) $row['total'],
            ];
        }

        return $sessions;
    }

    /**
     * Map database result to Booking object
     *
     * @param array $result Database result.
     *
     * @return Booking
     */
    private function map_to_booking( array $result ): Booking {
        $booking_meta = [];
        if ( ! empty( $result['booking_meta'] ) ) {
            $decoded_meta = json_decode( $result['booking_meta'], true );
            $booking_meta = is_array( $decoded_meta ) ? $decoded_meta : [];
        }
        return new Booking(
            [
                'id'             => (int) $result['id'],
                'event_id'       => (int) $result['event_id'],
                'user_id'        => $result['user_id'] ? (int) $result['user_id'] : null,
                'staff_id'       => empty( $result['staff_id'] ) ? null : (int) $result['staff_id'],
                'booking_uuid'   => $result['booking_uuid'],
                'booking_status' => $result['booking_status'],
                'attendee_name'  => $result['attendee_name'],
                'attendee_email' => $result['attendee_email'],
                'attendee_phone' => $result['attendee_phone'],
                'booking_date'   => $result['booking_date'],
                'booking_start'  => $result['booking_start'],
                'booking_end'    => $result['booking_end'],
                'booking_meta'   => $booking_meta,
                'created_at'     => $result['created_at'],
                'updated_at'     => $result['updated_at'],
            ]
        );
    }
}
