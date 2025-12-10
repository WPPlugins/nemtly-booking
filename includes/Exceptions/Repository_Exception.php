<?php
/**
 * Repository Exception
 *
 * Exception for repository layer errors
 *
 * @package NemtlyBooking
 * @since   PBUKING_SINCE
 */

namespace NemtlyBooking\Exceptions;

/**
 * Repository Exception class
 *
 * @since PBUKING_SINCE
 */
class Repository_Exception extends Nemtly_Booking_Exception {

    /**
     * Constructor
     *
     * @since PBUKING_SINCE
     *
     * @param string $message   Exception message.
     * @param string $error_code Error code.
     * @param array  $error_data Error data.
     */
    public function __construct( $message = '', $error_code = 'repository_error', $error_data = [] ) {
        parent::__construct( $message, $error_code, $error_data, 500 );
    }
}
