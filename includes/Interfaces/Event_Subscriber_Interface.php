<?php
/**
 * Event Subscriber Interface
 *
 * Interface for event subscribers
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Interfaces;

/**
 * Event Subscriber Interface
 *
 * @since PBUKING_SINCE
 */
interface Event_Subscriber_Interface {

    /**
     * Get subscribed events
     *
     * @since PBUKING_SINCE
     *
     * @return array Array of event names and their corresponding methods.
     */
    public function get_subscribed_events();
}
