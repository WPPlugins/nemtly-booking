<?php
/**
 * Email Notification Service
 *
 * Handles sending email notifications for bookings, confirmations, and admin alerts
 *
 * @since   PBUKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\Services;

use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;
use NemtlyBooking\Repositories\Event_Repository;
use NemtlyBooking\Core\Event_Manager;

/**
 * Email Notification Service class
 *
 * @since PBUKING_SINCE
 */
class Email_Notification_Service {

    /**
     * Event repository
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Event manager
     *
     * @var Event_Manager
     */
    private $event_manager;

    /**
     * Constructor
     *
     * @since PBUKING_SINCE
     *
     * @param Event_Repository $event_repository Event repository instance.
     * @param Event_Manager    $event_manager    Event manager instance.
     */
    public function __construct( Event_Repository $event_repository, Event_Manager $event_manager ) {
        $this->event_repository = $event_repository;
        $this->event_manager    = $event_manager;

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     *
     * @since PBUKING_SINCE
     */
    private function init_hooks() {
        // Listen for booking events
        add_action( 'nemtly_booking_event_booking.created', [ $this, 'send_booking_confirmation' ] );
        add_action( 'nemtly_booking_event_booking.confirmed', [ $this, 'send_booking_confirmed' ] );
        add_action( 'nemtly_booking_event_booking.cancelled', [ $this, 'send_booking_cancelled' ] );

        // Admin notifications
        add_action( 'nemtly_booking_event_booking.created', [ $this, 'send_admin_notification' ] );
    }

    /**
     * Send booking confirmation email to customer
     *
     * @since PBUKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_confirmation( $booking_data ) {
        $booking = new Booking( $booking_data );
        $event   = $this->event_repository->find( $booking->get_event_id() );

        if ( ! $event ) {
            return;
        }

        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_confirmation', $event, $booking );
        $message = $this->get_email_message( 'booking_confirmation', $event, $booking );
        $headers = $this->get_email_headers();

        $sent = wp_mail( $to, $subject, $message, $headers );

        // Dispatch email sent event
        $this->event_manager->dispatch(
            'email.booking_confirmation_sent',
            [
				'booking_id' => $booking->get_id(),
				'email'      => $to,
				'sent'       => $sent,
			]
        );
    }

    /**
     * Send booking confirmed email to customer
     *
     * @since PBUKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_confirmed( $booking_data ) {
        $booking = new Booking( $booking_data );
        $event   = $this->event_repository->find( $booking->get_event_id() );

        if ( ! $event ) {
            return;
        }

        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_confirmed', $event, $booking );
        $message = $this->get_email_message( 'booking_confirmed', $event, $booking );
        $headers = $this->get_email_headers();

        $sent = wp_mail( $to, $subject, $message, $headers );

        // Dispatch email sent event
        $this->event_manager->dispatch(
            'email.booking_confirmed_sent',
            [
				'booking_id' => $booking->get_id(),
				'email'      => $to,
				'sent'       => $sent,
			]
        );
    }

    /**
     * Send booking cancelled email to customer
     *
     * @since PBUKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_cancelled( $booking_data ) {
        $booking = new Booking( $booking_data );
        $event   = $this->event_repository->find( $booking->get_event_id() );

        if ( ! $event ) {
            return;
        }

        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_cancelled', $event, $booking );
        $message = $this->get_email_message( 'booking_cancelled', $event, $booking );
        $headers = $this->get_email_headers();

        $sent = wp_mail( $to, $subject, $message, $headers );

        // Dispatch email sent event
        $this->event_manager->dispatch(
            'email.booking_cancelled_sent',
            [
				'booking_id' => $booking->get_id(),
				'email'      => $to,
				'sent'       => $sent,
			]
        );
    }

    /**
     * Send admin notification for new bookings
     *
     * @since PBUKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_admin_notification( $booking_data ) {
        $booking     = new Booking( $booking_data );
        $event       = $this->event_repository->find( $booking->get_event_id() );
        $admin_email = get_option( 'admin_email' );

        if ( ! $event || ! $admin_email ) {
            return;
        }

        $to      = $admin_email;
        $subject = $this->get_email_subject( 'admin_notification', $event, $booking );
        $message = $this->get_email_message( 'admin_notification', $event, $booking );
        $headers = $this->get_email_headers();

        $sent = wp_mail( $to, $subject, $message, $headers );

        // Dispatch email sent event
        $this->event_manager->dispatch(
            'email.admin_notification_sent',
            [
				'booking_id' => $booking->get_id(),
				'email'      => $to,
				'sent'       => $sent,
			]
        );
    }

    /**
     * Get email subject based on type
     *
     * @since PBUKING_SINCE
     *
     * @param string  $type    Email type.
     * @param Event   $event   Event object.
     * @param Booking $booking Booking object.
     *
     * @return string Email subject.
     */
    private function get_email_subject( $type, Event $event, Booking $booking ) {
        $site_name = get_bloginfo( 'name' );

        switch ( $type ) {
            case 'booking_confirmation':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking Confirmation - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;

            case 'booking_confirmed':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking Confirmed - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;

            case 'booking_cancelled':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking Cancelled - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;

            case 'admin_notification':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] New Booking - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;

            default:
                $subject = sprintf(
                    /* translators: %1$s: Site name */
                    __( '[%1$s] Booking Update', 'nemtly-booking' ),
                    $site_name
                );
                break;
        }

        return apply_filters( "nemtly_booking_email_subject_{$type}", $subject, $event, $booking );
    }

