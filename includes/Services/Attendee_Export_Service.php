<?php
/**
 * DESCRIPTION: Attendee Export Service — builds the attendee list columns and rows and streams
 * DESCRIPTION: them as CSV for the Bookings screen's Export CSV button.
 *
 * @package NemtlyBooking\Services
 * @since   PBOOKING_SINCE
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Models\Booking;
use NemtlyBooking\Repositories\Booking_Repository;

/**
 * Attendee Export Service class
 *
 * @since PBOOKING_SINCE
 */
class Attendee_Export_Service {

    /**
     * Number of bookings read per query while streaming.
     *
     * @var int
     */
    const BATCH_SIZE = 500;

    /**
     * Prefix that keeps form question columns apart from the fixed columns.
     *
     * @var string
     */
    const QUESTION_PREFIX = 'q_';

    /**
     * Booking repository
     *
     * @var Booking_Repository
     */
    private $booking_repository;

    /**
     * Payment repository
     *
     * @var object
     */
    private $payment_repository;

    /**
     * Latest payment per booking ID for the batch being written; null means no payment.
     *
     * @var array
     */
    private $latest_payments = [];

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking_Repository $booking_repository Booking repository.
     * @param object             $payment_repository Payment repository (needs `find_latest_by_booking_ids()`).
     */
    public function __construct( Booking_Repository $booking_repository, $payment_repository ) {
        $this->booking_repository = $booking_repository;
        $this->payment_repository = $payment_repository;
    }

