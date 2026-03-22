<?php
/**
 * Event Location Block
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

/**
 * Event Location Block class
 */
class Event_Location extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'event-location';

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

        $location = get_post_meta( $post_id, 'nemtly_location', true );

        if ( empty( $location ) ) {
            return '';
        }

        $wrapper_attributes = get_block_wrapper_attributes(
            [
                'class' => 'nemtly-event-location',
            ]
        );

        $icon = '';
        if ( isset( $attributes['showIcon'] ) && $attributes['showIcon'] ) {
            $icon = '<svg class="nb-w-5 nb-h-5 nb-mr-2" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" /></svg>';
        }

        return sprintf(
            '<div %1$s>%2$s<span class="nemtly-location-text">%3$s</span></div>',
            $wrapper_attributes,
            $icon,
            esc_html( $location )
        );
    }
}
