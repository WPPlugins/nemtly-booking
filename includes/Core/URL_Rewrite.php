<?php
/**
 * URL Rewrite Handler for Booking Pages
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Core;

class URL_Rewrite {

    /**
     * Initialize rewrite rules
     */
    public function __construct() {
        add_action( 'init', [ $this, 'add_booking_rewrite_rules' ] );
        add_filter( 'query_vars', [ $this, 'add_booking_query_vars' ] );
        add_filter( 'template_include', [ $this, 'load_booking_template' ] );

        // Flush rewrite rules on plugin activation
        register_activation_hook( NEMTLY_BOOKING_FILE, [ $this, 'flush_rewrite_rules' ] );
    }

    /**
     * Add rewrite rules for booking pages
     */
    public function add_booking_rewrite_rules() {
        // Option 1: /book-event/event-slug/
        add_rewrite_rule(
            '^book-event/([^/]+)/?$',
            'index.php?book_event_slug=$matches[1]',
            'top'
        );

        // Option 2: /events/event-slug/booking/ (TEC-style)
        add_rewrite_rule(
            '^events/([^/]+)/booking/?$',
            'index.php?event_slug=$matches[1]&booking_page=1',
            'top'
        );

        // Option 3: /book-event/{event-slug}/ (preferred - clean URLs)
        add_rewrite_rule(
            '^book-event/([^/]+)/?$',
            'index.php?book_event_slug=$matches[1]',
            'top'
        );
    }

    /**
     * Add custom query variables
     *
     * @param array $vars Array of existing query variables.
     * @return array Modified array of query variables.
     */
    public function add_booking_query_vars( $vars ) {
        $vars[] = 'book_event_slug';
        $vars[] = 'event_slug';
        $vars[] = 'booking_page';
        return $vars;
    }

    /**
     * Load booking template
     *
     * @param string $template Template path.
     * @return string Modified template path.
     */
    public function load_booking_template( $template ) {
        // Check if this is a booking page request
        $booking_slug    = get_query_var( 'book_event_slug' );
        $event_slug      = get_query_var( 'event_slug' );
        $is_booking_page = get_query_var( 'booking_page' );

        if ( $booking_slug || ( $event_slug && $is_booking_page ) ) {
            // Determine which slug to use
            $slug = ! empty( $booking_slug ) ? $booking_slug : $event_slug;

            // Try to find the event by slug
            $event = $this->get_event_by_slug( $slug );

            if ( $event ) {
                // Set up global post data for the event
                global $wp_query;
                $wp_query->queried_object    = $event;
                $wp_query->queried_object_id = $event->ID;
                $wp_query->is_singular       = true;
                $wp_query->is_page           = false;
                $wp_query->is_single         = true;

                // Load booking template
                $booking_template = NEMTLY_BOOKING_DIR . 'templates/booking-page.php';

                if ( file_exists( $booking_template ) ) {
                    return $booking_template;
                }

                // Fallback to single event template with booking context
                $single_template = NEMTLY_BOOKING_DIR . 'templates/single-nemtly_event.php';
                if ( file_exists( $single_template ) ) {
                    return $single_template;
                }
            }
        }

        return $template;
    }

    /**
     * Get event by slug
     *
     * @param string $slug Event slug.
     * @return WP_Post|null Event post object or null if not found.
     */
    private function get_event_by_slug( $slug ) {
        $args = [
            'post_type'   => 'nemtly_event',
            'name'        => $slug,
            'post_status' => 'publish',
            'numberposts' => 1,
        ];

        $posts = get_posts( $args );
        return ! empty( $posts ) ? $posts[0] : null;
    }

    /**
     * Flush rewrite rules
     *
     * @return void
     */
    public function flush_rewrite_rules() {
        $this->add_booking_rewrite_rules();
        flush_rewrite_rules();
    }
}
