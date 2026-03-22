<?php
/**
 * Event Price Block
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

/**
 * Event Price Block class
 */
class Event_Price extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'price';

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

        $price    = get_post_meta( $post_id, 'nemtly_price', true );
        $currency = get_option( 'nemtly_currency_symbol', '$' );

        // If price is empty or 0, maybe show "Free"? Or valid price.
        // Assuming price is stored as numeric.
        if ( ! is_numeric( $price ) && empty( $price ) ) {
            return '';
        }

        $wrapper_attributes = get_block_wrapper_attributes(
            [
                'class' => 'nemtly-event-price',
            ]
        );

        $display_price = $currency . $price;
        if ( 0.0 === (float) $price ) {
            $display_price = __( 'Free', 'nemtly-booking' );
        }

        return sprintf(
            '<div %1$s><span class="nemtly-price-amount">%2$s</span></div>',
            $wrapper_attributes,
            esc_html( $display_price )
        );
    }
}
