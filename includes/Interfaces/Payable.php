<?php
/**
 * Payable Interface
 *
 * @package NemtlyBooking
 */

namespace NemtlyBooking\Interfaces;

/**
 * Interface Payable
 *
 * Entities that can be paid for must implement this interface.
 */
interface Payable {
    /**
     * Get the unique ID of the payable entity.
     *
     * @return int
     */
    public function get_id();

    /**
     * Get the type of the payable entity (e.g., 'booking').
     *
     * @return string
     */
    public function get_type();

    /**
     * Get the amount to be paid.
     *
     * @return float
     */
    public function get_payment_amount();

    /**
     * Get the currency code.
     *
     * @return string
     */
    public function get_payment_currency();

    /**
     * Get a description for the payment (for gateways).
     *
     * @return string
     */
    public function get_payment_description();
}
