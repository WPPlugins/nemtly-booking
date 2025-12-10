<?php
/**
 * Service Provider Interface
 *
 * Interface for service providers that register services in the container
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Interfaces;

use NemtlyBooking\Core\Container;

/**
 * Service Provider Interface
 *
 * @since PBUKING_SINCE
 */
interface Service_Provider_Interface {

    /**
     * Register services in the container
     *
     * @since PBUKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function register( Container $container );

    /**
     * Boot services after registration
     *
     * @since PBUKING_SINCE
     *
     * @param Container $container The dependency injection container.
     */
    public function boot( Container $container );
}
