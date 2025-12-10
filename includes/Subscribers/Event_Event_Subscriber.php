<?php
/**
 * Event Event Subscriber
 *
 * Handles event-related events
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Subscribers;

use NemtlyBooking\Interfaces\Event_Subscriber_Interface;

/**
 * Event Event Subscriber class
 *
 * @since PBUKING_SINCE
 */
class Event_Event_Subscriber implements Event_Subscriber_Interface {

    /**
     * Get subscribed events
     *
     * @since PBUKING_SINCE
     *
     * @return array Array of event names and their corresponding methods.
     */
    public function get_subscribed_events() {
        return [
            'event.created'     => 'on_event_created',
            'event.updated'     => 'on_event_updated',
            'event.deleted'     => 'on_event_deleted',
            'event.published'   => 'on_event_published',
            'event.unpublished' => 'on_event_unpublished',
        ];
    }

    /**
     * Handle event created event
     *
     * @since PBUKING_SINCE
     *
     * @param array $data Event data.
     *
     * @return array Modified event data.
     */
    public function on_event_created( $data ) {
        // Log event creation
        error_log( 'Event created: ' . wp_json_encode( $data ) );

        // Clear related caches
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_clear_event_cache', $data['event_id'] );
        }

        // Update event statistics
        do_action( 'nemtly_booking_update_event_stats' );

        return $data;
    }

    /**
     * Handle event updated event
     *
     * @since PBUKING_SINCE
     *
     * @param array $data Event data.
     *
     * @return array Modified event data.
     */
    public function on_event_updated( $data ) {
        // Log event update
        error_log( 'Event updated: ' . wp_json_encode( $data ) );

        // Clear related caches
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_clear_event_cache', $data['event_id'] );
        }

        // Notify existing bookings if significant changes
        if ( isset( $data['event_id'] ) && isset( $data['changes'] ) ) {
            $significant_changes     = [ 'event_date', 'event_time', 'location', 'capacity' ];
            $has_significant_changes = ! empty( array_intersect( $significant_changes, array_keys( $data['changes'] ) ) );

            if ( $has_significant_changes ) {
                do_action( 'nemtly_booking_notify_booking_changes', $data['event_id'], $data['changes'] );
            }
        }

        return $data;
    }

    /**
     * Handle event deleted event
     *
     * @since PBUKING_SINCE
     *
     * @param array $data Event data.
     *
     * @return array Modified event data.
     */
    public function on_event_deleted( $data ) {
        // Log event deletion
        error_log( 'Event deleted: ' . wp_json_encode( $data ) );

        // Clear related caches
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_clear_event_cache', $data['event_id'] );
        }

        // Cancel all bookings for this event
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_cancel_event_bookings', $data['event_id'] );
        }

        // Update event statistics
        do_action( 'nemtly_booking_update_event_stats' );

        return $data;
    }

    /**
     * Handle event published event
     *
     * @since PBUKING_SINCE
     *
     * @param array $data Event data.
     *
     * @return array Modified event data.
     */
    public function on_event_published( $data ) {
        // Log event publication
        error_log( 'Event published: ' . wp_json_encode( $data ) );

        // Clear related caches
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_clear_event_cache', $data['event_id'] );
        }

        // Update event statistics
        do_action( 'nemtly_booking_update_event_stats' );

        return $data;
    }

    /**
     * Handle event unpublished event
     *
     * @since PBUKING_SINCE
     *
     * @param array $data Event data.
     *
     * @return array Modified event data.
     */
    public function on_event_unpublished( $data ) {
        // Log event unpublication
        error_log( 'Event unpublished: ' . wp_json_encode( $data ) );

        // Clear related caches
        if ( isset( $data['event_id'] ) ) {
            do_action( 'nemtly_booking_clear_event_cache', $data['event_id'] );
        }

        // Update event statistics
        do_action( 'nemtly_booking_update_event_stats' );

        return $data;
    }
}
