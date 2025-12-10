<?php
/**
 * Main Plugin Class
 *
 * @since   PBUKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Core;

use NemtlyBooking\API\Events_Controller;
use NemtlyBooking\Core\Module_Manager;

/**
 * Plugin class
 *
 * Main plugin bootstrap class that initializes all components
 *
 * @since PBUKING_SINCE
 */
class Plugin {

    /**
     * Plugin instance
     *
     * @var Plugin
     */
    private static $instance = null;

    /**
     * Dependency injection container
     *
     * @var Container
     */
    private $container;

    /**
     * Service container
     *
     * @var Service_Container
     */
    private $service_container;

    /**
     * Module manager
     *
     * @var Module_Manager
     */
    private $module_manager;

    /**
     * Events REST controller
     *
     * @var Events_Controller
     */
    private $events_controller;

    /**
     * Admin class holder
     *
     * @var Admin
     */
    private $admin;

    /**
     * URL rewrite handler
     *
     * @var URL_Rewrite
     */
    private $url_rewrite;

    /**
     * Get plugin instance
     *
     * @since PBUKING_SINCE
     *
     * @return Plugin
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Constructor
     *
     * @since PBUKING_SINCE
     */
    private function __construct() {
        $this->define_constants();
        $this->init_container();
        $this->init_hooks();

        // Initialize URL rewrite rules
        $this->url_rewrite = new URL_Rewrite();

        require_once NEMTLY_BOOKING_PATH . 'functions/common.php';
    }

    /**
     * Initialize dependency injection container
     *
     * @since PBUKING_SINCE
     */
    private function init_container() {
        $this->container         = new Container();
        $this->service_container = new Service_Container( $this->container );
        $this->module_manager    = new Module_Manager( $this->container );
        $this->service_container->register_services();
    }

    /**
     * Define plugin constants
     *
     * @since PBUKING_SINCE
     */
    private function define_constants() {
        $this->define( 'NEMTLY_BOOKING_VERSION', '1.0.0' );
        $this->define( 'NEMTLY_BOOKING_FILE', NEMTLY_BOOKING_FILE ); // Use the constant from main file
        $this->define( 'NEMTLY_BOOKING_PATH', plugin_dir_path( NEMTLY_BOOKING_FILE ) );
        $this->define( 'NEMTLY_BOOKING_URL', plugin_dir_url( NEMTLY_BOOKING_FILE ) );
        $this->define( 'NEMTLY_BOOKING_ASSETS', NEMTLY_BOOKING_URL . 'assets' );
        $this->define( 'NEMTLY_BOOKING_INCLUDES', NEMTLY_BOOKING_URL . 'includes' );
    }

    /**
     * Define constant if not already set.
     *
     * @param string $name  The name of the constant to define.
     * @param mixed  $value The value of the constant.
     */
    private function define( $name, $value ) {
        if ( ! defined( $name ) ) {
            define( $name, $value );
        }
    }

    /**
     * Initialize hooks
     *
     * @since PBUKING_SINCE
     */
    private function init_hooks() {
        register_activation_hook( NEMTLY_BOOKING_FILE, [ $this, 'activate' ] );
        register_deactivation_hook( NEMTLY_BOOKING_FILE, [ $this, 'deactivate' ] );
        add_action( 'init', [ $this, 'init' ] );

        // Initialize REST API
        add_action( 'rest_api_init', [ $this, 'init_rest_api' ] );

        // Register post types
        add_action( 'init', [ $this, 'register_post_types' ] );

        // Template loading
        add_filter( 'template_include', [ $this, 'load_event_templates' ] );

        // Add Open Graph meta tags
        add_action( 'wp_head', [ $this, 'add_event_meta_tags' ] );

        // Enqueue single event page scripts
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_single_event_scripts' ] );

        // Initialize admin functionality
        if ( is_admin() ) {
            $this->admin = new Admin();
        }
    }

