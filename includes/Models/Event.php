<?php
/**
 * Event model
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Models;

class Event {
    /**
     * Event ID
     *
     * @var int
     */
    private $id;

    /**
     * Event title
     *
     * @var string
     */
    private $title;

    /**
     * Event description
     *
     * @var string
     */
    private $description;

    /**
     * Event date
     *
     * @var string
     */
    private $date;

    /**
     * Event time
     *
     * @var string
     */
    private $time;

    /**
     * Event duration in minutes
     *
     * @var int
     */
    private $duration;

    /**
     * Event location
     *
     * @var string
     */
    private $location;

    /**
     * Maximum attendees allowed
     *
     * @var int
     */
    private $max_attendees;

    /**
     * Booking cutoff time in hours
     *
     * @var int
     */
    private $booking_cutoff;

    /**
     * Allow waitlist
     *
     * @var bool
     */
    private $allow_waitlist;

    /**
     * Recurrence pattern
     *
     * @var string
     */
    private $recurrence_pattern;

    /**
     * Recurrence count
     *
     * @var int
     */
    private $recurrence_count;

    /**
     * Recurrence end date
     *
     * @var string
     */
    private $recurrence_end;

    /**
     * Parent event ID for recurring events
     *
     * @var int
     */
    private $parent_event_id;

    /**
     * Is recurring event
     *
     * @var bool
     */
    private $is_recurring;

    /**
     * Event status
     *
     * @var string
     */
    private $status;

    /**
     * Event type
     *
     * @var string
     */
    private $event_type;

    /**
     * Buffer time in minutes
     *
     * @var int
     */
    private $buffer_time;

    /**
     * Event price
     *
     * @var float
     */
    private $price;

    /**
     * Managed featured image ID or URL
     *
     * @var string|int
     */
    private $featured_image;



    /**
     * Constructor
     *
     * @param array $args Event data.
     *
     * @type int    $id                 The event ID.
     * @type string $title              The event title.
     * @type string $description        The event description.
     * @type string $date               The event date.
     * @type string $time               The event time.
     * @type int    $duration           The event duration.
     * @type string $location           The event location.
     * @type int    $max_attendees      The maximum number of attendees.
     * @type int    $booking_cutoff     The booking cutoff time in hours.
     * @type bool   $allow_waitlist     Whether to allow waitlist.
     * @type string $recurrence_pattern The recurrence pattern.
     * @type int    $recurrence_count   The recurrence count.
     * @type string $recurrence_end     The recurrence end date.
     * @type int    $parent_event_id    The parent event ID.
     * @type bool   $is_recurring       Whether this is a recurring event.
     * @type string $status             The event status.
     * @type string $event_type         The event type.
     * @type int    $buffer_time        The buffer time in minutes.
     */
    public function __construct( $args = [] ) {
        $this->id                 = ! empty( $args['id'] ) ? $args['id'] : 0;
        $this->title              = ! empty( $args['title'] ) ? $args['title'] : '';
        $this->description        = ! empty( $args['description'] ) ? $args['description'] : '';
        $this->date               = ! empty( $args['date'] ) ? $args['date'] : '';
        $this->time               = ! empty( $args['time'] ) ? $args['time'] : '';
        $this->duration           = ! empty( $args['duration'] ) ? (int) $args['duration'] : 60;
        $this->location           = ! empty( $args['location'] ) ? $args['location'] : '';
        $this->max_attendees      = ! empty( $args['max_attendees'] ) ? (int) $args['max_attendees'] : 0;
        $this->booking_cutoff     = ! empty( $args['booking_cutoff'] ) ? (int) $args['booking_cutoff'] : 0;
        $this->allow_waitlist     = ! empty( $args['allow_waitlist'] ) ? (bool) $args['allow_waitlist'] : false;
        $this->recurrence_pattern = ! empty( $args['recurrence_pattern'] ) ? $args['recurrence_pattern'] : 'none';
        $this->recurrence_count   = ! empty( $args['recurrence_count'] ) ? (int) $args['recurrence_count'] : 1;
        $this->recurrence_end     = ! empty( $args['recurrence_end'] ) ? $args['recurrence_end'] : '';
        $this->parent_event_id    = ! empty( $args['parent_event_id'] ) ? (int) $args['parent_event_id'] : 0;
        $this->is_recurring       = ! empty( $args['is_recurring'] ) ? (bool) $args['is_recurring'] : false;
        $this->status             = ! empty( $args['status'] ) ? $args['status'] : 'draft';
        $this->event_type         = ! empty( $args['event_type'] ) ? $args['event_type'] : 'one-on-one';
        $this->buffer_time        = ! empty( $args['buffer_time'] ) ? (int) $args['buffer_time'] : 0;
        $this->price              = ! empty( $args['price'] ) ? (float) $args['price'] : 0;
        $this->featured_image     = ! empty( $args['featured_image'] ) ? $args['featured_image'] : '';
    }

    /**
     * Get the event ID.
     *
     * @return int
     */
    public function get_id() {
        return $this->id;
    }

    /**
     * Get the event title.
     *
     * @return string
     */
    public function get_title() {
        return $this->title;
    }

    /**
     * Set the event title.
     *
     * @param string $title The event title.
     */
    public function set_title( $title ) {
        $this->title = $title;
    }

    /**
     * Get the event description.
     *
     * @return string
     */
    public function get_description() {
        return $this->description;
    }

    /**
     * Set the event description.
     *
     * @param string $description The event description.
     */
    public function set_description( $description ) {
        $this->description = $description;
    }

    /**
     * Get the event date.
     *
     * @return string
     */
    public function get_date() {
        return $this->date;
    }

    /**
     * Set the event date.
     *
     * @param string $date The event date.
     */
    public function set_date( $date ) {
        $this->date = $date;
    }

    /**
     * Get the event time.
     *
     * @return string
     */
    public function get_time() {
        return $this->time;
    }

    /**
     * Set the event time.
     *
     * @param string $time The event time.
     */
    public function set_time( $time ) {
        $this->time = $time;
    }

    /**
     * Get the event duration.
     *
     * @return int
     */
    public function get_duration() {
        return $this->duration;
    }

    /**
     * Set the event duration.
     *
     * @param int $duration The event duration.
     */
    public function set_duration( $duration ) {
        $this->duration = $duration;
    }

    /**
     * Get the event location.
     *
     * @return string
     */
    public function get_location() {
        return $this->location;
    }

    /**
     * Set the event location.
     *
     * @param string $location The event location.
     */
    public function set_location( $location ) {
        $this->location = $location;
    }

    /**
     * Get the maximum number of attendees.
     *
     * @return int
     */
    public function get_max_attendees() {
        return $this->max_attendees;
    }

    /**
     * Set the maximum number of attendees.
     *
     * @param int $max_attendees The maximum number of attendees.
     */
    public function set_max_attendees( $max_attendees ) {
        $this->max_attendees = $max_attendees;
    }

    /**
     * Get the booking cutoff time.
     *
     * @return int
     */
    public function get_booking_cutoff() {
        return $this->booking_cutoff;
    }

    /**
     * Set the booking cutoff time.
     *
     * @param int $booking_cutoff The booking cutoff time in hours.
     */
    public function set_booking_cutoff( $booking_cutoff ) {
        $this->booking_cutoff = $booking_cutoff;
    }

    /**
     * Get whether waitlist is allowed.
     *
     * @return bool
     */
    public function get_allow_waitlist() {
        return $this->allow_waitlist;
    }

    /**
     * Set whether waitlist is allowed.
     *
     * @param bool $allow_waitlist Whether to allow waitlist.
     */
    public function set_allow_waitlist( $allow_waitlist ) {
        $this->allow_waitlist = $allow_waitlist;
    }

    /**
     * Get the recurrence pattern.
     *
     * @return string
     */
    public function get_recurrence_pattern() {
        return $this->recurrence_pattern;
    }

    /**
     * Set the recurrence pattern.
     *
     * @param string $recurrence_pattern The recurrence pattern.
     */
    public function set_recurrence_pattern( $recurrence_pattern ) {
        $this->recurrence_pattern = $recurrence_pattern;
    }

    /**
     * Get the recurrence count.
     *
     * @return int
     */
    public function get_recurrence_count() {
        return $this->recurrence_count;
    }

    /**
     * Set the recurrence count.
     *
     * @param int $recurrence_count The recurrence count.
     */
    public function set_recurrence_count( $recurrence_count ) {
        $this->recurrence_count = $recurrence_count;
    }

    /**
     * Get the recurrence end date.
     *
     * @return string
     */
    public function get_recurrence_end() {
        return $this->recurrence_end;
    }

    /**
     * Set the recurrence end date.
     *
     * @param string $recurrence_end The recurrence end date.
     */
    public function set_recurrence_end( $recurrence_end ) {
        $this->recurrence_end = $recurrence_end;
    }

    /**
     * Get the parent event ID.
     *
     * @return int
     */
    public function get_parent_event_id() {
        return $this->parent_event_id;
    }

    /**
     * Set the parent event ID.
     *
     * @param int $parent_event_id The parent event ID.
     */
    public function set_parent_event_id( $parent_event_id ) {
        $this->parent_event_id = $parent_event_id;
    }

    /**
     * Get whether this is a recurring event.
     *
     * @return bool
     */
    public function get_is_recurring() {
        return $this->is_recurring;
    }

    /**
     * Set whether this is a recurring event.
     *
     * @param bool $is_recurring Whether this is a recurring event.
     */
    public function set_is_recurring( $is_recurring ) {
        $this->is_recurring = $is_recurring;
    }

    /**
     * Get the event status.
     *
     * @return string
     */
    public function get_status() {
        return $this->status;
    }

    /**
     * Set the event status.
     *
     * @param string $status The event status.
     */
    public function set_status( $status ) {
        $this->status = $status;
    }

    /**
     * Get the event type.
     *
     * @return string
     */
    public function get_event_type() {
        return $this->event_type;
    }

    /**
     * Set the event type.
     *
     * @param string $event_type The event type.
     */
    public function set_event_type( $event_type ) {
        $this->event_type = $event_type;
    }

    /**
     * Get the buffer time.
     *
     * @return int
     */
    public function get_buffer_time() {
        return $this->buffer_time;
    }

    /**
     * Set the buffer time.
     *
     * @param int $buffer_time The buffer time in minutes.
     */
    public function set_buffer_time( $buffer_time ) {
        $this->buffer_time = $buffer_time;
    }

    /**
     * Get the event price.
     *
     * @return float
     */
    public function get_price() {
        return $this->price;
    }

    /**
     * Set the event price.
     *
     * @param float $price The event price.
     */
    public function set_price( $price ) {
        $this->price = $price;
    }

    /**
     * Get the featured image.
     *
     * @return string|int
     */
    public function get_featured_image() {
        return $this->featured_image;
    }

    /**
     * Set the featured image.
     *
     * @param string|int $featured_image The featured image.
     */
    public function set_featured_image( $featured_image ) {
        $this->featured_image = $featured_image;
    }



    /**
     * Get the formatted event date.
     *
     * @return string
     */
    public function get_formatted_date() {
        if ( empty( $this->date ) ) {
            return '';
        }

        $date = new \DateTime( $this->date );
        return $date->format( 'F j, Y' );
    }

    /**
     * Get the formatted event time.
     *
     * @return string
     */
    public function get_formatted_time() {
        if ( empty( $this->time ) ) {
            return '';
        }

        $time = new \DateTime( $this->time );
        return $time->format( 'g:i A' );
    }

    /**
     * Convert event to array.
     *
     * @return array
     */
    public function to_array() {
        return [
            'id'                 => $this->id,
            'title'              => $this->title,
            'description'        => $this->description,
            'date'               => $this->date,
            'time'               => $this->time,
            'duration'           => $this->duration,
            'location'           => $this->location,
            'max_attendees'      => $this->max_attendees,
            'booking_cutoff'     => $this->booking_cutoff,
            'allow_waitlist'     => $this->allow_waitlist,
            'recurrence_pattern' => $this->recurrence_pattern,
            'recurrence_count'   => $this->recurrence_count,
            'recurrence_end'     => $this->recurrence_end,
            'parent_event_id'    => $this->parent_event_id,
            'is_recurring'       => $this->is_recurring,
            'status'             => $this->status,
            'event_type'         => $this->event_type,
            'buffer_time'        => $this->buffer_time,
            'price'              => $this->price,
            'featured_image'     => $this->featured_image,
        ];
    }
}
