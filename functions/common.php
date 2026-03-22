<?php
/**
 * Common functions for Nemtly Booking plugin.
 *
 * @package Nemtly_Booking
 */

/**
 * Get email settings with fallbacks
 *
 * @since PBOOKING_SINCE
 *
 * @return array Email settings array
 */
function nemtly_booking_get_email_settings() {
    $settings_service = new \PulseBooking\Services\Settings_Service();
    $settings         = $settings_service->get_settings();

    return [
        'enabled'              => $settings['email_notifications_enabled'] ?? true,
        'admin_email'          => $settings['admin_email'] ?? get_option( 'admin_email' ),
        'from_name'            => $settings['from_name'] ?? get_option( 'blogname' ),
        'from_email'           => $settings['from_email'] ?? get_option( 'admin_email' ),
        'confirmation_subject' => $settings['confirmation_subject'] ?? __( 'Booking Confirmation - {event_title}', 'nemtly-booking' ),
        'confirmation_message' => $settings['confirmation_message'] ?? '',
        'reminder_enabled'     => $settings['reminder_enabled'] ?? false,
        'reminder_hours'       => $settings['reminder_hours'] ?? 24,
        'reminder_subject'     => $settings['reminder_subject'] ?? __( 'Reminder: {event_title} tomorrow', 'nemtly-booking' ),
        'reminder_message'     => $settings['reminder_message'] ?? '',
    ];
}
