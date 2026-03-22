<?php
/**
 * Shortcodes handler
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Core;

class Shortcodes {

    /**
     * Initialize shortcodes
     */
    public function __construct() {
        $this->register_shortcodes();
    }

    /**
     * Register all shortcodes
     */
    public function register_shortcodes() {
        add_shortcode( 'nemtly_booking_form', [ $this, 'booking_form_shortcode' ] );
        add_shortcode( 'nemtly_event_list', [ $this, 'event_list_shortcode' ] );
        add_shortcode( 'nemtly_events_new', [ $this, 'events_new_layout_shortcode' ] );
    }

    /**
     * Booking form shortcode
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public function booking_form_shortcode( $atts ) {
        // Parse attributes
        $atts = shortcode_atts(
            [
                'event_id' => '',
                'class'    => '',
            ],
            $atts,
            'nemtly_booking_form'
        );

        // Validate event ID
        $event_id = ! empty( $atts['event_id'] ) ? absint( $atts['event_id'] ) : 0;

        // If no ID provided, try to get current post ID
        if ( ! $event_id ) {
            $event_id = get_the_ID();
        }

        // Check if event exists
        if ( ! $this->event_exists( $event_id ) ) {
            return '';
        }

        // Enqueue scripts and styles
        $this->enqueue_booking_form_assets();

        // Generate unique container ID
        $container_id = 'nb-booking-form-' . $event_id . '-' . wp_rand( 1000, 9999 );

        // Get additional CSS classes
        $css_class = sanitize_html_class( $atts['class'] );

        ob_start();
        ?>
        <div id="<?php echo esc_attr( $container_id ); ?>"
            class="nemtly-booking-form-container <?php echo esc_attr( $css_class ); ?>"
            data-event-id="<?php echo esc_attr( $event_id ); ?>">
            <div class="nb-loading">
                <?php esc_html_e( 'Loading booking form...', 'nemtly-booking' ); ?>
            </div>
        </div>
        <?php

        return ob_get_clean();
    }

    /**
     * Event list shortcode
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public function event_list_shortcode( $atts ) {
        // Parse attributes
        $atts = shortcode_atts(
            [
                'limit'           => 12,
                'order'           => 'ASC',
                'orderby'         => 'event_date',
                'show_form'       => 'false',
                'show_filters'    => 'true',
                'show_pagination' => 'true',
                'class'           => '',
            ],
            $atts,
            'nemtly_event_list'
        );

        // Validate and sanitize attributes
        $limit           = absint( $atts['limit'] );
        $order           = in_array( strtoupper( $atts['order'] ), [ 'ASC', 'DESC' ], true ) ? strtoupper( $atts['order'] ) : 'ASC';
        $orderby         = in_array( $atts['orderby'], [ 'event_date', 'title', 'created' ], true ) ? $atts['orderby'] : 'event_date';
        $show_form       = 'true' === $atts['show_form'];
        $show_filters    = 'true' === $atts['show_filters'];
        $show_pagination = 'true' === $atts['show_pagination'];
        $css_class       = sanitize_html_class( $atts['class'] );

        // Get events
        $events = $this->get_upcoming_events( $limit, $order, $orderby );

        // Enqueue frontend assets
        $this->enqueue_frontend_events_assets();

        ob_start();
        ?>
        <div class="nb-events-display <?php echo esc_attr( $css_class ); ?>"
            data-limit="<?php echo esc_attr( $limit ); ?>"
            data-show-filters="<?php echo esc_attr( $show_filters ? 'true' : 'false' ); ?>"
            data-show-pagination="<?php echo esc_attr( $show_pagination ? 'true' : 'false' ); ?>">
            <!-- React component will render the content -->
        </div>
        <?php

        return ob_get_clean();
    }

    /**
     * Check if event exists
     *
     * @param int $event_id Event ID.
     * @return bool
     */
    private function event_exists( $event_id ) {
        $post = get_post( $event_id );
        return $post && 'nemtly_event' === $post->post_type && 'publish' === $post->post_status;
    }

    /**
     * Get upcoming events
     *
     * @param int    $limit   Number of events to retrieve.
     * @param string $order   Sort order.
     * @param string $orderby Sort field.
     * @return array Array of Event objects.
     */
    private function get_upcoming_events( $limit, $order, $orderby ) {
        $today = current_time( 'Y-m-d' );

        $args = [
            'post_type'      => 'nemtly_event',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'meta_query'     => [
                [
                    'key'     => 'nemtly_event_date',
                    'value'   => $today,
                    'compare' => '>=',
                    'type'    => 'DATE',
                ],
            ],
            'meta_key'       => 'nemtly_event_date',
            'orderby'        => $orderby,
            'order'          => $order,
        ];

        $posts  = get_posts( $args );
        $events = [];

        foreach ( $posts as $post ) {
            $events[] = new \NemtlyBooking\Models\Event(
                [
                    'id'            => $post->ID,
                    'title'         => $post->post_title,
                    'description'   => $post->post_content,
                    'date'          => get_post_meta( $post->ID, 'nemtly_event_date', true ),
                    'time'          => get_post_meta( $post->ID, 'nemtly_event_time', true ),
                    'duration'      => get_post_meta( $post->ID, 'nemtly_event_duration', true ),
                    'location'      => get_post_meta( $post->ID, 'nemtly_location', true ),
                    'max_attendees' => get_post_meta( $post->ID, 'nemtly_max_attendees', true ),
                    'status'        => get_post_meta( $post->ID, 'nemtly_event_status', true ),
                ]
            );
        }

        return $events;
    }

    /**
     * Enqueue booking form assets
     */
    private function enqueue_booking_form_assets() {
        // Only enqueue if not already enqueued
        if ( ! wp_script_is( 'nemtly-booking-form', 'enqueued' ) ) {
            // Enqueue built styles
            wp_enqueue_style(
                'nemtly-booking-form-styles',
                plugin_dir_url( dirname( __DIR__ ) ) . 'assets/css/booking-form.css',
                [],
                NEMTLY_BOOKING_VERSION
            );

            // Enqueue built scripts
            $asset_path = plugin_dir_path( dirname( __DIR__ ) ) . 'assets/js/booking-form.asset.php';
            $asset      = file_exists( $asset_path ) ? require $asset_path : [
                'dependencies' => [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ],
                'version'      => NEMTLY_BOOKING_VERSION,
            ];

            wp_enqueue_script(
                'nemtly-booking-form',
                plugin_dir_url( dirname( __DIR__ ) ) . 'assets/js/booking-form.js',
                $asset['dependencies'],
                $asset['version'],
                true
            );

            // Localize script
            wp_localize_script(
                'nemtly-booking-form',
                'nemtlyBookingAjax',
                [
                    'nonce'     => wp_create_nonce( 'nemtly_nonce' ),
                    'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                    'restUrl'   => rest_url( 'nemtly-booking/v1/' ),
                    'restNonce' => wp_create_nonce( 'wp_rest' ),
                    'strings'   => [
                        'loading'        => __( 'Loading...', 'nemtly-booking' ),
                        'processing'     => __( 'Processing...', 'nemtly-booking' ),
                        'error'          => __( 'An error occurred. Please try again.', 'nemtly-booking' ),
                        'success'        => __( 'Booking successful!', 'nemtly-booking' ),
                        'confirmBooking' => __( 'Confirm Booking', 'nemtly-booking' ),
                        'cancel'         => __( 'Cancel', 'nemtly-booking' ),
                        'requiredField'  => __( 'This field is required.', 'nemtly-booking' ),
                        'invalidEmail'   => __( 'Please enter a valid email address.', 'nemtly-booking' ),
                    ],
                ]
            );

            // Set up REST API nonce for wp-api-fetch
            wp_add_inline_script(
                'nemtly-booking-form',
                sprintf(
                    'wp.apiFetch.use( wp.apiFetch.createNonceMiddleware( %s ) );',
                    wp_json_encode( wp_create_nonce( 'wp_rest' ) )
                ),
                'before'
            );

            // Set script translations
            wp_set_script_translations( 'nemtly-booking-form', 'nemtly-booking' );
        }
    }

    /**
     * Enqueue frontend assets for event list
     */
    private function enqueue_frontend_events_assets() {
        // Only enqueue if not already enqueued
        if ( ! wp_script_is( 'nemtly-booking-events-frontend', 'enqueued' ) ) {
            // Enqueue built styles
            wp_enqueue_style(
                'nemtly-events-frontend-styles',
                plugin_dir_url( dirname( __DIR__ ) ) . 'assets/css/events-frontend.css',
                [],
                NEMTLY_BOOKING_VERSION
            );

            // Enqueue built scripts
            $asset_path = plugin_dir_path( dirname( __DIR__ ) ) . 'assets/js/events-frontend.asset.php';
            $asset      = file_exists( $asset_path ) ? require $asset_path : [
                'dependencies' => [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ],
                'version'      => NEMTLY_BOOKING_VERSION,
            ];

            wp_enqueue_script(
                'nemtly-events-frontend',
                plugin_dir_url( dirname( __DIR__ ) ) . 'assets/js/events-frontend.js',
                $asset['dependencies'],
                $asset['version'],
                true
            );

            // Localize script
            wp_localize_script(
                'nemtly-events-frontend',
                'nemtlyEventsAjax',
                [
                    'nonce'     => wp_create_nonce( 'nemtly_nonce' ),
                    'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                    'restUrl'   => rest_url( 'nemtly-booking/v1/' ),
                    'restNonce' => wp_create_nonce( 'wp_rest' ),
                    'strings'   => [
                        'loading'        => __( 'Loading...', 'nemtly-booking' ),
                        'processing'     => __( 'Processing...', 'nemtly-booking' ),
                        'error'          => __( 'An error occurred. Please try again.', 'nemtly-booking' ),
                        'success'        => __( 'Booking successful!', 'nemtly-booking' ),
                        'confirmBooking' => __( 'Confirm Booking', 'nemtly-booking' ),
                        'cancel'         => __( 'Cancel', 'nemtly-booking' ),
                        'requiredField'  => __( 'This field is required.', 'nemtly-booking' ),
                        'invalidEmail'   => __( 'Please enter a valid email address.', 'nemtly-booking' ),
                    ],
                ]
            );

            // Set up REST API nonce for wp-api-fetch
            wp_add_inline_script(
                'nemtly-events-frontend',
                sprintf(
                    'wp.apiFetch.use( wp.apiFetch.createNonceMiddleware( %s ) );',
                    wp_json_encode( wp_create_nonce( 'wp_rest' ) )
                ),
                'before'
            );

            // Set script translations
            wp_set_script_translations( 'nemtly-events-frontend', 'nemtly-booking' );
        }
    }

    /**
     * Events new layout shortcode
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public function events_new_layout_shortcode( $atts ) {
        // Parse attributes
        $atts = shortcode_atts(
            [
                'limit'           => 12,
                'order'           => 'ASC',
                'orderby'         => 'event_date',
                'show_filters'    => 'true',
                'show_pagination' => 'true',
                'class'           => '',
            ],
            $atts,
            'nemtly_events_new'
        );

        // Validate and sanitize attributes
        $limit           = absint( $atts['limit'] );
        $order           = in_array( strtoupper( $atts['order'] ), [ 'ASC', 'DESC' ], true ) ? strtoupper( $atts['order'] ) : 'ASC';
        $orderby         = in_array( $atts['orderby'], [ 'event_date', 'title', 'created' ], true ) ? $atts['orderby'] : 'event_date';
        $show_filters    = 'true' === $atts['show_filters'];
        $show_pagination = 'true' === $atts['show_pagination'];
        $css_class       = sanitize_html_class( $atts['class'] );

        // Get events
        $events = $this->get_upcoming_events( $limit, $order, $orderby );

        // Convert Event objects to arrays for template
        $events_data = [];
        foreach ( $events as $event ) {
            $events_data[] = [
                'id'             => $event->get_id(),
                'title'          => $event->get_title(),
                'description'    => $event->get_description(),
                'date'           => $event->get_formatted_date(),
                'time'           => $event->get_time(),
                'location'       => $event->get_location(),
                'featured_image' => $event->get_featured_image_src( 'medium' ),
                'is_bookable'    => $event->is_bookable(),
            ];
        }

        // Set up pagination data
        $pagination = [
            'current_page' => 1,
            'total_pages'  => 1,
            'total_items'  => count( $events_data ),
        ];

        // Set template variables
        $template_vars = [
            'events'          => $events_data,
            'show_filters'    => $show_filters,
            'show_pagination' => $show_pagination,
            'active_filter'   => 'all',
            'pagination'      => $pagination,
        ];

        // Enqueue frontend assets
        $this->enqueue_frontend_events_assets();

        // Start output buffering
        ob_start();

        // Include template
        include plugin_dir_path( dirname( __DIR__ ) ) . 'templates/events-display-new.php';

        return ob_get_clean();
    }
}