    /**
     * Get email message based on type
     *
     * @since PBUKING_SINCE
     *
     * @param string  $type    Email type.
     * @param Event   $event   Event object.
     * @param Booking $booking Booking object.
     *
     * @return string Email message.
     */
    private function get_email_message( $type, Event $event, Booking $booking ) {
        $message = $this->get_email_template( $type );

        // Replace placeholders
        $placeholders = $this->get_email_placeholders( $event, $booking );

        foreach ( $placeholders as $placeholder => $value ) {
            $message = str_replace( "{{$placeholder}}", $value, $message );
        }

        return apply_filters( "nemtly_booking_email_message_{$type}", $message, $event, $booking, $placeholders );
    }

    /**
     * Get email template based on type
     *
     * @since PBUKING_SINCE
     *
     * @param string $type Email type.
     *
     * @return string Email template.
     */
    private function get_email_template( $type ) {
        switch ( $type ) {
            case 'booking_confirmation':
                return $this->get_booking_confirmation_template();

            case 'booking_confirmed':
                return $this->get_booking_confirmed_template();

            case 'booking_cancelled':
                return $this->get_booking_cancelled_template();

            case 'admin_notification':
                return $this->get_admin_notification_template();

            default:
                return __( 'Your booking has been updated.', 'nemtly-booking' );
        }
    }

    /**
     * Get booking confirmation email template
     *
     * @since PBUKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_confirmation_template() {
        return __(
            'Hello {attendee_name},

Thank you for your booking! This email confirms your reservation for:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}

Your booking is currently pending confirmation. We will send you another email once it has been confirmed.

If you need to cancel or modify your booking, please contact us.

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get booking confirmed email template
     *
     * @since PBUKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_confirmed_template() {
        return __(
            'Hello {attendee_name},

Great news! Your booking has been confirmed:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: Confirmed

We look forward to seeing you at the event!

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get booking cancelled email template
     *
     * @since PBUKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_cancelled_template() {
        return __(
            'Hello {attendee_name},

This email confirms that your booking has been cancelled:

Event: {event_title}
Date: {event_date}
Time: {event_time}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: Cancelled

If you have any questions or would like to make a new booking, please feel free to contact us.

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get admin notification email template
     *
     * @since PBUKING_SINCE
     *
     * @return string Email template.
     */
    private function get_admin_notification_template() {
        return __(
            'New Booking Received

A new booking has been made for:

Event: {event_title}
Date: {event_date}
Time: {event_time}

Attendee Details:
- Name: {attendee_name}
- Email: {attendee_email}
- Phone: {attendee_phone}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}
- Booking Date: {booking_date}

Please log in to your admin dashboard to review and confirm this booking.

{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get email placeholders
     *
     * @since PBUKING_SINCE
     *
     * @param Event   $event   Event object.
     * @param Booking $booking Booking object.
     *
     * @return array Placeholders array.
     */
    private function get_email_placeholders( Event $event, Booking $booking ) {
        $event_location = get_post_meta( $event->get_id(), 'nemtly_location', true );
        $attendee_phone = $booking->get_attendee_phone();
        return [
            'site_name'       => get_bloginfo( 'name' ),
            'site_url'        => get_bloginfo( 'url' ),
            'attendee_name'   => $booking->get_attendee_name(),
            'attendee_email'  => $booking->get_attendee_email(),
            'attendee_phone'  => ! empty( $attendee_phone ) ? $attendee_phone : __( 'Not provided', 'nemtly-booking' ),
            'event_title'     => $event->get_title(),
            'event_date'      => $event->get_date(),
            'event_time'      => $event->get_time(),
            'event_location'  => ! empty( $event_location ) ? $event_location : __( 'Not specified', 'nemtly-booking' ),
            'booking_uuid'    => $booking->get_booking_uuid(),
            'booking_status'  => ucfirst( $booking->get_booking_status() ),
            'booking_date'    => $booking->get_booking_date(),
            'booking_created' => $booking->get_created_at(),
        ];
    }

    /**
     * Get email headers
     *
     * @since PBUKING_SINCE
     *
     * @return array Email headers.
     */
    private function get_email_headers() {
        $admin_email = get_option( 'admin_email' );
        $site_name   = get_bloginfo( 'name' );

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $site_name . ' <' . $admin_email . '>',
        ];

        return apply_filters( 'nemtly_booking_email_headers', $headers );
    }
}
