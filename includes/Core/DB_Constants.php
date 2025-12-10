<?php
/**
 * Database Constants for Nemtly Booking Plugin
 *
 * This file defines all database table name constants used throughout the plugin.
 * All custom tables use the 'nemtly_' prefix after the WordPress table prefix.
 *
 * @package Nemtly_Booking
 * @since   1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Database table name constants
 * All table names include the WordPress prefix and 'nemtly_' plugin prefix
 */

// Main bookings table
if ( ! defined( 'NEMTLY_BOOKING_TABLE_BOOKINGS' ) ) {
    define( 'NEMTLY_BOOKING_TABLE_BOOKINGS', 'nemtly_bookings' );
}

/**
 * Future tables (commented out until needed)
 *
 * Payment tracking table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_PAYMENTS' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_PAYMENTS', 'nemtly_payments' );
 * }
 *
 * Booking form fields definition table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_BOOKING_FIELDS' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_BOOKING_FIELDS', 'nemtly_booking_fields' );
 * }
 *
 * Field responses table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_FIELD_RESPONSES' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_FIELD_RESPONSES', 'nemtly_field_responses' );
 * }
 *
 * Availability slots table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_AVAILABILITY' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_AVAILABILITY', 'nemtly_availability' );
 * }
 *
 * Booking logs/auditing table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_BOOKING_LOGS' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_BOOKING_LOGS', 'nemtly_booking_logs' );
 * }
 *
 * Event availability patterns table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_EVENT_PATTERNS' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_EVENT_PATTERNS', 'nemtly_event_patterns' );
 * }
 *
 * Notifications queue table
 * if ( ! defined( 'NEMTLY_BOOKING_TABLE_NOTIFICATIONS' ) ) {
 *     define( 'NEMTLY_BOOKING_TABLE_NOTIFICATIONS', 'nemtly_notifications' );
 * }
 */

/**
 * Helper function to get full table name with WordPress prefix
 *
 * @param string $table_constant The table constant name.
 * @return string Full table name with WordPress prefix.
 */
function nemtly_booking_get_table_name( $table_constant ) {
    global $wpdb;

    // Whitelist of allowed table names
    $allowed_tables = [
        'nemtly_bookings',
        // Add future tables here as they are implemented
        // 'nemtly_events',
        // 'nemtly_attendees',
        // 'nemtly_notifications',
    ];

    // Validate the provided table constant using whitelist approach
    if ( ! is_string( $table_constant ) || ! in_array( $table_constant, $allowed_tables, true ) ) {
        // Log the unexpected value for debugging
        error_log( 'nemtly_booking_get_table_name: invalid table constant provided: ' . print_r( $table_constant, true ) );
        wp_die( esc_html__( 'Security check failed - Invalid table name requested.', 'nemtly-booking' ) );
    }

    return $wpdb->prefix . $table_constant;
}

/**
 * Get the bookings table name with WordPress prefix
 *
 * @return string Full bookings table name.
 */
function nemtly_booking_get_bookings_table() {
    return nemtly_booking_get_table_name( NEMTLY_BOOKING_TABLE_BOOKINGS );
}
