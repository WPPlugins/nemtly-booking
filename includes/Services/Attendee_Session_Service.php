<?php
/**
 * Attendee Session Service
 *
 * Issues and reads the signed cookie that identifies an attendee after they
 * follow a magic link.
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Services;

/**
 * Attendee Session Service class
 *
 * @since PBOOKING_SINCE
 */
class Attendee_Session_Service {
    /**
     * Cookie name for the session
     *
     * @var string
     */
    const COOKIE_NAME = 'nemtly_magic_session';

    /**
     * Build the signed cookie value for an email.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $email  Attendee email.
     * @param int    $expiry Unix timestamp at which the session expires.
     *
     * @return string Cookie value.
     */
    public function create_cookie_value( $email, $expiry ) {
        $hash = hash_hmac( 'sha256', $email . '|' . $expiry, wp_salt( 'auth' ) );
        return base64_encode( $email . '|' . $expiry . '|' . $hash );
    }

    /**
     * Get the authenticated attendee email from the session cookie.
     *
     * @since PBOOKING_SINCE
     *
     * @return string|false Email if authenticated, false otherwise.
     */
    public function get_current_email() {
        if ( ! isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
            return false;
        }
        $value = base64_decode( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) );
        $parts = explode( '|', $value );
        if ( count( $parts ) !== 3 ) {
            return false;
        }
        list( $email, $expiry, $hash ) = $parts;
        if ( $expiry < time() ) {
            return false;
        }
        $expected_hash = hash_hmac( 'sha256', $email . '|' . $expiry, wp_salt( 'auth' ) );
        if ( ! hash_equals( $expected_hash, $hash ) ) {
            return false;
        }
        return $email;
    }
}
