<?php
/**
 * DESCRIPTION: Serves the built -rtl.css twin of every plugin stylesheet on RTL sites,
 * so no enqueue call has to opt in with wp_style_add_data().
 *
 * @package NemtlyBooking\Core
 */

namespace NemtlyBooking\Core;

/**
 * Marks plugin stylesheets for RTL replacement right before WordPress prints them.
 *
 * Hooks print_styles_array, which runs for head, footer (late) and admin styles,
 * and sets the same 'rtl' => 'replace' data core sets for block.json styles.
 * Core then swaps foo.css for foo-rtl.css when the text direction is RTL.
 *
 * @since PBOOKING_SINCE
 */
class Rtl_Styles {

	/**
	 * URL of the plugin's built assets directory, with a trailing slash.
	 *
	 * @var string
	 */
	private $assets_url;

	/**
	 * Filesystem path of the plugin's built assets directory, with a trailing slash.
	 *
	 * @var string
	 */
	private $assets_dir;

	/**
	 * Constructor.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string $assets_url URL of the built assets directory, with a trailing slash.
	 * @param string $assets_dir Path of the built assets directory, with a trailing slash.
	 */
	public function __construct( $assets_url, $assets_dir ) {
		$this->assets_url = $assets_url;
		$this->assets_dir = $assets_dir;
	}

	/**
	 * Register the hook.
	 *
	 * @since PBOOKING_SINCE
	 */
	public function init() {
		add_filter( 'print_styles_array', [ $this, 'mark_rtl_styles' ] );
	}

	/**
	 * Add 'rtl' => 'replace' to each plugin stylesheet about to print that has a built -rtl.css twin.
	 *
	 * @since PBOOKING_SINCE
	 *
	 * @param string[] $handles Style handles about to be printed.
	 *
	 * @return string[] The same handles, unchanged.
	 */
	public function mark_rtl_styles( $handles ) {
		$styles = wp_styles();

		if ( 'rtl' !== $styles->text_direction ) {
			return $handles;
		}

		foreach ( (array) $handles as $handle ) {
			$style = $styles->registered[ $handle ] ?? null;

			// Skip other plugins' styles, and styles core or an enqueue already set up.
			if ( ! $style || ! is_string( $style->src ) || 0 !== strpos( $style->src, $this->assets_url ) || ! empty( $style->extra['rtl'] ) ) {
				continue;
			}

			$relative = substr( $style->src, strlen( $this->assets_url ) );

			if ( '.css' !== substr( $relative, -4 ) || '-rtl.css' === substr( $relative, -8 ) ) {
				continue;
			}

			if ( file_exists( $this->assets_dir . substr( $relative, 0, -4 ) . '-rtl.css' ) ) {
				$styles->add_data( $handle, 'rtl', 'replace' );
			}
		}

		return $handles;
	}
}
