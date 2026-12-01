<?php
/**
 * DESCRIPTION: Reads the how-to video links from our public plugin-videos repo, cached in a transient,
 * DESCRIPTION: and hands them to the admin screens as window.nemtlyVideos for the "Watch how" links.
 *
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How-to video links, keyed by screen or settings section.
 *
 * @since PBOOKING_SINCE
 */
class Help_Videos {

	const SOURCE_URL = 'https://raw.githubusercontent.com/sapayth/plugin-videos/main/nemtly-booking.json';
	const TRANSIENT  = 'nemtly_help_videos';

	/**
	 * Video, playlist and short links only. Anything else, including YouTube redirect URLs, is dropped.
	 */
	const URL_PATTERN = '#^https://(?:(?:www\.)?youtube\.com/(?:watch\?v=|playlist\?list=)|youtu\.be/)[A-Za-z0-9_-]+(?:[?&][A-Za-z0-9_=&-]*)?\z#';

	/**
	 * Print the links as window.nemtlyVideos before the admin apps load.
	 *
	 * Only for administrators: they are who the videos are for, and it keeps staff screens from triggering the download.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! current_user_can( 'manage_options' ) || wp_script_is( 'nemtly-videos' ) ) {
			return;
		}

		// No file: WordPress prints only the inline script, in the head, ahead of the apps in the footer.
		wp_register_script( 'nemtly-videos', false, [], NEMTLY_BOOKING_VERSION, false );
		wp_add_inline_script( 'nemtly-videos', 'window.nemtlyVideos = ' . wp_json_encode( (object) self::get() ) . ';' );
		wp_enqueue_script( 'nemtly-videos' );
	}

	/**
	 * Get the video links, keyed by screen.
	 *
	 * A failed fetch is cached for a shorter time, so an unreachable host is not retried on every page load.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @return array<string, string>
	 */
	public static function get() {
		$videos = get_transient( self::TRANSIENT );

		if ( is_array( $videos ) ) {
			return $videos;
		}

		$response = wp_safe_remote_get(
			self::SOURCE_URL,
			[
				'timeout'             => 3,
				'limit_response_size' => 65536,
				// The default user agent carries the site URL.
				'user-agent'          => 'nemtly-booking',
			]
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( self::TRANSIENT, [], HOUR_IN_SECONDS );

			return [];
		}

		$videos = self::parse( wp_remote_retrieve_body( $response ) );

		set_transient( self::TRANSIENT, $videos, 12 * HOUR_IN_SECONDS );

		return $videos;
	}

	/**
	 * Extract the valid links from the JSON file.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $json Raw file contents.
	 *
	 * @return array<string, string>
	 */
	public static function parse( $json ) {
		$data = json_decode( $json, true );

		if ( ! isset( $data['version'], $data['videos'] ) || 1 !== $data['version'] || ! is_array( $data['videos'] ) ) {
			return [];
		}

		return array_filter(
			$data['videos'],
			static function ( $url ) {
				return is_string( $url ) && 1 === preg_match( self::URL_PATTERN, $url );
			}
		);
	}
}
