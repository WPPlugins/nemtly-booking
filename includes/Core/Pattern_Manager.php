<?php
/**
 * Block Patterns Manager
 *
 * @package NemtlyBooking\Core
 */

namespace NemtlyBooking\Core;

/**
 * Class to manage block patterns.
 */
class Pattern_Manager {

    /**
     * Initialize patterns.
     */
    public function init() {
        add_action( 'init', [ $this, 'register_pattern_category' ] );
        add_action( 'init', [ $this, 'register_patterns' ] );
    }

    /**
     * Register pattern category.
     */
    public function register_pattern_category() {
        register_block_pattern_category(
            'nemtly-events',
            [ 'label' => __( 'Nemtly Events', 'nemtly-booking' ) ]
        );
    }

    /**
     * Register patterns.
     */
    public function register_patterns() {
        // Event Card (Grid)
        register_block_pattern(
            'nemtly-booking/event-card-grid',
            [
                'title'       => __( 'Event Card (Grid)', 'nemtly-booking' ),
                'description' => __( 'A simple card layout for events.', 'nemtly-booking' ),
                'categories'  => [ 'nemtly-events' ],
                'content'     => '<!-- wp:group {"style":{"border":{"width":"1px","radius":"8px"},"spacing":{"padding":{"top":"0","right":"0","bottom":"0","left":"0"}}}} -->
<div class="wp-block-group" style="border-width:1px;border-radius:8px;padding-top:0;padding-right:0;padding-bottom:0;padding-left:0"><!-- wp:post-featured-image {"isLink":true,"height":"200px","style":{"border":{"radius":{"topLeft":"8px","topRight":"8px"}}}} /-->

<!-- wp:group {"style":{"spacing":{"padding":{"top":"1.5rem","right":"1.5rem","bottom":"1.5rem","left":"1.5rem"}}}} -->
<div class="wp-block-group" style="padding-top:1.5rem;padding-right:1.5rem;padding-bottom:1.5rem;padding-left:1.5rem"><!-- wp:nemtly/event-date {"showTime":false,"style":{"typography":{"fontSize":"0.875rem"},"color":{"text":"#666666"}}} /-->

<!-- wp:post-title {"isLink":true,"level":3,"style":{"spacing":{"margin":{"top":"0.5rem","bottom":"0.5rem"}}}} /-->

<!-- wp:nemtly/price /-->

<!-- wp:post-excerpt {"moreText":""} /-->

<!-- wp:nemtly/booking-trigger {"text":"View Details"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->',
            ]
        );

        // Sidebar Event Info
        register_block_pattern(
            'nemtly-booking/sidebar-event-info',
            [
                'title'       => __( 'Sidebar Event Info', 'nemtly-booking' ),
                'description' => __( 'Vertical stack of event details for sidebars.', 'nemtly-booking' ),
                'categories'  => [ 'nemtly-events' ],
                'content'     => '<!-- wp:group {"style":{"border":{"width":"1px","radius":"8px"},"spacing":{"padding":{"top":"1.5rem","right":"1.5rem","bottom":"1.5rem","left":"1.5rem"}}},"backgroundColor":"base"} -->
<div class="wp-block-group has-base-background-color has-background" style="border-width:1px;border-radius:8px;padding-top:1.5rem;padding-right:1.5rem;padding-bottom:1.5rem;padding-left:1.5rem"><!-- wp:heading {"level":3,"style":{"spacing":{"margin":{"top":"0"}}}} -->
<h3 class="wp-block-heading" style="margin-top:0">Event Details</h3>
<!-- /wp:heading -->

<!-- wp:nemtly/price {"style":{"typography":{"fontSize":"2rem","fontWeight":"700"}}} /-->

<!-- wp:spacer {"height":"1rem"} /-->

<!-- wp:nemtly/event-date {"showTime":true,"showIcon":true} /-->

<!-- wp:nemtly/event-location {"showIcon":true} /-->

<!-- wp:spacer {"height":"2rem"} /-->

<!-- wp:nemtly/booking-trigger {"text":"Book Now"} /--></div>
<!-- /wp:group -->',
            ]
        );
    }
}
