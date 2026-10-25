<?php
/**
 * Event Countdown Block
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

use NemtlyBooking\Services\Countdown_Service;

/**
 * Event Countdown Block class
 */
class Event_Countdown extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'event-countdown';

    /**
     * Render the block
     *
     * @param array    $attributes Block attributes.
     * @param string   $content    Block content.
     * @param \WP_Block $block      Block instance.
     * @return string
     */
    public function render( $attributes, $content, $block ) {
        $event_id = ! empty( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;

        if ( ! $event_id && isset( $block->context['postId'] ) ) {
            $event_id = absint( $block->context['postId'] );
        }

        $html = ( new Countdown_Service() )->render( $event_id, $attributes );

        if ( '' === $html ) {
            return '';
        }

        wp_enqueue_script( 'nemtly-event-countdown-view-script' );

        $wrapper_attributes = get_block_wrapper_attributes();

        return sprintf( '<div %1$s>%2$s</div>', $wrapper_attributes, $html );
    }
}