    /**
     * Neutralise a cell so spreadsheets do not run it as a formula.
     *
     * Customers supply form answers, so a cell starting with `=`, `+`, `-`, `@`,
     * a tab or a carriage return gets a leading apostrophe.
     *
     * @since PBOOKING_SINCE
     *
     * @param mixed $value Cell value.
     *
     * @return string Safe cell value.
     */
    public static function neutralize_cell( $value ): string {
        $value = is_bool( $value ) ? ( $value ? '1' : '' ) : (string) $value;

        if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Collect the form question columns across bookings.
     *
     * The result is the union of every question key. When a label changed between
     * bookings, the one from the last booking passed in wins.
     *
     * @since PBOOKING_SINCE
     *
     * @param array[] $custom_fields_per_booking Each booking's `booking_meta.custom_fields` rows.
     *
     * @return array<string,string> Column key => label, in first-seen order.
     */
    public static function collect_question_columns( array $custom_fields_per_booking ): array {
        $columns = [];

        foreach ( $custom_fields_per_booking as $fields ) {
            if ( ! is_array( $fields ) ) {
                continue;
            }
            foreach ( $fields as $field ) {
                if ( ! is_array( $field ) || ! isset( $field['key'] ) || '' === (string) $field['key'] ) {
                    continue;
                }
                $label = isset( $field['label'] ) && '' !== (string) $field['label'] ? (string) $field['label'] : (string) $field['key'];
                $columns[ self::QUESTION_PREFIX . (string) $field['key'] ] = $label;
            }
        }

        return $columns;
    }

    /**
     * Reduce a stored date-time (`Y-m-d H:i:s`) or time to `H:i`.
     *
     * @since PBOOKING_SINCE
     *
     * @param string|null $value Stored booking start or end.
     *
     * @return string Time as H:i, empty when the booking has none.
     */
    public static function format_time( $value ): string {
        if ( ! is_string( $value ) || 1 !== preg_match( '/(\d{2}:\d{2})(?::\d{2})?$/', $value, $matches ) ) {
            return '';
        }

        return $matches[1];
    }

    /**
     * Render one form answer as cell text.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $field A `custom_fields` row.
     *
     * @return string Cell text. Checkboxes show `Yes` when ticked and nothing otherwise.
     */
    public static function format_answer( array $field ): string {
        $value = $field['value'] ?? '';

        if ( isset( $field['type'] ) && 'checkbox' === $field['type'] ) {
            $ticked = true === $value || ( is_scalar( $value ) && ! in_array( strtolower( (string) $value ), [ '', '0', 'false', 'no' ], true ) );

            return $ticked ? __( 'Yes', 'nemtly-booking' ) : '';
        }

        return is_scalar( $value ) ? (string) $value : '';
    }

    /**
     * Build the ordered column list.
     *
     * @since PBOOKING_SINCE
     *
     * @param array<string,string> $questions     Question columns from `collect_question_columns()`.
     * @param bool                 $multi_session Whether the export spans more than one session.
     * @param array                $filters       The filters the export was requested with.
     *
     * @return array<string,string> Column key => label.
     */
    public function build_columns( array $questions, bool $multi_session, array $filters = [] ): array {
        $columns = [];

        if ( $multi_session ) {
            $columns['booking_date']  = __( 'Date', 'nemtly-booking' );
            $columns['booking_start'] = __( 'Start', 'nemtly-booking' );
            $columns['booking_end']   = __( 'End', 'nemtly-booking' );
        }

        $columns['attendee_name']  = __( 'Name', 'nemtly-booking' );
        $columns['attendee_email'] = __( 'Email', 'nemtly-booking' );
        $columns['attendee_phone'] = __( 'Phone', 'nemtly-booking' );
        $columns['booking_status'] = __( 'Status', 'nemtly-booking' );
        $columns['payment']        = __( 'Payment', 'nemtly-booking' );
        $columns['staff']          = __( 'Staff', 'nemtly-booking' );
        $columns['notes']          = __( 'Notes', 'nemtly-booking' );

        $columns = array_merge( $columns, $questions );

        $columns['booking_uuid'] = __( 'Booking reference', 'nemtly-booking' );

        /**
         * Filters the attendee export columns.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $columns Column key => label.
         * @param array $filters Filters the export was requested with.
         */
        $filtered = apply_filters( 'nemtly_booking_export_columns', $columns, $filters );

        return is_array( $filtered ) ? $filtered : $columns;
    }

    /**
     * Build one export row, in column order.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     * @param array   $columns Column key => label.
     *
     * @return array<string,string> Column key => cell text (not yet neutralised).
     */
    public function build_row( Booking $booking, array $columns ): array {
        $meta   = $booking->get_booking_meta();
        $meta   = is_array( $meta ) ? $meta : [];
        $answer = [];

        foreach ( (array) ( $meta['custom_fields'] ?? [] ) as $field ) {
            if ( is_array( $field ) && isset( $field['key'] ) ) {
                $answer[ self::QUESTION_PREFIX . (string) $field['key'] ] = self::format_answer( $field );
            }
        }

        $known = [
            'booking_date'   => (string) $booking->get_booking_date(),
            'booking_start'  => self::format_time( $booking->get_booking_start() ),
            'booking_end'    => self::format_time( $booking->get_booking_end() ),
            'attendee_name'  => (string) $booking->get_attendee_name(),
            'attendee_email' => (string) $booking->get_attendee_email(),
            'attendee_phone' => (string) $booking->get_attendee_phone(),
            'booking_status' => (string) $booking->get_booking_status(),
            'payment'        => $this->payment_summary( $booking ),
            'staff'          => self::staff_name( $booking ),
            'notes'          => isset( $meta['notes'] ) && is_scalar( $meta['notes'] ) ? (string) $meta['notes'] : '',
            'booking_uuid'   => (string) $booking->get_booking_uuid(),
        ];

        $row = [];
        foreach ( array_keys( $columns ) as $key ) {
            $row[ $key ] = $answer[ $key ] ?? $known[ $key ] ?? '';
        }

        /**
         * Filters one attendee export row, so add-ons can fill their own columns.
         *
         * @since PBOOKING_SINCE
         *
         * @param array   $row     Column key => cell text.
         * @param Booking $booking The booking behind the row.
         * @param array   $columns Column key => label.
         */
        $filtered = apply_filters( 'nemtly_booking_export_row', $row, $booking, $columns );

        return is_array( $filtered ) ? $filtered : $row;
    }

    /**
     * Describe the latest payment on a booking, e.g. `succeeded 25.00 USD`.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking.
     *
     * @return string Payment summary, empty when the booking has no payment.
     */
    private function payment_summary( Booking $booking ): string {
        $booking_id = $booking->get_id();
        if ( ! array_key_exists( $booking_id, $this->latest_payments ) ) {
            $this->load_payments( [ $booking ] );
        }

        $payment = $this->latest_payments[ $booking_id ];
        if ( ! $payment ) {
            return '';
        }

        return trim(
            sprintf(
                '%1$s %2$s %3$s',
                $payment->get_status(),
                number_format( (float) $payment->get_amount(), 2, '.', '' ),
                strtoupper( (string) $payment->get_currency() )
            )
        );
    }

    /**
     * Load the latest payments of a batch, replacing the previous batch's.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking[] $bookings Bookings about to be written.
     *
     * @return void
     */
    private function load_payments( array $bookings ): void {
        $ids = array_map(
            static function ( Booking $booking ) {
                return $booking->get_id();
            },
            $bookings
        );

        $this->latest_payments = array_replace(
            array_fill_keys( $ids, null ),
            $this->payment_repository->find_latest_by_booking_ids( $ids )
        );
    }

    /**
     * Name of the staff member assigned to a booking.
     *
     * Falls back to the name recorded on the booking so a deleted user does not
     * leave the booking looking unassigned.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking The booking.
     *
     * @return string Staff display name, empty when the booking has no staff.
     */
    public static function staff_name( Booking $booking ): string {
        $staff_id = $booking->get_staff_id();
        if ( empty( $staff_id ) ) {
            return '';
        }

        $user = get_userdata( $staff_id );
        if ( $user ) {
            return $user->display_name;
        }

        $meta = $booking->get_booking_meta();

        return isset( $meta['staff_name'] ) ? (string) $meta['staff_name'] : '';
    }

    /**
     * Read every booking matching the filters, one batch at a time.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $filters Booking repository filters.
     *
     * @return \Generator<Booking[]>
     */
    private function each_batch( array $filters ): \Generator {
        $page    = 1;
        $fetched = 0;

        do {
            $batch = $this->booking_repository->find_all(
                array_merge(
                    $filters,
                    [
                        'per_page' => self::BATCH_SIZE,
                        'page'     => $page,
                        'orderby'  => 'booking_date',
                        'order'    => 'ASC',
                    ]
                )
            );

            $fetched = count( $batch );

            if ( $batch ) {
                yield $batch;
            }

            ++$page;
        } while ( self::BATCH_SIZE === $fetched );
    }

    /**
     * Stream the attendee list as CSV.
     *
     * Reads the matching bookings twice in batches: once to find the question
     * columns and session span, then to write rows, so memory stays flat.
     *
     * @since PBOOKING_SINCE
     *
     * @param resource $handle  Writable stream.
     * @param array    $filters Booking repository filters (event_id, status, date_from, ...).
     *
     * @return void
     */
    public function stream_csv( $handle, array $filters ): void {
        $questions = [];
        $sessions  = [];

        foreach ( $this->each_batch( $filters ) as $batch ) {
            foreach ( $batch as $booking ) {
                $meta      = $booking->get_booking_meta();
                $questions = array_merge( $questions, self::collect_question_columns( [ is_array( $meta ) ? ( $meta['custom_fields'] ?? [] ) : [] ] ) );

                $sessions[ $booking->get_booking_date() . ' ' . $booking->get_booking_start() ] = true;
            }
        }

        $columns = $this->build_columns( $questions, count( $sessions ) > 1, $filters );

        // UTF-8 byte order mark so Excel reads accented names correctly.
        fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming to php://output.
        fputcsv( $handle, array_map( [ self::class, 'neutralize_cell' ], array_values( $columns ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming to php://output.

        foreach ( $this->each_batch( $filters ) as $batch ) {
            $this->load_payments( $batch );

            foreach ( $batch as $booking ) {
                $row = $this->build_row( $booking, $columns );

                $cells = [];
                foreach ( array_keys( $columns ) as $key ) {
                    $cells[] = self::neutralize_cell( $row[ $key ] ?? '' );
                }

                fputcsv( $handle, $cells ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming to php://output.
            }
        }
    }

    /**
     * Build the download file name: `{event-slug}-{session-date}-attendees.csv`.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $event_slug   Event slug, empty when unknown.
     * @param string $session_date Session date (Y-m-d), empty for all dates.
     *
     * @return string File name.
     */
    public static function build_filename( string $event_slug, string $session_date ): string {
        $parts   = array_filter( [ sanitize_title( $event_slug ), sanitize_title( $session_date ) ] );
        $parts[] = 'attendees';

        return implode( '-', $parts ) . '.csv';
    }
}
