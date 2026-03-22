<?php
/**
 * Query Loop Variation Block
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

/**
 * Query Loop Variation Block class
 */
class Query_Loop_Variation extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'events-loop';

    /**
     * Register the block
     */
    public function register() {
        // Register the script
        $script_asset_path = NEMTLY_BOOKING_PATH . 'assets/js/blocks/events-loop.asset.php';
        $script_asset_file = file_exists( $script_asset_path ) ? require $script_asset_path : [
			'dependencies' => [],
			'version'      => '1.0.0',
		];

        wp_register_script(
            'nemtly-events-loop',
            NEMTLY_BOOKING_URL . 'assets/js/blocks/events-loop.js',
            $script_asset_file['dependencies'],
            $script_asset_file['version'],
            true
        );

        add_action(
            'enqueue_block_editor_assets',
            function () {
                wp_enqueue_script( 'nemtly-events-loop' );
            }
        );
    }

    /**
     * Render the block
     *
     * @param array    $attributes Block attributes.
     * @param string   $content    Block content.
     * @param \WP_Block $block      Block instance.
     * @return string
     */
    public function render( $attributes, $content, $block ) {
		// This is a variation, no render callback needed usually,
		// but Abstract_Block requires implementation.
		return '';
    }
}
