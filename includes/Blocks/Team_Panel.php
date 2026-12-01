<?php
/**
 * DESCRIPTION: Server-side render class for the nemtly/team-panel block: the same output
 * as the [nemtly_team_panel] shortcode.
 *
 * @package NemtlyBooking\Blocks
 */

namespace NemtlyBooking\Blocks;

/**
 * Team Panel Block class
 *
 * @since PBOOKING_SINCE
 */
class Team_Panel extends Abstract_Block {

    /**
     * Block Name
     *
     * @var string
     */
    protected $block_name = 'team-panel';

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
    public function render( $attributes, $content, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- block render signature.
        return do_shortcode( '[nemtly_team_panel]' );
    }
}
