<?php
/**
 * Email Notification Service
 *
 * Handles sending email notifications for bookings, confirmations, and admin alerts
 *
 * @since   PBOOKING_SINCE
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
 * @since PBOOKING_SINCE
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
     * @since PBOOKING_SINCE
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
     * @since PBOOKING_SINCE
     */
    private function init_hooks() {
        // Listen for booking events
        add_action( 'nemtly_booking_event_booking_created', [ $this, 'send_booking_confirmation' ] );
        add_action( 'nemtly_booking_event_booking_confirmed', [ $this, 'send_booking_confirmed' ] );
        add_action( 'nemtly_booking_event_booking_cancelled', [ $this, 'send_booking_cancelled' ] );
        add_action( 'nemtly_booking_event_booking_rescheduled', [ $this, 'send_booking_rescheduled' ], 10, 2 );
        add_action( 'nemtly_booking_event_booking_waitlisted', [ $this, 'send_waitlist_confirmation' ] );
        add_action( 'nemtly_booking_event_booking_rejected', [ $this, 'send_booking_rejected' ] );
        // Deposits and refunds (Payment_Service).
        add_action( 'nemtly_booking_balance_due', [ $this, 'send_balance_due' ] );
        add_action( 'nemtly_booking_balance_paid', [ $this, 'send_balance_paid' ] );
        add_action( 'nemtly_booking_refund_needed', [ $this, 'send_refund_needed' ] );
        // Resend invoice (Invoice_Service attaches the PDF).
        add_action( 'nemtly_booking_invoice_requested', [ $this, 'send_invoice' ] );
        // Admin notifications
        add_action( 'nemtly_booking_event_booking_created', [ $this, 'send_admin_notification' ] );
        // A held card booking only starts waiting for approval once it is paid.
        add_action( 'nemtly_booking_event_booking_awaiting_approval', [ $this, 'send_admin_notification' ] );
        // Cron for reminders
        add_action( 'nemtly_booking_hourly_reminder', [ $this, 'process_reminders' ] );
        // Magic Link
        add_action( 'nemtly_booking_send_magic_link', [ $this, 'send_magic_link_email' ], 10, 2 );
    }

    /**
     * Process email reminders
     *
     * @since PBOOKING_SINCE
     */
    public function process_reminders() {
        // Called by WP-Cron via the 'nemtly_booking_hourly_reminder' hook.
        // Runs once per hour to find upcoming pending and confirmed bookings that
        // haven't received a reminder email yet and sends one within the configured
        // reminder window (e.g., 24 hours before the event).

        // Read reminder settings directly from options to avoid circular dependency.
        // Email_Notification_Service is constructed with Event_Repository + Event_Manager,
        // not Settings_Service — injecting it would create a dependency loop since
        // Settings_Service dispatches events that this service listens to.
        $options = get_option( 'nemtly_booking_settings', [] );
        $enabled = isset( $options['reminder_enabled'] ) ? (bool) $options['reminder_enabled'] : false;
        if ( ! $enabled || empty( $options['email_notifications_enabled'] ?? true ) ) {
            return;
        }
        $hours = isset( $options['reminder_hours'] ) ? intval( $options['reminder_hours'] ) : 24;

        // Booking_Repository is instantiated directly here because this service's
        // constructor only receives Event_Repository (for looking up event details).
        // TODO: Refactor constructor to accept Booking_Repository as a dependency.
        $booking_repo = new \NemtlyBooking\Repositories\Booking_Repository();
        $now          = current_datetime();
        $bookings     = $booking_repo->find_starting_between(
            $now->format( 'Y-m-d H:i:s' ),
            $now->modify( "+{$hours} hours" )->format( 'Y-m-d H:i:s' )
        );
        $payments     = ( new \NemtlyBooking\Repositories\Payment_Repository() )->find_latest_by_booking_ids(
            array_map(
                function ( $booking ) {
                    return $booking->get_id();
                },
                $bookings
            )
        );
        foreach ( $bookings as $booking ) {
            // Pending and paying offline is still coming. Pending for any other reason, such
            // as an abandoned card checkout, stays pending forever and isn't a real appointment.
            $payment = $payments[ $booking->get_id() ] ?? null;
            if ( $booking->is_pending() && ( ! $payment || 'manual' !== $payment->get_gateway() ) ) {
                continue;
            }
            $meta = $booking->get_booking_meta();
            // Use booking_meta to track reminder state instead of a separate table.
            // This keeps the reminder logic self-contained within the booking record
            // and avoids needing a dedicated notifications-sent table.
            if ( ! empty( $meta['reminder_sent'] ) ) {
                continue;
            }
            // Not accepted yet, so it may never happen. Once approved, the next run picks it up.
            if ( ! empty( $meta['awaiting_approval'] ) ) {
                continue;
            }
            // The customer switched off "Email me a reminder" on the booking form.
            if ( isset( $meta['reminder'] ) && ! filter_var( $meta['reminder'], FILTER_VALIDATE_BOOLEAN ) ) {
                continue;
            }
            $this->send_booking_reminder( $booking );
            // Mark reminder as sent so the next cron run skips this booking.
            $meta['reminder_sent']    = true;
            $meta['reminder_sent_at'] = gmdate( 'Y-m-d H:i:s' );
            $booking->set_booking_meta( $meta );
            $booking_repo->update( $booking );
        }
    }

    /**
     * Send booking reminder email to customer
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking Booking object.
     */
    public function send_booking_reminder( $booking ) {
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'reminder', $event, $booking );
        $message = $this->get_email_message( 'reminder', $event, $booking );
        $sent    = $this->send( 'reminder', $to, $subject, $message, $booking, $event );
        // Dispatch email sent event
        $this->event_manager->dispatch(
            'email.booking_reminder_sent',
            [
                'booking_id' => $booking->get_id(),
                'email'      => $to,
                'sent'       => $sent,
            ]
        );
    }

    /**
     * Send booking confirmation email to customer
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_confirmation( $booking_data ) {
        $booking = new Booking( $booking_data );

        // A booking created already confirmed gets the "confirmed" email from the
        // confirmed hook that follows; the "received" email is for pending ones.
        if ( $booking->is_confirmed() ) {
            return;
        }

        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        // A booking held for approval (spec 10) says so, instead of "pending confirmation".
        $type    = empty( $booking->get_booking_meta()['approval_kind'] ) ? 'booking_confirmation' : 'booking_awaiting_approval';
        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( $type, $event, $booking );
        $message = $this->get_email_message( $type, $event, $booking );
        $sent    = $this->send( $type, $to, $subject, $message, $booking, $event );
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
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_confirmed( $booking_data ) {
        // Reloaded: the meeting link (Meeting_Service, priority 5) is stored first.
        $booking = ( new \NemtlyBooking\Repositories\Booking_Repository() )->find( (int) ( $booking_data['id'] ?? 0 ) );
        if ( ! $booking ) {
            $booking = new Booking( $booking_data );
        }
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_confirmed', $event, $booking );
        $message = $this->get_email_message( 'booking_confirmed', $event, $booking );
        $sent    = $this->send( 'booking_confirmed', $to, $subject, $message, $booking, $event );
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
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data from event.
     */
    public function send_booking_cancelled( $booking_data ) {
        // Reloaded: the refund (priority 5) records its outcome in the meta first.
        $booking = ( new \NemtlyBooking\Repositories\Booking_Repository() )->find( (int) ( $booking_data['id'] ?? 0 ) );
        if ( ! $booking ) {
            $booking = new Booking( $booking_data );
        }
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_cancelled', $event, $booking );
        $message = $this->get_email_message( 'booking_cancelled', $event, $booking );
        $sent    = $this->send( 'booking_cancelled', $to, $subject, $message, $booking, $event );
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
     * Send the "booking not accepted" email when an admin rejects a booking.
     *
     * Reads the booking again: a card refund (Payment_Service, which runs first)
     * records its outcome in booking_meta.refund.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data from the rejected hook.
     */
    public function send_booking_rejected( $booking_data ) {
        $booking = ( new \NemtlyBooking\Repositories\Booking_Repository() )->find( (int) ( $booking_data['id'] ?? 0 ) );
        if ( ! $booking ) {
            $booking = new Booking( $booking_data );
        }
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        $to      = $booking->get_attendee_email();
        $subject = $this->get_email_subject( 'booking_rejected', $event, $booking );
        $message = $this->get_email_message( 'booking_rejected', $event, $booking );
        $sent    = $this->send( 'booking_rejected', $to, $subject, $message, $booking, $event );
        $this->event_manager->dispatch(
            'email.booking_rejected_sent',
            [
                'booking_id' => $booking->get_id(),
                'email'      => $to,
                'sent'       => $sent,
            ]
        );
    }

    /**
     * Send booking rescheduled emails to the customer and the admin.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking after the move.
     * @param array $previous     The old booking_date, booking_start, booking_end and staff_id.
     */
    public function send_booking_rescheduled( $booking_data, $previous ) {
        // Reloaded: a moved booking's new meeting link (Meeting_Service, priority 5) is stored first.
        $booking = ( new \NemtlyBooking\Repositories\Booking_Repository() )->find( (int) ( $booking_data['id'] ?? 0 ) );
        if ( ! $booking ) {
            $booking = new Booking( $booking_data );
        }
        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }
        // Date-based bookings have no start time; fall back to the date.
        $old_start = ! empty( $previous['booking_start'] ) ? $previous['booking_start'] : ( $previous['booking_date'] ?? '' );
        $new_start = $booking->get_booking_start() ? $booking->get_booking_start() : $booking->get_booking_date();
        $extra     = [
            'old_datetime' => $this->format_start( $old_start ),
            'new_datetime' => $this->format_start( $new_start ),
        ];

        $recipients = [
            'booking_rescheduled'       => $booking->get_attendee_email(),
            'admin_booking_rescheduled' => get_option( 'admin_email' ),
        ];
        foreach ( $recipients as $type => $to ) {
            if ( ! $to ) {
                continue;
            }
            $sent = $this->send(
                $type,
                $to,
                $this->get_email_subject( $type, $event, $booking ),
                $this->get_email_message( $type, $event, $booking, $extra ),
                $booking,
                $event
            );
            $this->event_manager->dispatch(
                'email.' . $type . '_sent',
                [
                    'booking_id' => $booking->get_id(),
                    'email'      => $to,
                    'sent'       => $sent,
                ]
            );
        }
    }

    /**
     * Email the customer the link to pay their balance.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking, as an array.
     *
     * @return void
     */
    public function send_balance_due( $booking_data ) {
        $this->send_typed( 'balance_due', [ 'customer' ], $booking_data );
    }

    /**
     * Tell the customer and the admin the balance is paid.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking, as an array.
     *
     * @return void
     */
    public function send_balance_paid( $booking_data ) {
        $this->send_typed( 'balance_paid', [ 'customer' ], $booking_data );
        $this->send_typed( 'admin_balance_paid', [ 'admin' ], $booking_data );
    }

    /**
     * Email the customer their invoice.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking, as an array.
     *
     * @return void
     */
    public function send_invoice( $booking_data ) {
        $this->send_typed( 'invoice', [ 'customer' ], $booking_data );
    }

    /**
     * Tell the admin a cancelled booking needs a refund made by hand.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking, as an array.
     *
     * @return void
     */
    public function send_refund_needed( $booking_data ) {
        $this->send_typed( 'admin_refund_needed', [ 'admin' ], $booking_data );
    }

    /**
     * Send one email type to the customer and/or the admin.
     *
     * @since PBOOKING_SINCE
     *
     * @param string   $type         Email type.
     * @param string[] $who          `customer` and/or `admin`.
     * @param array    $booking_data The booking, as an array.
     *
     * @return void
     */
    private function send_typed( string $type, array $who, $booking_data ): void {
        $booking = new Booking( $booking_data );
        $event   = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }

        foreach ( $who as $recipient ) {
            $to = 'admin' === $recipient ? get_option( 'admin_email' ) : $booking->get_attendee_email();
            if ( ! $to ) {
                continue;
            }
            $sent = $this->send(
                $type,
                $to,
                $this->get_email_subject( $type, $event, $booking ),
                $this->get_email_message( $type, $event, $booking ),
                $booking,
                $event
            );
            $this->event_manager->dispatch(
                'email.' . $type . '_sent',
                [
                    'booking_id' => $booking->get_id(),
                    'email'      => $to,
                    'sent'       => $sent,
                ]
            );
        }
    }

    /**
     * Format a stored booking start for display in an email.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $start Start as Y-m-d H:i:s, or Y-m-d for date-based bookings.
     *
     * @return string Date, plus time when the start has one.
     */
    private function format_start( $start ) {
        $datetime = date_create( (string) $start, wp_timezone() );
        if ( ! $datetime ) {
            return (string) $start;
        }
        $format = get_option( 'date_format' );
        if ( strlen( (string) $start ) > 10 ) {
            $format .= ' ' . get_option( 'time_format' );
        }

        return wp_date( $format, $datetime->getTimestamp() );
    }

    /**
     * Send waitlist confirmation email to the customer.
     *
     * Confirms the visitor has been added to the waitlist and that they will
     * be contacted if a spot becomes available.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data Booking data from the waitlist event.
     */
    public function send_waitlist_confirmation( $booking_data ) {
        $booking = new Booking( $booking_data );
        $event   = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return;
        }

        $to      = $booking->get_attendee_email();
        $subject = sprintf(
            /* translators: %s: event title. */
            __( 'You are on the waitlist for %s', 'nemtly-booking' ),
            $event->get_title()
        );

        $message = sprintf(
            "%s\n\n%s\n\n%s\n",
            sprintf(
                /* translators: 1: attendee name, 2: event title. */
                __( 'Hi %1$s, you have been added to the waitlist for "%2$s".', 'nemtly-booking' ),
                $booking->get_attendee_name(),
                $event->get_title()
            ),
            __( 'If a spot becomes available we will contact you at this email address with instructions to confirm your booking.', 'nemtly-booking' ),
            get_bloginfo( 'name' )
        );

        $sent = $this->send( 'waitlist_confirmation', $to, $subject, $message, $booking, $event );

        $this->event_manager->dispatch(
            'email.waitlist_confirmation_sent',
            [
                'booking_id' => $booking->get_id(),
                'email'      => $to,
                'sent'       => $sent,
            ]
        );
    }

    /**
     * Send magic link email
     *
     * @since PBOOKING_SINCE
     *
     * @param string $email User email.
     * @param string $token Magic link token.
     */
    public function send_magic_link_email( $email, $token ) {
        // We need an instance of Token_Service to generate the URL.
        // For now, we'll instantiate it or assume we know how to build it.
        // Ideally, inject Token_Service, but Email_Notification_Service is already heavy.
        // Let's use a helper or instantiate.
        $token_service = new Token_Service();
        // Find the page with the dashboard shortcode?
        // For MVP, assume it's the current referrer or Home.
        // Actually best practice: Settings option for "Dashboard Page".
        // Fallback: Home URL or the Referer if it contains the shortcode (hard to know).
        // Let's use site url for now or try to find page with shortcode.
        // Simple approach: Use home_url() and trust the shortcode handles it if placed there,
        // OR rely on a setting.
        // Let's get the page ID from settings if available, else maybe the user is already on the page?
        // The Token_Service::get_magic_link_url needs a base URL.
        // Let's use the REFERER stored in the request handler? No.
        // Better: Query for the page containing the shortcode.
        // This is expensive.
        // Let's just use home_url() for now, and user can navigate?
        // No, that breaks the "Magic" part.
        // Let's assume there is a specific page for dashboard.
        // I will assume the user has set up a page.
        // Let's create a helper to find the page or default to home.
        $dashboard_url = $this->get_dashboard_url();
        $magic_link    = $token_service->get_magic_link_url( $token, $dashboard_url );
        $to            = $email;
        $subject       = sprintf(
            // Translators: %s is the site name
            __( '[%s] Your Magic Link', 'nemtly-booking' ),
            get_bloginfo( 'name' )
        );
        $message = sprintf(
            __( "Hello,\n\nClick the link below to access your booking dashboard:\n\n%1\$s\n\nThis link will expire in 15 minutes.\n\nBest regards,\n%2\$s", 'nemtly-booking' ),
            $magic_link,
            get_bloginfo( 'name' )
        );
        $headers = $this->get_email_headers();
        wp_mail( $to, $subject, $message, $headers );
    }

    /**
     * Get dashboard URL.
     *
     * Prefers the explicitly configured page (Settings → Pages → Customer
     * dashboard page). Falls back to a one-time SQL search for any published
     * page containing the [nemtly_booking_dashboard] shortcode, and finally
     * to a /dashboard/ guess.
     *
     * @since PBOOKING_SINCE
     *
     * @return string Dashboard URL.
     */
    private function get_dashboard_url() {
        $settings_service  = new \NemtlyBooking\Services\Settings_Service();
        $dashboard_page_id = (int) $settings_service->get_setting( 'dashboard_page_id', 0 );

        if ( $dashboard_page_id > 0 ) {
            $permalink = get_permalink( $dashboard_page_id );
            if ( $permalink ) {
                return $permalink;
            }
        }

        // Fallback: scan posts for the shortcode (covers installs that skipped
        // the setup wizard or never picked a page in Settings).
        global $wpdb;
        $page_id = $wpdb->get_var( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE post_content LIKE "%[nemtly_booking_dashboard]%" AND post_status = "publish" LIMIT 1' );
        if ( $page_id ) {
            return get_permalink( $page_id );
        }

        return home_url( '/dashboard/' );
    }

    /**
     * Send admin notification for new bookings
     *
     * @since PBOOKING_SINCE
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
        $type    = empty( $booking->get_booking_meta()['awaiting_approval'] ) ? 'admin_notification' : 'admin_awaiting_approval';
        $to      = $admin_email;
        $subject = $this->get_email_subject( $type, $event, $booking );
        $message = $this->get_email_message( $type, $event, $booking );
        $sent    = $this->send( $type, $to, $subject, $message, $booking, $event );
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
     * @since PBOOKING_SINCE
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
                    __( '[%1$s] Booking Received - %2$s', 'nemtly-booking' ),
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
            case 'booking_rescheduled':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking Rescheduled - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'admin_booking_rescheduled':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking Rescheduled by Attendee - %2$s', 'nemtly-booking' ),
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
            case 'booking_awaiting_approval':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking request received - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'admin_awaiting_approval':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Awaiting your approval - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'booking_rejected':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Booking not accepted - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'balance_due':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Balance due - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'balance_paid':
            case 'admin_balance_paid':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Balance paid - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'invoice':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Your invoice - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'admin_refund_needed':
                $subject = sprintf(
                    /* translators: %1$s: Site name, %2$s: Event title */
                    __( '[%1$s] Refund needed for a cancelled booking - %2$s', 'nemtly-booking' ),
                    $site_name,
                    $event->get_title()
                );
                break;
            case 'reminder':
                $settings_service = new \NemtlyBooking\Services\Settings_Service();
                $email_settings   = $settings_service->get_email_settings();
                $subject          = $email_settings['reminder_subject'];
                // Replace placeholders in subject if any
                $placeholders = $this->get_email_placeholders( $event, $booking );
                foreach ( $placeholders as $placeholder => $value ) {
                    $subject = str_replace( "{{$placeholder}}", $value, $subject );
                }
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
     * @since PBOOKING_SINCE
     *
     * @param string  $type    Email type.
     * @param Event   $event   Event object.
     * @param Booking $booking Booking object.
     * @param array   $extra   Additional placeholders for this email type.
     *
     * @return string Email message.
     */
    private function get_email_message( $type, Event $event, Booking $booking, array $extra = [] ) {
        $message = $this->get_email_template( $type );
        // Replace placeholders
        $placeholders = array_merge( $this->get_email_placeholders( $event, $booking ), $extra );
        foreach ( $placeholders as $placeholder => $value ) {
            $message = str_replace( "{{$placeholder}}", $value, $message );
        }
        // An empty placeholder on its own line (e.g. no {custom_fields}) leaves a gap.
        $message = preg_replace( "/\n{3,}/", "\n\n", $message );
        return apply_filters( "nemtly_booking_email_message_{$type}", $message, $event, $booking, $placeholders );
    }

    /**
     * Get email template based on type
     *
     * @since PBOOKING_SINCE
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
            case 'booking_rescheduled':
                return $this->get_booking_rescheduled_template();
            case 'admin_booking_rescheduled':
                return $this->get_admin_booking_rescheduled_template();
            case 'admin_notification':
                return $this->get_admin_notification_template();
            case 'booking_awaiting_approval':
                return $this->get_booking_awaiting_approval_template();
            case 'admin_awaiting_approval':
                return $this->get_admin_awaiting_approval_template();
            case 'booking_rejected':
                return $this->get_booking_rejected_template();
            case 'balance_due':
                return __(
                    'Hello {attendee_name},

Your booking is coming up, and there is a balance to pay:

Event: {event_title}
Date: {event_date}
Time: {event_time}

Paid so far: {amount_paid}
Balance due: {balance_due}

Pay online: {balance_payment_link}

You can also pay from My Bookings.

Best regards,
{site_name}',
                    'nemtly-booking'
                );
            case 'balance_paid':
                return __(
                    'Hello {attendee_name},

Thank you! Your booking is now paid in full:

Event: {event_title}
Date: {event_date}
Time: {event_time}

{payment_summary}

Best regards,
{site_name}',
                    'nemtly-booking'
                );
            case 'invoice':
                return __(
                    'Hello {attendee_name},

Your invoice for this booking is attached:

Event: {event_title}
Date: {event_date}
Time: {event_time}

{payment_summary}

Best regards,
{site_name}',
                    'nemtly-booking'
                );
            case 'admin_balance_paid':
                return __(
                    'A booking has been paid in full.

Event: {event_title}
Date: {event_date}
Time: {event_time}
Attendee: {attendee_name} ({attendee_email})
Booking Reference: {booking_uuid}

{payment_summary}

{site_name}',
                    'nemtly-booking'
                );
            case 'admin_refund_needed':
                return __(
                    'A customer cancelled a paid booking and it was not refunded automatically: either refunds are set to "Handle it myself", or Stripe refused the refund.

Event: {event_title}
Date: {event_date}
Time: {event_time}
Attendee: {attendee_name} ({attendee_email})
Booking Reference: {booking_uuid}

Amount you could refund: {refund_amount}

Refund it from your Stripe dashboard if you wish:
{admin_booking_url}

{site_name}',
                    'nemtly-booking'
                );
            case 'reminder':
                $settings_service = new \NemtlyBooking\Services\Settings_Service();
                $email_settings   = $settings_service->get_email_settings();
                return $email_settings['reminder_message'];
            default:
                return __( 'Your booking has been updated.', 'nemtly-booking' );
        }
    }

    /**
     * Get booking confirmation email template
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_confirmation_template() {
        return __(
            'Hello {attendee_name},

Thank you for your booking! We have received your reservation for:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}

{payment_summary}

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
     * @since PBOOKING_SINCE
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

{payment_summary}

We look forward to seeing you at the event!

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get booking cancelled email template
     *
     * @since PBOOKING_SINCE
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

{refund_note}

If you have any questions or would like to make a new booking, please feel free to contact us.

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get booking rescheduled email template
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_rescheduled_template() {
        return __(
            'Hello {attendee_name},

Your booking has been rescheduled:

Event: {event_title}
Previous time: {old_datetime}
New time: {new_datetime}
Location: {event_location}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get admin booking rescheduled email template
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_admin_booking_rescheduled_template() {
        return __(
            'Booking Rescheduled

An attendee has moved their booking:

Event: {event_title}
Previous time: {old_datetime}
New time: {new_datetime}

Attendee Details:
- Name: {attendee_name}
- Email: {attendee_email}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}

{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get admin notification email template
     *
     * @since PBOOKING_SINCE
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

{custom_fields}

Booking Details:
- Booking Reference: {booking_uuid}
- Status: {booking_status}
- Booking Date: {booking_date}

{payment_summary}

Please log in to your admin dashboard to review and confirm this booking.

{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get the customer email for a booking held for approval
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_awaiting_approval_template() {
        return __(
            'Hello {attendee_name},

Thank you for your booking request. It is waiting for approval, so it is not confirmed yet:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}

Booking Reference: {booking_uuid}

The time is held for you in the meantime, and we will email you as soon as it is approved. {approval_payment_note}

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get the admin email for a booking awaiting approval
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_admin_awaiting_approval_template() {
        return __(
            'A Booking Is Awaiting Your Approval

Event: {event_title}
Date: {event_date}
Time: {event_time}

Attendee Details:
- Name: {attendee_name}
- Email: {attendee_email}
- Phone: {attendee_phone}

{custom_fields}

Booking Reference: {booking_uuid}

The time is held until you decide. Approve or reject it here:
{admin_booking_url}

{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get the "booking not accepted" email template
     *
     * @since PBOOKING_SINCE
     *
     * @return string Email template.
     */
    private function get_booking_rejected_template() {
        return __(
            'Hello {attendee_name},

Sorry, your booking request was not accepted:

Event: {event_title}
Date: {event_date}
Time: {event_time}

{rejection_reason}

{refund_note}

Booking Reference: {booking_uuid}

If you have any questions, please contact us.

Best regards,
{site_name}',
            'nemtly-booking'
        );
    }

    /**
     * Get email placeholders
     *
     * @since PBOOKING_SINCE
     *
     * @param Event   $event   Event object.
     * @param Booking $booking Booking object.
     *
     * @return array Placeholders array.
     */
    private function get_email_placeholders( Event $event, Booking $booking ) {
        $event_location = get_post_meta( $event->get_id(), 'nemtly_location', true );
        $meeting_url    = $booking->get_meeting_url( $event );
        $attendee_phone = $booking->get_attendee_phone();
        $booking_meta   = $booking->get_booking_meta();

        // Use timezone-aware formatting for date/time display in emails
        $formatted_date = $event->get_formatted_date();
        $formatted_time = $event->get_formatted_time();

        return [
            'site_name'       => get_bloginfo( 'name' ),
            'site_url'        => get_bloginfo( 'url' ),
            'attendee_name'   => $booking->get_attendee_name(),
            'attendee_email'  => $booking->get_attendee_email(),
            'attendee_phone'  => ! empty( $attendee_phone ) ? $attendee_phone : __( 'Not provided', 'nemtly-booking' ),
            'event_title'     => $event->get_title(),
            'event_date'      => $formatted_date,
            'event_time'      => $formatted_time,
            'event_location'  => $this->format_location( (string) $event_location, $meeting_url, $event->get_virtual_url() ),
            'meeting_url'     => $meeting_url,
            'booking_uuid'    => $booking->get_booking_uuid(),
            'booking_status'  => ucfirst( $booking->get_booking_status() ),
            'booking_date'    => $booking->get_booking_date(),
            'booking_created' => $booking->get_created_at(),
            'custom_fields'   => ( new Booking_Form_Service() )->format_answers( $booking_meta['custom_fields'] ?? [] ),
        ] + $this->get_payment_placeholders( $booking_meta, $booking ) + $this->get_approval_placeholders( $booking_meta, $booking );
    }

    /**
     * Placeholders for prices, deposits and refunds.
     *
     * @since PBOOKING_SINCE
     *
     * @param array   $booking_meta The booking's meta.
     * @param Booking $booking      Booking object.
     *
     * @return array Placeholders array.
     */
    private function get_payment_placeholders( array $booking_meta, Booking $booking ) {
        $pricing  = (array) ( $booking_meta['pricing'] ?? [] );
        $symbol   = (string) get_option( 'nemtly_currency_symbol', '$' );
        $decimals = \NemtlyBooking\Gateways\Stripe_Gateway::is_zero_decimal( (string) ( $pricing['currency'] ?? '' ) ) ? 0 : 2;
        $money    = static function ( $amount ) use ( $symbol, $decimals ) {
            return $symbol . number_format_i18n( (float) $amount, $decimals );
        };

        $balance = $pricing
            ? Payment_Service::balance_of( $pricing, (array) ( new \NemtlyBooking\Repositories\Payment_Repository() )->find_by_booking_id( $booking->get_id() ) )
            : [
                'paid' => 0,
                'due'  => 0,
            ];
        $link    = $balance['due'] > 0 && 'due' === ( $booking_meta['balance_status'] ?? '' ) ? Payment_Service::balance_url( $booking->get_booking_uuid() ) : '';

        $summary = Pricing_Service::format_summary( $pricing, $symbol );
        if ( '' !== $link ) {
            /* translators: 1: amount paid, 2: balance due, 3: payment link */
            $summary .= "\n" . sprintf( __( "- Paid so far: %1\$s\n- Balance due: %2\$s\n  Pay online: %3\$s", 'nemtly-booking' ), $money( $balance['paid'] ), $money( $balance['due'] ), $link );
        }
        if ( '' !== $summary && ! empty( $pricing['deposit_non_refundable'] ) && 'deposit' === ( $pricing['pay_mode'] ?? '' ) ) {
            $summary .= "\n" . __( 'The deposit is non-refundable.', 'nemtly-booking' );
        }

        return [
            'payment_summary'      => $summary,
            'amount_paid'          => $money( $balance['paid'] ),
            'balance_due'          => $money( $balance['due'] ),
            'balance_payment_link' => $link,
            'refund_amount'        => $money( $booking_meta['refund_amount'] ?? 0 ),
        ];
    }

    /**
     * Text for {event_location}: the venue, and for an online session the link once the booking is confirmed.
     *
     * @since PBOOKING_SINCE
     *
     * @param string $venue       The event's venue.
     * @param string $meeting_url The link this booking may see, or ''.
     * @param string $virtual_url The event's link, whoever may see it.
     *
     * @return string Location text.
     */
    private function format_location( string $venue, string $meeting_url, string $virtual_url ) {
        $online = '' !== $virtual_url ? __( 'Online', 'nemtly-booking' ) : '';
        if ( '' !== $meeting_url ) {
            /* translators: %s: online meeting URL */
            $online = sprintf( __( 'Online: %s', 'nemtly-booking' ), $meeting_url );
        }
        $parts = array_filter( [ $venue, $online ] );

        return $parts ? implode( ' · ', $parts ) : __( 'Not specified', 'nemtly-booking' );
    }

    /**
     * Placeholders for the approval emails (spec 10).
     *
     * @since PBOOKING_SINCE
     *
     * @param array   $booking_meta The booking's meta.
     * @param Booking $booking      Booking object.
     *
     * @return array Placeholders array.
     */
    private function get_approval_placeholders( array $booking_meta, Booking $booking ) {
        $reason = trim( (string) ( $booking_meta['rejection_reason'] ?? '' ) );
        $refund = $booking_meta['refund'] ?? '';

        $refund_amount = number_format_i18n( (float) ( $booking_meta['refund_amount'] ?? 0 ), 2 );
        $symbol        = (string) get_option( 'nemtly_currency_symbol', '$' );

        $refund_note = '';
        if ( 'refunded' === $refund ) {
            $refund_note = __( 'Your payment has been refunded in full.', 'nemtly-booking' );
        } elseif ( 'failed' === $refund ) {
            $refund_note = __( 'Your payment will be refunded in full.', 'nemtly-booking' );
        } elseif ( 'partial' === $refund ) {
            /* translators: %s: amount refunded with currency symbol */
            $refund_note = sprintf( __( 'We have refunded %s. The deposit is non-refundable.', 'nemtly-booking' ), $symbol . $refund_amount );
        } elseif ( 'none' === $refund ) {
            $refund_note = __( 'This booking is not refunded.', 'nemtly-booking' );
        }

        return [
            'rejection_reason'      => '' === $reason ? '' : sprintf(
                /* translators: %s: the reason the admin gave for rejecting the booking */
                __( 'Reason: %s', 'nemtly-booking' ),
                $reason
            ),
            'refund_note'           => $refund_note,
            'approval_payment_note' => 'card' === ( $booking_meta['approval_kind'] ?? '' )
                ? __( 'If it is not accepted, your payment is refunded in full.', 'nemtly-booking' )
                : '',
            'admin_booking_url'     => admin_url( 'admin.php?page=nemtly-booking-bookings&booking_id=' . $booking->get_id() ),
        ];
    }

    /**
     * Send a booking email, with any attachments other code adds.
     *
     * @since PBOOKING_SINCE
     *
     * @param string  $type    Email type key, e.g. booking_confirmed.
     * @param string  $to      Recipient.
     * @param string  $subject Subject.
     * @param string  $message Body.
     * @param Booking $booking The booking the email is about.
     * @param Event   $event   The booked event.
     *
     * @return bool Whether wp_mail() accepted the email.
     */
    private function send( $type, $to, $subject, $message, Booking $booking, Event $event ) {
        /**
         * Filters the files attached to a booking email.
         *
         * @since PBOOKING_SINCE
         *
         * @param string[] $attachments Absolute file paths. Empty by default.
         * @param string   $type        Email type key: booking_confirmation, booking_awaiting_approval, booking_confirmed,
         *                              booking_cancelled, booking_rejected, booking_rescheduled, waitlist_confirmation,
         *                              admin_notification, admin_awaiting_approval, admin_booking_rescheduled, reminder,
         *                              balance_due, balance_paid, admin_balance_paid, admin_refund_needed or invoice.
         * @param Booking  $booking     The booking the email is about.
         * @param Event    $event       The booked event.
         */
        $attachments = (array) apply_filters( 'nemtly_booking_email_attachments', [], $type, $booking, $event );

        return wp_mail( $to, $subject, $message, $this->get_email_headers(), $attachments );
    }

    /**
     * Get email headers
     *
     * @since PBOOKING_SINCE
     *
     * @return array Email headers.
     */
    private function get_email_headers() {
        $admin_email = get_option( 'admin_email' );
        $site_name   = get_bloginfo( 'name' );
        $headers     = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $site_name . ' <' . $admin_email . '>',
        ];
        return apply_filters( 'nemtly_booking_email_headers', $headers );
    }
}
