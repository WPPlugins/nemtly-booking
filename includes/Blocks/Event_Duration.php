<?php
/**
 * DESCRIPTION: Event Duration block. Shows how long an event lasts inside a query loop
 * or on a single event, e.g. "45 min" or "1 hr 30 min".
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

use NemtlyBooking\Core\Event_Creator;

/**
 * Event Duration Block class
 *
 * @since PBOOKING_SINCE
 */
class Event_Duration extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'event-duration';

    /**
     * Render the block
     *
     * @since PBOOKING_SINCE
     *
     * @param array     $attributes Block attributes.
     * @param string    $content    Block content.
     * @param \WP_Block $block      Block instance.
     *
     * @return string
     */
    public function render( $attributes, $content, $block ) {
        $post_id = isset( $block->context['postId'] ) ? $block->context['postId'] : 0;

        if ( empty( $post_id ) || get_post_type( $post_id ) !== 'nemtly_event' ) {
            return '';
        }

        $total = (int) get_post_meta( $post_id, Event_Creator::META_EVENT_DURATION, true );

        if ( $total <= 0 ) {
            return '';
        }

        $hours   = (int) floor( $total / 60 );
        $minutes = $total % 60;

        if ( ! $hours ) {
            /* translators: %d: number of minutes. */
            $text = sprintf( __( '%d min', 'nemtly-booking' ), $minutes );
        } elseif ( ! $minutes ) {
            /* translators: %d: number of hours. */
            $text = sprintf( __( '%d hr', 'nemtly-booking' ), $hours );
        } else {
            /* translators: 1: number of hours, 2: number of minutes. */
            $text = sprintf( __( '%1$d hr %2$d min', 'nemtly-booking' ), $hours, $minutes );
        }

        return sprintf(
            '<div %1$s>%2$s</div>',
            get_block_wrapper_attributes( [ 'class' => 'nemtly-event-duration' ] ),
            esc_html( $text )
        );
    }
}
