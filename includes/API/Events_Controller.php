<?php
/**
 * Events REST API Controller
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\API;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;
use WP_Query;
use NemtlyBooking\Core\Event_Creator;
use NemtlyBooking\Services\Recurrence_Calculator;
use NemtlyBooking\Services\Booking_Service;
use NemtlyBooking\Services\Event_Service;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;
use NemtlyBooking\Core\Event_Manager;
use NemtlyBooking\Core\Container;

/**
 * Events Controller class
 *
 * Handles REST API endpoints for events
 *
 * @since PBOOKING_SINCE
 */
class Events_Controller extends Nemtly_API {

    /**
     * Rest base for the current object
     *
     * @var string
     */
    protected $rest_base = 'events';

    /**
     * Dependency injection container
     *
     * @var Container
     */
    private $container;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Container $container Dependency injection container.
     */
    public function __construct( Container $container ) {
        parent::__construct();
        $this->container = $container;
    }

    /**
     * Register the routes for events
     *
     * @since PBOOKING_SINCE
     */
    public function register_routes() {
        // Register collection endpoints
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => $this->get_collection_params(),
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => $this->get_endpoint_args_for_item_schema(),
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Add duplicate endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/duplicate',
            [
                'args' => [
                    'id' => [
                        'description' => __( 'Unique identifier for the event to duplicate.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'duplicate_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Register single event endpoints
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                'args'   => [
                    'id' => [
                        'description' => __( 'Unique identifier for the event.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => [
                        'context' => $this->get_context_param( [ 'default' => 'view' ] ),
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => [
                        'force' => [
                            'type'        => 'boolean',
                            'default'     => false,
                            'description' => __( 'Whether to bypass trash and force deletion.', 'nemtly-booking' ),
                        ],
                    ],
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Frontend events endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/frontend',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'get_frontend_events' ],
                    'permission_callback' => [ $this, 'check_public_permissions' ],
                    'args'                => [
                        'filter' => [
                            'type'        => 'string',
                            'default'     => 'all',
                            'description' => __( 'Filter events by date range.', 'nemtly-booking' ),
                            'enum'        => [ 'all', 'today', 'this-week', 'this-month' ],
                        ],
                        'page'   => [
                            'type'        => 'integer',
                            'default'     => 1,
                            'description' => __( 'Page number.', 'nemtly-booking' ),
                        ],
                        'limit'  => [
                            'type'        => 'integer',
                            'default'     => 12,
                            'description' => __( 'Number of events per page.', 'nemtly-booking' ),
                        ],
                    ],
                ],
            ]
        );

        // Event availability endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/availability',
            [
                'args' => [
                    'id' => [
                        'description' => __( 'Unique identifier for the event.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_event_availability' ],
                    'permission_callback' => [ $this, 'check_public_permissions' ], // Public access with rate limiting
                ],
            ]
        );

        // Public nonce endpoint for frontend security
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/public-nonce',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_public_nonce_endpoint' ],
                    'permission_callback' => '__return_true', // Always allow access to get nonce
                ],
            ]
        );
    }

