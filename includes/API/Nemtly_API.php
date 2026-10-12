<?php
/**
 * Nemtly REST API abstract class
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\API;

abstract class Nemtly_API extends \WP_REST_Controller {
    /**
     * API namespace
     *
     * @var string
     */
    protected $namespace;

    /**
     * Constructor
     *
     * Initializes the API namespace.
     */
    public function __construct() {
        $this->namespace = 'nemtly-booking/v1';
    }

    /**
     * Check if the user has the necessary permissions to access the API
     *
     * @return bool
     */
    public function permission_check() {
        // Check if user is logged in
        if ( ! is_user_logged_in() ) {
            return false;
        }

        // For admin endpoints, require manage_options capability
        // For user endpoints, require edit_posts capability
        $required_capability = apply_filters( 'nemtly_booking_rest_permission_check', 'manage_options' );

        return current_user_can( $required_capability );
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
    protected function get_client_ip() {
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
}
