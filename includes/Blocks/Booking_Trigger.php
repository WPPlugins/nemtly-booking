<?php
/**
 * Booking Trigger Block
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

/**
 * Booking Trigger Block class
 */
class Booking_Trigger extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'booking-trigger';

    /**
     * Register the block
     */
    public function register() {
        // Register the frontend script
        $script_asset_path = NEMTLY_BOOKING_PATH . 'assets/js/booking-trigger.asset.php';
        $script_asset_file = file_exists( $script_asset_path ) ? require $script_asset_path : [
			'dependencies' => [],
			'version'      => '1.0.0',
		];

        wp_register_script(
            'nemtly-booking-trigger',
            NEMTLY_BOOKING_URL . 'assets/js/booking-trigger.js',
            $script_asset_file['dependencies'],
            $script_asset_file['version'],
            true
        );

        // Localize script
        wp_localize_script(
            'nemtly-booking-trigger',
            'nemtlyBookingTrigger',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'nemtly_nonce' ),
            ]
        );

        // Use parent registration (metadata-based)
        parent::register();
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
        $post_id = isset( $block->context['postId'] ) ? $block->context['postId'] : 0;

        // Verify post type
        if ( empty( $post_id ) || get_post_type( $post_id ) !== 'nemtly_event' ) {
            return '';
        }

        // Check if bookable
        // For now assume all events are bookable or check meta
        // $is_bookable = get_post_meta( $post_id, 'nemtly_is_bookable', true );

        $wrapper_attributes = get_block_wrapper_attributes(
            [
                'class' => 'nemtly-booking-trigger-wrapper',
            ]
        );

        $button_text = isset( $attributes['text'] ) ? $attributes['text'] : __( 'Book Now', 'nemtly-booking' );

        // Enqueue the frontend script
        wp_enqueue_script( 'nemtly-booking-trigger' );
        wp_enqueue_style( 'nemtly-booking-form-styles', NEMTLY_BOOKING_URL . 'assets/css/booking-form.css', [], NEMTLY_BOOKING_VERSION );

        $data_attributes = sprintf(
            'data-event-id="%s" data-event-title="%s"',
            esc_attr( $post_id ),
            esc_attr( get_the_title( $post_id ) )
        );

        return sprintf(
            '<div %1$s><button class="nemtly-booking-trigger-btn nb-px-6 nb-py-2 nb-bg-blue-600 nb-text-white nb-rounded-lg hover:nb-bg-blue-700 nb-transition-colors" %2$s>%3$s</button></div>',
            $wrapper_attributes,
            $data_attributes,
            esc_html( $button_text )
        );
    }
}
