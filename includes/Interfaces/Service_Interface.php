<?php
/**
 * Service Interface
 *
 * Base interface for all service classes
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Interfaces;

/**
 * Service Interface
 *
 * @since PBUKING_SINCE
 */
interface Service_Interface {

    /**
     * Initialize the service
     *
     * @since PBUKING_SINCE
     */
    public function init();

    /**
     * Get service name
     *
     * @since PBUKING_SINCE
     *
     * @return string Service name.
     */
    public function get_name();

    /**
     * Check if service is available
     *
     * @since PBUKING_SINCE
     *
     * @return bool True if available, false otherwise.
     */
    public function is_available();
}