    /**
     * Initialize plugin
     *
     * @since PBUKING_SINCE
     */
    public function init() {
        // Register custom post types
        $this->register_post_types();

        // Initialize services
        $this->service_container->init_services();

        // Register modules
        $this->register_modules();

        // Initialize modules
        $this->module_manager->initialize_modules();

        // Connect admin with booking module after services are initialized
        if ( is_admin() && $this->admin ) {
            $booking_module = $this->container->get( 'booking_module' );
            $this->admin->set_booking_module( $booking_module );
        }
    }

    /**
     * Register modules
     *
     * @since PBUKING_SINCE
     */
    private function register_modules() {
        // Register core modules
        $event_module   = $this->container->get( 'event_module' );
        $booking_module = $this->container->get( 'booking_module' );

        $this->module_manager->register_module( $event_module );
        $this->module_manager->register_module( $booking_module );

        // Allow third-party modules to be registered
        $additional_modules = apply_filters( 'nemtly_booking_modules', [] );
        foreach ( $additional_modules as $module ) {
            $this->module_manager->register_module( $module );
        }
    }

    /**
     * Initialize REST API
     *
     * @since PBUKING_SINCE
     */
    public function init_rest_api() {
        // Initialize REST API controllers via service container
        $this->service_container->init_api_controllers();
    }

    /**
     * Plugin activation
     *
     * @since PBUKING_SINCE
     */
    public function activate() {
        // Create database tables if needed
        $this->create_tables();
        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation
     *
     * @since PBUKING_SINCE
     */
    public function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Create database tables
     *
     * @since PBUKING_SINCE
     */
    private function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table_name      = nemtly_booking_get_bookings_table();

        $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            event_id bigint(20) NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            booking_uuid varchar(36) NOT NULL,
            booking_status varchar(20) NOT NULL DEFAULT 'pending',
            attendee_name varchar(100) NOT NULL,
            attendee_email varchar(100) NOT NULL,
            attendee_phone varchar(20) DEFAULT NULL,
            booking_date date NOT NULL,
            booking_start datetime DEFAULT NULL,
            booking_end datetime DEFAULT NULL,
            booking_meta longtext DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY booking_uuid (booking_uuid),
            KEY event_id (event_id),
            KEY user_id (user_id),
            KEY booking_status (booking_status),
            KEY booking_date (booking_date)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }



    /**
     * Register custom post types
     *
     * @since PBUKING_SINCE
     */
    public function register_post_types() {
        // Register Event post type
        register_post_type(
            'nemtly_event',
            [
                'labels'          => [
                    'name'               => __( 'Events', 'nemtly-booking' ),
                    'singular_name'      => __( 'Event', 'nemtly-booking' ),
                    'add_new'            => __( 'Add New Event', 'nemtly-booking' ),
                    'add_new_item'       => __( 'Add New Event', 'nemtly-booking' ),
                    'edit_item'          => __( 'Edit Event', 'nemtly-booking' ),
                    'new_item'           => __( 'New Event', 'nemtly-booking' ),
                    'view_item'          => __( 'View Event', 'nemtly-booking' ),
                    'search_items'       => __( 'Search Events', 'nemtly-booking' ),
                    'not_found'          => __( 'No events found', 'nemtly-booking' ),
                    'not_found_in_trash' => __( 'No events found in trash', 'nemtly-booking' ),
                ],
                'public'          => true,
                'show_ui'         => true,
                'show_in_menu'    => false,
                'show_in_rest'    => true,
                'supports'        => [ 'title', 'editor', 'custom-fields', 'thumbnail', 'excerpt' ],
                'capability_type' => 'post',
                'has_archive'     => true,
                'rewrite'         => [
                    'slug'       => 'events',
                    'with_front' => false,
                ],
                'menu_icon'       => 'dashicons-calendar-alt',
                'menu_position'   => 20,
            ]
        );
    }

    /**
     * Load event templates
     *
     * @since PBUKING_SINCE
     *
     * @param string $template The template path.
     *
     * @return string
     */
    public function load_event_templates( $template ) {
        if ( is_singular( 'nemtly_event' ) ) {
            $event_template = NEMTLY_BOOKING_DIR . 'templates/single-nemtly_event.php';
            if ( file_exists( $event_template ) ) {
                return $event_template;
            }
        }

        return $template;
    }