    /**
     * Get a collection of events
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function get_items( $request ) {
        $per_page     = ! empty( $request->get_param( 'per_page' ) ) ? intval(
            $request->get_param( 'per_page' )
        ) : 10;
        $page         = ! empty( $request->get_param( 'page' ) ) ? intval( $request->get_param( 'page' ) ) : 1;
        $status_param = ! empty( $request->get_param( 'status' ) ) ? $request->get_param( 'status' ) : 'any';
        // Handle multiple statuses (comma-separated or array)
        if ( is_array( $status_param ) ) {
            $statuses = array_map( 'sanitize_text_field', $status_param );
        } elseif ( strpos( $status_param, ',' ) !== false ) {
            // Split first, then sanitize each status individually
            $statuses = array_map(
                'sanitize_text_field',
                array_map( 'trim', explode( ',', $status_param ) )
            );
        } else {
            $statuses = [ sanitize_text_field( $status_param ) ];
        }
        $status          = in_array( 'any', $statuses, true ) ? 'any' : $statuses;
        $search          = ! empty( $request->get_param( 'search' ) ) ? sanitize_text_field(
            $request->get_param( 'search' )
        ) : '';
        $include_virtual = $request->get_param( 'include_virtual' ) ?? false;

        // Handle date range for virtual instances
        $start_date = $request->get_param( 'start_date' ) ?? gmdate( 'Y-m-d' );
        $end_date   = $request->get_param( 'end_date' ) ?? gmdate( 'Y-m-d', strtotime( '+30 days' ) );

        if ( $include_virtual ) {
            // Use Recurrence_Calculator for mixed results (master + virtual)
            $calculator    = new Recurrence_Calculator();
            $all_instances = $calculator->get_instances_for_range( $start_date, $end_date );
            // Apply pagination
            $total_items = count( $all_instances );
            $offset      = ( $page - 1 ) * $per_page;
            $events      = array_slice( $all_instances, $offset, $per_page );
        } else {
            // Legacy mode: only return master events (no virtual instances)
            $offset     = ( $page - 1 ) * $per_page;
            $query_args = [
                'post_type'      => 'nemtly_event',
                'posts_per_page' => $per_page,
                'offset'         => $offset,
                'orderby'        => 'meta_value',
                'meta_key'       => Event_Creator::META_EVENT_DATE,
            ];
            // Add search if provided
            if ( $search ) {
                $query_args['s'] = $search;
            }
            // Add status filter if provided
            if ( $status && 'any' !== $status ) {
                // WordPress WP_Query supports both single status and array of statuses
                $query_args['post_status'] = is_array( $status ) ? $status : $status;
            }
            $query  = new WP_Query( $query_args );
            $events = [];
            if ( $query->have_posts() ) {
                while ( $query->have_posts() ) {
                    $query->the_post();
                    $post       = get_post();
                    $event_data = $this->prepare_item_for_response( $post, $request );
                    $events[]   = $this->prepare_response_for_collection( $event_data );
                }
            }
            wp_reset_postdata();
            $total_items = $query->found_posts;
        }

        $total_pages = $per_page > 0 ? (int) ceil( $total_items / $per_page ) : 1;

        return rest_ensure_response(
            [
                'success'    => true,
                'result'     => $events,
                'pagination' => [
                    'total_pages'  => $total_pages,
                    'total_items'  => $total_items,
                    'per_page'     => $per_page,
                    'current_page' => $page,
                ],
            ]
        );
    }

    /**
     * Get a single event
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function get_item( $request ) {
        $id = $request->get_param( 'id' );
        // Check if this is a virtual instance ID (contains underscore)
        if ( strpos( $id, '_' ) !== false ) {
            $calculator       = new Recurrence_Calculator();
            $virtual_instance = $calculator->get_virtual_instance( $id );
            if ( ! $virtual_instance ) {
                return new WP_Error(
                    'nemtly_booking_virtual_instance_not_found',
                    __( 'Virtual event instance not found.', 'nemtly-booking' ),
                    [ 'status' => 404 ]
                );
            }

            return rest_ensure_response( $virtual_instance->prepare_for_response() );
        }
        // Handle regular master event
        $post = get_post( $id );
        if ( ! $post || 'nemtly_event' !== $post->post_type ) {
            return new WP_Error(
                'nemtly_booking_event_not_found',
                __( 'Event not found.', 'nemtly-booking' ),
                [ 'status' => 404 ]
            );
        }
        $response = $this->prepare_item_for_response( $post, $request );
        $data     = $response->get_data();

        return rest_ensure_response(
            [
                'success' => true,
                'result'  => $data,
            ]
        );
    }

    /**
     * Delete a single event
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function delete_item( $request ) {
        $post = get_post( $request->get_param( 'id' ) );
        if ( ! $post || 'nemtly_event' !== $post->post_type ) {
            return new WP_Error(
                'nemtly_booking_event_not_found',
                __( 'Event not found.', 'nemtly-booking' ),
                [ 'status' => 404 ]
            );
        }
        $force = $request->get_param( 'force' );
        if ( $force ) {
            $result = wp_delete_post( $post->ID, true );
        } else {
            $result = wp_trash_post( $post->ID );
        }
        if ( ! $result ) {
            return new WP_Error(
                'nemtly_booking_cannot_delete',
                __( 'The event cannot be deleted.', 'nemtly-booking' ),
                [ 'status' => 500 ]
            );
        }
        $data = $this->prepare_item_for_response( $post, $request );

        return rest_ensure_response( $data );
    }

    /**
     * Get frontend events
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response|WP_Error Response object or WP_Error.
     */
    public function get_frontend_events( $request ) {
        $filter = sanitize_text_field( $request->get_param( 'filter' ) ?? 'all' );
        $page   = absint( $request->get_param( 'page' ) ?? 1 );
        $limit  = absint( $request->get_param( 'limit' ) ?? 12 );

        // Validate filter
        $valid_filters = [ 'all', 'today', 'this-week', 'this-month' ];
        if ( ! in_array( $filter, $valid_filters, true ) ) {
            return new WP_Error(
                'nemtly_booking_invalid_filter',
                __( 'Invalid filter parameter.', 'nemtly-booking' ),
                [ 'status' => 400 ]
            );
        }

        // Validate pagination parameters
        if ( $page < 1 ) {
            $page = 1;
        }
        if ( $limit < 1 || $limit > 100 ) {
            $limit = 12; // Default to 12, max 100
        }

        // Get events based on filter
        $events = $this->get_filtered_events( $filter, $page, $limit );

        // Format events for frontend
        $formatted_events = array_map( [ $this, 'format_event_for_frontend' ], $events );

        return [
            'success' => true,
            'data'    => [
                'events'     => $formatted_events,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages'  => $this->get_total_pages( $filter, $limit ),
                    'total_items'  => $this->get_total_items( $filter ),
                ],
            ],
        ];
    }

    /**
     * Get filtered events for frontend
     *
     * @param string $filter Filter type.
     * @param int    $page   Page number.
     * @param int    $limit  Items per page.
     * @return array Array of events.
     */
    private function get_filtered_events( $filter, $page, $limit ) {
        $today = current_time( 'Y-m-d' );
        $args  = [
            'post_type'      => 'nemtly_event',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'paged'          => $page,
            'meta_key'       => 'nemtly_event_date',
            'orderby'        => 'meta_value',
            'order'          => 'ASC',
        ];

        // Add date filtering
        switch ( $filter ) {
            case 'today':
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => $today,
                        'compare' => '=',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            case 'this-week':
                // Future-focused: from today through end of week
                $week_start         = $today; // Start from today, not Monday
                $week_end           = gmdate( 'Y-m-d', strtotime( 'sunday this week' ) );
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => [ $week_start, $week_end ],
                        'compare' => 'BETWEEN',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            case 'this-month':
                // Future-focused: from today through end of month
                $month_start        = $today; // Start from today, not first of month
                $month_end          = gmdate( 'Y-m-t' );
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => [ $month_start, $month_end ],
                        'compare' => 'BETWEEN',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            default: // 'all'
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => $today,
                        'compare' => '>=',
                        'type'    => 'DATE',
                    ],
                ];
                break;
        }

        $query  = new WP_Query( $args );
        $events = [];

        if ( $query->have_posts() ) {
            while ( $query->have_posts() ) {
                $query->the_post();
                $event_id = get_the_ID();
                $events[] = new \NemtlyBooking\Models\Event(
                    [
                        'id'            => $event_id,
                        'title'         => get_the_title(),
                        'description'   => get_the_content(),
                        'date'          => get_post_meta( $event_id, 'nemtly_event_date', true ),
                        'time'          => get_post_meta( $event_id, 'nemtly_event_time', true ),
                        'duration'      => get_post_meta( $event_id, 'nemtly_event_duration', true ),
                        'location'      => get_post_meta( $event_id, 'nemtly_location', true ),
                        'max_attendees' => get_post_meta( $event_id, 'nemtly_max_attendees', true ),
                        'status'        => get_post_status( $event_id ),
                    ]
                );
            }
        }

        wp_reset_postdata();
        return $events;
    }

    /**
     * Format event for frontend display
     *
     * @param Event $event Event object.
     * @return array Formatted event data.
     */
    private function format_event_for_frontend( $event ) {
        $featured_image_id = get_post_thumbnail_id( $event->get_id() );
        $image_url         = '';

        if ( $featured_image_id ) {
            $image_data = wp_get_attachment_image_src( $featured_image_id, 'medium' );
            if ( $image_data ) {
                $image_url = $image_data[0];
            }
        }

        // Get the post object to access the slug
        $post = get_post( $event->get_id() );

        return [
            'id'          => $event->get_id(),
            'title'       => $event->get_title(),
            'description' => $event->get_description(),
            'date'        => $event->get_formatted_date(),
            'time'        => $event->get_formatted_time(),
            'location'    => $event->get_location(),
            'image_url'   => $image_url,
            'is_bookable' => $event->get_status() === 'publish',
            'slug'        => $post ? $post->post_name : '',
            'price'       => (float) $event->get_price(),
            'currency'    => $this->container->get( 'settings_service' )->get_setting( 'currency', 'USD' ),
        ];
    }

    /**
     * Get total pages for pagination
     *
     * @param string $filter Filter type.
     * @param int    $limit  Items per page.
     * @return int Total pages.
     */
    private function get_total_pages( $filter, $limit ) {
        $total_items = $this->get_total_items( $filter );
        return ceil( $total_items / $limit );
    }

    /**
     * Get total items for pagination
     *
     * @param string $filter Filter type.
     * @return int Total items.
     */
    private function get_total_items( $filter ) {
        $today = current_time( 'Y-m-d' );
        $args  = [
            'post_type'      => 'nemtly_event',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => 'nemtly_event_date',
            'orderby'        => 'meta_value',
            'order'          => 'ASC',
        ];

        // Add date filtering
        switch ( $filter ) {
            case 'today':
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => $today,
                        'compare' => '=',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            case 'this-week':
                // Future-focused: from today through end of week
                $week_start         = $today; // Start from today, not Monday
                $week_end           = gmdate( 'Y-m-d', strtotime( 'sunday this week' ) );
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => [ $week_start, $week_end ],
                        'compare' => 'BETWEEN',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            case 'this-month':
                // Future-focused: from today through end of month
                $month_start        = $today; // Start from today, not first of month
                $month_end          = gmdate( 'Y-m-t' );
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => [ $month_start, $month_end ],
                        'compare' => 'BETWEEN',
                        'type'    => 'DATE',
                    ],
                ];
                break;
            default: // 'all'
                $args['meta_query'] = [
                    [
                        'key'     => 'nemtly_event_date',
                        'value'   => $today,
                        'compare' => '>=',
                        'type'    => 'DATE',
                    ],
                ];
                break;
        }

        $query = new WP_Query( $args );
        return $query->found_posts;
    }

    /**
     * Get event availability
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function get_event_availability( $request ) {
        $event_id = (int) $request->get_param( 'id' );

        // Check if event exists and is published
        $post = get_post( $event_id );
        if ( ! $post || 'nemtly_event' !== $post->post_type || 'publish' !== $post->post_status ) {
            return new WP_Error(
                'nemtly_booking_event_not_found',
                __( 'Event not found.', 'nemtly-booking' ),
                [ 'status' => 404 ]
            );
        }

        // Get services from container
        $booking_repository = $this->container->get( 'booking_repository' );
        $event_repository   = $this->container->get( 'event_repository' );
        $event_manager      = $this->container->get( 'event_manager' );
        $booking_service    = $this->container->get( 'booking_service' );

        // Get event data
        $max_attendees  = get_post_meta( $event_id, Event_Creator::META_MAX_ATTENDEES, true );
        $booking_cutoff = get_post_meta( $event_id, Event_Creator::META_BOOKING_CUTOFF, true );
        $event_date     = get_post_meta( $event_id, Event_Creator::META_EVENT_DATE, true );
        $event_time     = get_post_meta( $event_id, Event_Creator::META_EVENT_TIME, true );

        // Count current bookings
        $current_bookings = $booking_repository->count_bookings_for_event( $event_id );

        // Calculate availability
        $is_unlimited    = ( 0 === (int) $max_attendees );
        $available_spots = $is_unlimited ? 999 : ( (int) $max_attendees - $current_bookings );
        $is_available    = $available_spots > 0 || $is_unlimited;

        // Check booking deadline
        $can_book         = true;
        $booking_deadline = null;

        if ( $booking_cutoff && $event_date && $event_time ) {
            $event_datetime     = $event_date . ' ' . $event_time;
            $deadline_timestamp = strtotime( $event_datetime ) - ( (int) $booking_cutoff * 3600 );
            $booking_deadline   = gmdate( 'Y-m-d\TH:i:s\Z', $deadline_timestamp );
            $can_book           = time() < $deadline_timestamp;
        }

        $availability_data = [
            'event_id'         => $event_id,
            'is_available'     => $is_available && $can_book,
            'available_spots'  => $is_unlimited ? 999 : $available_spots,
            'total_capacity'   => $is_unlimited ? 0 : (int) $max_attendees,
            'current_bookings' => $current_bookings,
            'waitlist_count'   => 0, // TODO: Implement waitlist functionality
            'booking_deadline' => $booking_deadline,
            'can_book'         => $can_book,
            'is_unlimited'     => $is_unlimited,
            'message'          => $this->get_availability_message( $is_available, $can_book, $available_spots, $is_unlimited ),
        ];

        return rest_ensure_response(
            [
                'success' => true,
                'result'  => $availability_data,
            ]
        );
    }

    /**
     * Check permissions for public endpoints with rate limiting
     *
     * @since PBOOKING_SINCE
     *
     * @return bool
     */
    public function check_public_permissions() {
        // Allow public access but implement rate limiting
        $ip_address = $this->get_client_ip();
        $cache_key  = 'nemtly_booking_rate_limit_' . md5( $ip_address );

        // Check rate limiting (max 1000 requests per hour per IP for development)
        $request_count = get_transient( $cache_key );
        if ( false === $request_count ) {
            $request_count = 0;
        }

        // For localhost development, allow more requests
        $max_requests = ( '127.0.0.1' === $ip_address || '::1' === $ip_address ) ? 1000 : 100;

        if ( $request_count >= $max_requests ) {
            return false; // Rate limit exceeded
        }

        // Increment request count
        set_transient( $cache_key, $request_count + 1, HOUR_IN_SECONDS );

        // For public endpoints, allow access without requiring nonces
        // Nonces are optional and won't block requests if invalid/not provided
        // This ensures the endpoint is truly public while still allowing authenticated requests

        return true;
    }

    /**
     * Clear rate limit for development
     * Call this function to reset rate limiting
     */
    public function clear_rate_limit() {
        $ip_address = $this->get_client_ip();
        $cache_key  = 'nemtly_booking_rate_limit_' . md5( $ip_address );
        delete_transient( $cache_key );
    }

    /**
     * Get client IP address
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    private function get_client_ip() {
        $ip_keys = [ 'HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR' ];

        foreach ( $ip_keys as $key ) {
            if ( array_key_exists( $key, $_SERVER ) === true ) {
                foreach ( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) as $ip ) {
                    $ip = trim( $ip );
                    if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) !== false ) {
                        return $ip;
                    }
                }
            }
        }

        return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );
    }

    /**
     * Generate a nonce for public API access
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    public static function get_public_nonce() {
        return wp_create_nonce( 'nemtly_booking_public' );
    }

    /**
     * Get public nonce endpoint
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response Response object.
     */
    public function get_public_nonce_endpoint( $request ) {
        return rest_ensure_response(
            [
                'success' => true,
                'nonce'   => self::get_public_nonce(),
            ]
        );
    }

    /**
     * Get availability message
     *
     * @since PBOOKING_SINCE
     *
     * @param bool $is_available Whether spots are available.
     * @param bool $can_book Whether booking is still open.
     * @param int  $available_spots Number of available spots.
     * @param bool $is_unlimited Whether the event has unlimited capacity.
     *
     * @return string
     */
    private function get_availability_message( $is_available, $can_book, $available_spots, $is_unlimited ) {
        if ( ! $can_book ) {
            return __( 'Booking deadline has passed.', 'nemtly-booking' );
        }

        if ( ! $is_available ) {
            return __( 'This event is currently full.', 'nemtly-booking' );
        }

        if ( $is_unlimited ) {
            return __( 'Open for bookings.', 'nemtly-booking' );
        }

        if ( 1 === $available_spots ) {
            return __( '1 spot remaining.', 'nemtly-booking' );
        }

        return sprintf(
            /* translators: %d: number of available spots */
            __( '%d spots remaining.', 'nemtly-booking' ),
            $available_spots
        );
    }

    /**
     * Create a single event
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function create_item( $request ) {
        // Prepare event data for Event_Creator
        $event_data = [
            'title'              => $request->get_param( 'title' ),
            'description'        => $request->get_param( 'content' ),
            'event_date'         => $request->get_param( 'event_date' ),
            'event_time'         => $request->get_param( 'event_time' ),
            'event_duration'     => $request->get_param( 'event_duration' ),
            'location'           => $request->get_param( 'location' ),
            'max_attendees'      => $request->get_param( 'max_attendees' ),
            'booking_cutoff'     => $request->get_param( 'booking_cutoff' ),
            'allow_waitlist'     => $request->get_param( 'allow_waitlist' ),
            'recurrence_pattern' => $request->get_param( 'recurrence_pattern' ),
            'recurrence_count'   => $request->get_param( 'recurrence_count' ),
            'recurrence_end'     => $request->get_param( 'recurrence_end' ),
            'is_recurring'       => $request->get_param( 'is_recurring' ),
            'post_status'        => $request->get_param( 'status' ) ?? 'draft',
            'featured_image'     => $request->get_param( 'featured_image' ),
            'price'              => $request->get_param( 'price' ),
        ];

        // Create event using Event_Creator
        $event_creator = new Event_Creator();
        $result        = $event_creator->create_event( $event_data );
        if ( is_wp_error( $result ) ) {
            return new WP_Error(
                'nemtly_booking_create_failed',
                $result->get_error_message(),
                [ 'status' => 400 ]
            );
        }
        $post = get_post( $result );
        $data = $this->prepare_item_for_response( $post, $request );

        return rest_ensure_response( $data );
    }

    /**
     * Update a single event
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function update_item( $request ) {
        $event_id = $request->get_param( 'id' );

        // Get services from container
        $event_repository = $this->container->get( 'event_repository' );
        $event_manager    = $this->container->get( 'event_manager' );
        $event_service    = $this->container->get( 'event_service' );

        // Prepare event data for update
        $update_data = [];

        // Map request parameters to event data
        if ( $request->get_param( 'title' ) ) {
            $update_data['title'] = $request->get_param( 'title' );
        }
        if ( $request->get_param( 'content' ) ) {
            $update_data['description'] = $request->get_param( 'content' );
        }
        if ( $request->get_param( 'event_date' ) ) {
            $update_data['date'] = $request->get_param( 'event_date' );
        }
        if ( $request->get_param( 'event_time' ) ) {
            $update_data['time'] = $request->get_param( 'event_time' );
        }
        if ( $request->get_param( 'event_duration' ) ) {
            $update_data['duration'] = $request->get_param( 'event_duration' );
        }
        if ( $request->get_param( 'location' ) ) {
            $update_data['location'] = $request->get_param( 'location' );
        }
        if ( $request->get_param( 'max_attendees' ) ) {
            $update_data['max_attendees'] = $request->get_param( 'max_attendees' );
        }
        if ( $request->get_param( 'booking_cutoff' ) ) {
            $update_data['booking_cutoff'] = $request->get_param( 'booking_cutoff' );
        }
        if ( $request->get_param( 'allow_waitlist' ) ) {
            $update_data['allow_waitlist'] = $request->get_param( 'allow_waitlist' );
        }
        if ( $request->get_param( 'recurrence_pattern' ) ) {
            $update_data['recurrence_pattern'] = $request->get_param( 'recurrence_pattern' );
        }
        if ( $request->get_param( 'recurrence_count' ) ) {
            $update_data['recurrence_count'] = $request->get_param( 'recurrence_count' );
        }
        if ( $request->get_param( 'recurrence_end' ) ) {
            $update_data['recurrence_end'] = $request->get_param( 'recurrence_end' );
        }
        if ( $request->get_param( 'is_recurring' ) !== null ) {
            $update_data['is_recurring'] = $request->get_param( 'is_recurring' );
        }
        if ( $request->get_param( 'status' ) ) {
            $update_data['status'] = $request->get_param( 'status' );
        }
        if ( $request->get_param( 'featured_image' ) !== null ) {
            $update_data['featured_image'] = $request->get_param( 'featured_image' );
        }
        if ( $request->get_param( 'price' ) !== null ) {
            $update_data['price'] = $request->get_param( 'price' );
        }

        try {
            // Update event using Event_Service
            $updated_event = $event_service->update_event( $event_id, $update_data );

            // Get the updated post for response preparation
            $updated_post = get_post( $updated_event->get_id() );
            $data         = $this->prepare_item_for_response( $updated_post, $request );

            return rest_ensure_response( $data );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'nemtly_booking_update_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Prepare a single event output for response
     *
     * @since PBOOKING_SINCE
     *
     * @param \WP_Post         $post    Event post object.
     * @param \WP_REST_Request $request Request object.
     *
     * @return \WP_REST_Response Response object.
     */
    public function prepare_item_for_response( $post, $request ) {
        // Get event meta data using standardized constants
        $event_date         = get_post_meta( $post->ID, Event_Creator::META_EVENT_DATE, true );
        $event_time         = get_post_meta( $post->ID, Event_Creator::META_EVENT_TIME, true );
        $event_duration     = get_post_meta( $post->ID, Event_Creator::META_EVENT_DURATION, true );
        $location           = get_post_meta( $post->ID, Event_Creator::META_LOCATION, true );
        $max_attendees      = get_post_meta( $post->ID, Event_Creator::META_MAX_ATTENDEES, true );
        $booking_cutoff     = get_post_meta( $post->ID, Event_Creator::META_BOOKING_CUTOFF, true );
        $allow_waitlist     = get_post_meta( $post->ID, Event_Creator::META_ALLOW_WAITLIST, true );
        $recurrence_pattern = get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_PATTERN, true );
        $recurrence_count   = get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_COUNT, true );
        $recurrence_end     = get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_END, true );
        $parent_event_id    = get_post_meta( $post->ID, Event_Creator::META_PARENT_EVENT_ID, true );
        $is_recurring       = get_post_meta( $post->ID, Event_Creator::META_IS_RECURRING, true );
        $price              = get_post_meta( $post->ID, Event_Creator::META_PRICE, true );
        $featured_image_id  = get_post_thumbnail_id( $post->ID );
        $featured_image_url = $featured_image_id ? wp_get_attachment_url( $featured_image_id ) : '';
        $data               = [
            'id'                 => $post->ID,
            'title'              => [
                'rendered' => $post->post_title,
            ],
            'content'            => [
                'rendered' => wp_kses_post( wpautop( $post->post_content ) ),
            ],
            'status'             => $post->post_status,
            'event_date'         => $event_date,
            'event_time'         => $event_time,
            'event_duration'     => $event_duration,
            'location'           => $location,
            'max_attendees'      => $max_attendees,
            'booking_cutoff'     => $booking_cutoff,
            'allow_waitlist'     => (bool) $allow_waitlist,
            'recurrence_pattern' => $recurrence_pattern,
            'recurrence_count'   => $recurrence_count,
            'recurrence_end'     => $recurrence_end,
            'parent_event_id'    => $parent_event_id,
            'is_recurring'       => (bool) $is_recurring,
            'price'              => (float) $price,
            'featured_image'     => $featured_image_url,
            'created_at'         => $post->post_date,
            'updated_at'         => $post->post_modified,
        ];
        if ( ! empty( $post->post_title ) ) {
            $data['title'] = [ 'rendered' => $post->post_title ];
            $data['slug']  = $post->post_name;
        }
        $context  = ! empty( $request['context'] ) ? $request['context'] : 'view';
        $data     = $this->add_additional_fields_to_object( $data, $request );
        $data     = $this->filter_response_by_context( $data, $context );
        $response = rest_ensure_response( $data );

        return apply_filters( 'nemtly_booking_rest_prepare_event', $response, $post, $request );
    }

    /**
     * Get the Event schema, conforming to JSON Schema
     *
     * @since PBOOKING_SINCE
     *
     * @return array
     */
    public function get_item_schema() {
        $schema = [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'event',
            'type'       => 'object',
            'properties' => [
                'id'                 => [
                    'description' => __( 'Unique identifier for the event.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'context'     => [ 'view', 'edit', 'embed' ],
                    'readonly'    => true,
                ],
                'title'              => [
                    'description' => __( 'The event title.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'context'     => [ 'view', 'edit', 'embed' ],
                    'required'    => true,
                ],
                'content'            => [
                    'description' => __( 'The event description.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'context'     => [ 'view', 'edit' ],
                ],
                'event_date'         => [
                    'description' => __( 'Event date in Y-m-d format.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date',
                    'context'     => [ 'view', 'edit' ],
                    'required'    => true,
                ],
                'event_time'         => [
                    'description' => __( 'Event time in H:i format.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'pattern'     => '^([01]?[0-9]|2[0-3]):[0-5][0-9]$',
                    'context'     => [ 'view', 'edit' ],
                    'required'    => true,
                ],
                'event_duration'     => [
                    'description' => __( 'Event duration in minutes.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'minimum'     => 15,
                    'context'     => [ 'view', 'edit' ],
                    'default'     => 60,
                ],
                'location'           => [
                    'description' => __( 'Event location.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'context'     => [ 'view', 'edit' ],
                ],
                'max_attendees'      => [
                    'description' => __( 'Maximum number of attendees (0 = unlimited).', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'minimum'     => 0,
                    'context'     => [ 'view', 'edit' ],
                    'default'     => 0,
                ],
                'booking_cutoff'     => [
                    'description' => __( 'Stop bookings X hours before event (0 = no cutoff).', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'minimum'     => 0,
                    'context'     => [ 'view', 'edit' ],
                    'default'     => 0,
                ],
                'allow_waitlist'     => [
                    'description' => __( 'Allow waitlist when event is full.', 'nemtly-booking' ),
                    'type'        => 'boolean',
                    'context'     => [ 'view', 'edit' ],
                    'default'     => false,
                ],
                'recurrence_pattern' => [
                    'description' => __( 'Recurrence pattern for repeating events.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'enum'        => [ 'none', 'daily', 'weekly', 'monthly', 'yearly' ],
                    'context'     => [ 'view', 'edit' ],
                    'default'     => '',
                ],
                'recurrence_count'   => [
                    'description' => __( 'Number of times to repeat event.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'minimum'     => 1,
                    'maximum'     => 365,
                    'context'     => [ 'view', 'edit' ],
                    'default'     => 1,
                ],
                'recurrence_end'     => [
                    'description' => __( 'End date for recurring events.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date',
                    'context'     => [ 'view', 'edit' ],
                ],
                'parent_event_id'    => [
                    'description' => __( 'Parent event ID for recurring events.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
                'is_recurring'       => [
                    'description' => __( 'Whether this is a recurring event instance.', 'nemtly-booking' ),
                    'type'        => 'boolean',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
                'created_at'         => [
                    'description' => __( 'Event creation date.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date-time',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
                'updated_at'         => [
                    'description' => __( 'Event last modified date.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date-time',
                    'context'     => [ 'view', 'edit' ],
                    'readonly'    => true,
                ],
                'price'              => [
                    'description' => __( 'Event price.', 'nemtly-booking' ),
                    'type'        => 'number',
                    'minimum'     => 0,
                    'context'     => [ 'view', 'edit' ],
                    'default'     => 0,
                ],
            ],
        ];

        return $this->add_additional_fields_schema( $schema );
    }

    /**
     * Get the query params for collections
     *
     * @since PBOOKING_SINCE
     *
     * @return array Collection parameters.
     */
    public function get_collection_params() {
        $params = parent::get_collection_params();
        // Pagination parameters
        $params['page']     = [
            'description'       => __( 'Current page of the collection.', 'nemtly-booking' ),
            'type'              => 'integer',
            'default'           => 1,
            'sanitize_callback' => 'absint',
            'validate_callback' => 'rest_validate_request_arg',
            'minimum'           => 1,
        ];
        $params['per_page'] = [
            'description'       => __( 'Maximum number of items to be returned in result set.', 'nemtly-booking' ),
            'type'              => 'integer',
            'default'           => 10,
            'minimum'           => 1,
            'maximum'           => 100,
            'sanitize_callback' => 'absint',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        // Search parameter
        $params['search'] = [
            'description'       => __( 'Limit results to those matching a string.', 'nemtly-booking' ),
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        // Ordering parameters
        $params['orderby'] = [
            'description'       => __( 'Sort collection by event attribute.', 'nemtly-booking' ),
            'type'              => 'string',
            'default'           => 'meta_value',
            'enum'              => [
                'date',
                'title',
                'modified',
                'meta_value',
            ],
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        $params['order']   = [
            'description'       => __( 'Order sort attribute ascending or descending.', 'nemtly-booking' ),
            'type'              => 'string',
            'default'           => 'ASC',
            'enum'              => [ 'ASC', 'DESC' ],
            'sanitize_callback' => function ( $value ) {
                return strtoupper( sanitize_text_field( $value ) );
            },
            'validate_callback' => 'rest_validate_request_arg',
        ];
        // Event status filter (using WordPress post_status)
        // Allow single status or comma-separated statuses (e.g., 'publish', 'draft', 'publish,draft')
        $params['status'] = [
            'description'       => __( 'Limit result set to events with specific status(es). Can be a single status or comma-separated values (e.g., publish,draft).', 'nemtly-booking' ),
            'type'              => 'string',
            'sanitize_callback' => function ( $value ) {
                return sanitize_text_field( $value );
            },
            'validate_callback' => function ( $value, $request, $param ) {
                $valid_statuses = [ 'draft', 'publish', 'future', 'trash', 'any' ];
                // Split comma-separated values
                $statuses = array_map( 'trim', explode( ',', $value ) );
                // Check if all statuses are valid
                foreach ( $statuses as $status ) {
                    if ( ! in_array( $status, $valid_statuses, true ) ) {
                        return false;
                    }
                }
                return true;
            },
        ];
        // Virtual instances parameters
        $params['include_virtual'] = [
            'description'       => __( 'Include virtual recurring event instances.', 'nemtly-booking' ),
            'type'              => 'boolean',
            'default'           => false,
            'sanitize_callback' => 'rest_sanitize_boolean',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        $params['start_date']      = [
            'description'       => __( 'Start date for event range (Y-m-d format).', 'nemtly-booking' ),
            'type'              => 'string',
            'format'            => 'date',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        $params['end_date']        = [
            'description'       => __( 'End date for event range (Y-m-d format).', 'nemtly-booking' ),
            'type'              => 'string',
            'format'            => 'date',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        return $params;
    }

    /**
     * Duplicate a single event
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function duplicate_item( $request ) {
        $post = get_post( $request->get_param( 'id' ) );
        if ( ! $post || 'nemtly_event' !== $post->post_type ) {
            return new WP_Error(
                'nemtly_booking_event_not_found',
                __( 'Event not found.', 'nemtly-booking' ),
                [ 'status' => 404 ]
            );
        }
        // Get all event meta data
        $event_data = [
            'title'              => $post->post_title . ' (Copy)',
            'description'        => $post->post_content,
            'event_date'         => get_post_meta( $post->ID, Event_Creator::META_EVENT_DATE, true ),
            'event_time'         => get_post_meta( $post->ID, Event_Creator::META_EVENT_TIME, true ),
            'event_duration'     => get_post_meta( $post->ID, Event_Creator::META_EVENT_DURATION, true ),
            'location'           => get_post_meta( $post->ID, Event_Creator::META_LOCATION, true ),
            'max_attendees'      => get_post_meta( $post->ID, Event_Creator::META_MAX_ATTENDEES, true ),
            'booking_cutoff'     => get_post_meta( $post->ID, Event_Creator::META_BOOKING_CUTOFF, true ),
            'allow_waitlist'     => get_post_meta( $post->ID, Event_Creator::META_ALLOW_WAITLIST, true ),
            'recurrence_pattern' => get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_PATTERN, true ),
            'recurrence_count'   => get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_COUNT, true ),
            'recurrence_end'     => get_post_meta( $post->ID, Event_Creator::META_RECURRENCE_END, true ),
            'price'              => get_post_meta( $post->ID, Event_Creator::META_PRICE, true ),
            'post_status'        => 'draft', // Always create duplicates as drafts
        ];
        // Create the duplicate event
        $event_creator = new Event_Creator();
        $result        = $event_creator->create_event( $event_data );
        if ( is_wp_error( $result ) ) {
            return new WP_Error(
                'nemtly_booking_duplicate_failed',
                $result->get_error_message(),
                [ 'status' => 400 ]
            );
        }
        $duplicated_post = get_post( $result );
        $data            = $this->prepare_item_for_response( $duplicated_post, $request );

        return rest_ensure_response( $data );
    }
}
