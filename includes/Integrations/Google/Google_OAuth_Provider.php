<?php
/**
 * DESCRIPTION: Handles Google OAuth 2.0 authorization flow for Google Calendar integration.
 * Stores the site's token in wp_options and each staff member's own token in their user meta.
 *
 * @package NemtlyBooking\Integrations\Google
 */

namespace NemtlyBooking\Integrations\Google;

use Google\Client;

/**
 * Google OAuth Provider
 *
 * Manages the OAuth 2.0 authorization flow used to connect
 * the site to a Google account for Calendar sync.
 *
 * @since PBOOKING_SINCE
 */
class Google_OAuth_Provider {

    /**
     * WordPress options key for storing the OAuth access token.
     */
    const TOKEN_OPTION = 'nemtly_google_oauth_token';

    /**
     * User meta key for a staff member's own OAuth token.
     */
    const TOKEN_USER_META = 'nemtly_google_oauth_token';

    /**
     * Read the stored token: the site's (user 0) or a staff member's.
     *
     * @param int $user_id User ID, or 0 for the site account.
     *
     * @return array|false
     */
    private function get_token( int $user_id ) {
        $token = $user_id ? get_user_meta( $user_id, self::TOKEN_USER_META, true ) : get_option( self::TOKEN_OPTION );

        return $token ? $token : false;
    }

    /**
     * Store a token for the site (user 0) or a staff member.
     *
     * @param int   $user_id User ID, or 0 for the site account.
     * @param array $token   Token from Google.
     *
     * @return void
     */
    private function save_token( int $user_id, $token ): void {
        if ( $user_id ) {
            update_user_meta( $user_id, self::TOKEN_USER_META, $token );
        } else {
            update_option( self::TOKEN_OPTION, $token );
        }
    }

    /**
     * Transient prefix for pending sign-in states.
     */
    const STATE_TRANSIENT = 'nemtly_google_state_';

    /**
     * How long a sign-in link stays valid, in seconds.
     */
    const STATE_TTL = 600;

    /**
     * A random, single-use OAuth `state` for one sign-in, remembering whose token it is.
     *
     * Only an admin (site account) or a signed-in staff member (their own account) can get one,
     * so the public callback stores a token only for a sign-in someone with access started.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id Staff user ID, or 0 for the site account.
     *
     * @return string
     */
    public static function issue_state( int $user_id ): string {
        $state = wp_generate_password( 32, false );
        set_transient( self::STATE_TRANSIENT . $state, $user_id, self::STATE_TTL );

        return $state;
    }

    /**
     * Use up a callback `state` and return whose sign-in it was.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $state State from Google's redirect.
     *
     * @return int|null User ID, 0 for the site account, or null when the state is unknown, used or expired.
     */
    public static function consume_state( string $state ): ?int {
        if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $state ) ) {
            return null;
        }

        $user_id = get_transient( self::STATE_TRANSIENT . $state );
        delete_transient( self::STATE_TRANSIENT . $state );

        return false === $user_id ? null : (int) $user_id;
    }

    /**
     * The Google Calendar ID bookings sync to, from the plugin settings.
     *
     * A staff member's own account always uses their main calendar.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id User ID, or 0 for the site account.
     *
     * @return string Calendar ID ('primary' when unset).
     */
    public function get_calendar_id( int $user_id = 0 ) {
        if ( $user_id ) {
            return 'primary';
        }

        $settings = get_option( 'nemtly_booking_settings', [] );
        return ! empty( $settings['google_calendar_id'] )
            ? $settings['google_calendar_id']
            : 'primary';
    }

    /**
     * Build and return a configured Google API client.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id User ID for a staff member's own account, or 0 for the site account.
     *
     * @return Client|null Configured client, or null if credentials are not set.
     */
    public function get_client( int $user_id = 0 ) {
        $settings = get_option( 'nemtly_booking_settings', [] );

        $client_id     = ! empty( $settings['google_client_id'] ) ? $settings['google_client_id'] : '';
        $client_secret = ! empty( $settings['google_client_secret'] ) ? $settings['google_client_secret'] : '';

        if ( empty( $client_id ) || empty( $client_secret ) ) {
            return null;
        }

        $client = new Client();
        $client->setClientId( $client_id );
        $client->setClientSecret( $client_secret );
        $client->setRedirectUri( $this->get_redirect_uri() );
        $client->addScope( \Google\Service\Calendar::CALENDAR );
        $client->setAccessType( 'offline' );
        $client->setPrompt( 'consent' );

        $token = $this->get_token( $user_id );
        if ( $token ) {
            $client->setAccessToken( $token );

            // Refresh the token automatically if it has expired.
            if ( $client->isAccessTokenExpired() && $client->getRefreshToken() ) {
                $refreshed = $client->fetchAccessTokenWithRefreshToken( $client->getRefreshToken() );
                if ( ! isset( $refreshed['error'] ) ) {
                    $this->save_token( $user_id, $client->getAccessToken() );
                }
            }
        }

        return $client;
    }

    /**
     * Generate the OAuth authorization URL to redirect the admin (or a staff member) to.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id Staff user ID signing in with their own account, or 0 for the site account.
     *
     * @return string|null Authorization URL, or null if credentials are missing.
     */
    public function get_authorization_url( int $user_id = 0 ) {
        $client = $this->get_client( $user_id );

        if ( ! $client ) {
            return null;
        }

        $client->setState( self::issue_state( $user_id ) );

        return $client->createAuthUrl();
    }

    /**
     * Exchange an authorization code for an access token and store it.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $code    Authorization code from Google.
     * @param int    $user_id Staff user ID, or 0 for the site account.
     *
     * @return bool True on success, false on failure.
     */
    public function exchange_code_for_token( $code, int $user_id = 0 ) {
        $client = $this->get_client( $user_id );

        if ( ! $client ) {
            return false;
        }

        $token = $client->fetchAccessTokenWithAuthCode( $code );

        if ( isset( $token['error'] ) ) {
            return false;
        }

        $this->save_token( $user_id, $token );

        return true;
    }

    /**
     * Check whether valid (non-expired, refreshable) credentials are stored.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id Staff user ID, or 0 for the site account.
     *
     * @return bool
     */
    public function is_connected( int $user_id = 0 ) {
        $client = $this->get_client( $user_id );

        if ( ! $client ) {
            return false;
        }

        $token = $this->get_token( $user_id );
        if ( ! $token ) {
            return false;
        }

        if ( ! $client->isAccessTokenExpired() ) {
            return true;
        }

        // Still connected if we have a refresh token.
        return ! empty( $client->getRefreshToken() );
    }

    /**
     * Revoke and delete the stored OAuth token.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $user_id Staff user ID, or 0 for the site account.
     *
     * @return void
     */
    public function disconnect( int $user_id = 0 ) {
        $client = $this->get_client( $user_id );

        if ( $client ) {
            $token = $this->get_token( $user_id );
            if ( $token ) {
                $client->revokeToken( $token );
            }
        }

        if ( $user_id ) {
            delete_user_meta( $user_id, self::TOKEN_USER_META );
        } else {
            delete_option( self::TOKEN_OPTION );
        }
    }

    /**
     * Return the OAuth callback URL that must be registered in Google Cloud Console.
     *
     * @since PBOOKING_SINCE
     *
     * @return string
     */
    public function get_redirect_uri() {
        return rest_url( 'nemtly-booking/v1/google-auth/callback' );
    }
}