    /**
     * Add event meta tags for SEO
     *
     * @since PBUKING_SINCE
     */
    public function add_event_meta_tags() {
        global $post;

        if ( ! $post || 'nemtly_event' !== $post->post_type || ! is_singular( 'nemtly_event' ) ) {
            return;
        }

        $nemtly_booking_event_date = get_post_meta( $post->ID, '_nemtly_event_date', true );
        $nemtly_booking_event_time = get_post_meta( $post->ID, '_nemtly_event_time', true );
        $nemtly_booking_location   = get_post_meta( $post->ID, '_nemtly_location', true );

        ?>
        <!-- Open Graph Meta Tags -->
        <meta property="og:title" content="<?php echo esc_attr( get_the_title() ); ?>" />
        <meta property="og:description" content="<?php echo esc_attr( wp_strip_all_tags( get_the_excerpt() ) ); ?>" />
        <meta property="og:type" content="event" />
        <meta property="og:url" content="<?php echo esc_url( get_permalink() ); ?>" />
        <?php if ( has_post_thumbnail() ) : ?>
            <meta property="og:image" content="<?php echo esc_url( get_the_post_thumbnail_url( $post->ID, 'large' ) ); ?>" />
        <?php endif; ?>

        <!-- Event-specific Open Graph tags -->
        <?php if ( $nemtly_booking_event_date && $nemtly_booking_event_time ) : ?>
            <meta property="event:start_time" content="<?php echo esc_attr( $nemtly_booking_event_date . 'T' . $nemtly_booking_event_time . ':00' ); ?>" />
        <?php endif; ?>
        <?php if ( $nemtly_booking_location ) : ?>
            <meta property="event:location" content="<?php echo esc_attr( $nemtly_booking_location ); ?>" />
        <?php endif; ?>
        <?php
    }

    /**
     * Enqueue single event page scripts
     *
     * @since PBUKING_SINCE
     */
    public function enqueue_single_event_scripts() {
        // Only enqueue on single event pages
        if ( ! is_singular( 'nemtly_event' ) ) {
            return;
        }

        // Enqueue single event styles
        wp_enqueue_style(
            'nemtly-single-event',
            plugin_dir_url( dirname( __DIR__ ) ) . 'assets/css/single-event.css',
            [],
            NEMTLY_BOOKING_VERSION
        );

        // Enqueue single event scripts
        wp_enqueue_script(
            'nemtly-single-event',
            plugin_dir_url( dirname( __DIR__ ) ) . 'assets/js/single-event.js',
            [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ],
            NEMTLY_BOOKING_VERSION,
            true
        );

        // Localize script
        wp_localize_script(
            'nemtly-single-event',
            'nemtlySingleEvent',
            [
                'nonce'     => wp_create_nonce( 'nemtly_booking_nonce' ),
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
            'nemtly-single-event',
            sprintf(
                'wp.apiFetch.use( wp.apiFetch.createNonceMiddleware( %s ) );',
                wp_json_encode( wp_create_nonce( 'wp_rest' ) )
            ),
            'before'
        );

        // Set script translations
        wp_set_script_translations( 'nemtly-single-event', 'nemtly-booking' );
    }


    /**
     * Handle REST API authentication
     *
     * @since PBUKING_SINCE
     *
     * @param \WP_Error|null $errors Authentication errors.
     *
     * @return \WP_Error|null
     */
    public function rest_authentication_handler( $errors ) {
        // If there are already errors, return them
        if ( $errors ) {
            return $errors;
        }
        $request_uri = ! empty( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

        // For our custom endpoints, ensure user is authenticated
        if ( strpos( $request_uri, '/wp-json/nemtly-booking/v1/' ) !== false ) {
            if ( ! is_user_logged_in() ) {
                return new \WP_Error(
                    'rest_forbidden',
                    __( 'Authentication required for this endpoint.', 'nemtly-booking' ),
                    [ 'status' => 401 ]
                );
            }
        }

        return null;
    }
}
