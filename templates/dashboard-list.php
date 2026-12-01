<?php
/**
 * Dashboard List Template
 *
 * @var string            $email       User email.
 * @var NemtlyBooking\Models\Booking[] $bookings    List of bookings.
 * @var string            $current_url Current URL for pagination/actions.
 * @var NemtlyBooking\Services\Attendee_Cancellation_Service $cancellation_service Cancellation rules.
 * @var NemtlyBooking\Services\Attendee_Reschedule_Service   $reschedule_service   Reschedule rules.
 * @var NemtlyBooking\Repositories\Event_Repository          $event_repository     Finds each booking's event.
 * @package Nemtly_Booking
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="nemtly-customer-dashboard">
    <div class="nb-alert nb-alert-error nemtly-cancel-error" role="alert" hidden></div>
    <div class="nb-dashboard-header">
        <h2>
            <?php
            // Translators: %s is the user email
            printf( esc_html__( 'Bookings for %s', 'nemtly-booking' ), esc_html( $email ) );
            ?>
        </h2>
        <?php /* Logout is effectively just clearing cookies, for now we don't have a direct logout link without a handler, but we can add one later. */ ?>
        <a href="<?php echo esc_url( add_query_arg( [ 'nemtly_action' => 'logout' ], $current_url ) ); ?>"
            class="nb-btn nb-btn-small nb-btn-outline"><?php esc_html_e( 'Logout', 'nemtly-booking' ); ?></a>
    </div>

    <?php if ( isset( $_GET['booking_cancelled'] ) ) : ?>
        <div class="nb-alert nb-alert-success">
            <?php esc_html_e( 'Booking cancelled successfully.', 'nemtly-booking' ); ?>
        </div>
    <?php endif; ?>

    <?php if ( isset( $_GET['balance_paid'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag from the Stripe return URL. ?>
        <div class="nb-alert nb-alert-success">
            <?php esc_html_e( 'Thank you! Your payment was received. It can take a minute to show below.', 'nemtly-booking' ); ?>
        </div>
    <?php endif; ?>

    <?php if ( isset( $_GET['balance_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag. ?>
        <div class="nb-alert nb-alert-error">
            <?php
            echo esc_html(
                'nothing_due' === sanitize_key( wp_unslash( $_GET['balance_error'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    ? __( 'There is nothing left to pay on this booking.', 'nemtly-booking' )
                    : __( 'The payment page could not be opened. Please try again, or contact us.', 'nemtly-booking' )
            );
            ?>
        </div>
    <?php endif; ?>

    <?php if ( isset( $_GET['booking_rescheduled'] ) ) : ?>
        <div class="nb-alert nb-alert-success">
            <?php esc_html_e( 'Booking rescheduled successfully.', 'nemtly-booking' ); ?>
        </div>
    <?php endif; ?>

    <?php if ( empty( $bookings ) ) : ?>
        <p><?php esc_html_e( 'You have no bookings found.', 'nemtly-booking' ); ?></p>
    <?php else : ?>
        <div class="nb-table-responsive">
            <table class="nb-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Event', 'nemtly-booking' ); ?></th>
                        <th><?php esc_html_e( 'Date', 'nemtly-booking' ); ?></th>
                        <th><?php esc_html_e( 'Time', 'nemtly-booking' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'nemtly-booking' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'nemtly-booking' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $bookings as $booking ) : ?>
                        <?php $booking_event = $event_repository->find( $booking->get_event_id() ); ?>
                        <?php $meeting_url = $booking_event ? $booking->get_meeting_url( $booking_event ) : ''; ?>
                        <tr>
                            <td><?php echo esc_html( $booking_event ? $booking_event->get_title() : '' ); ?></td>
                            <td><?php echo esc_html( $booking->get_booking_date() ); ?></td>
                            <td><?php echo esc_html( $booking->get_booking_start() ); ?></td>
                            <td>
                                <span class="nb-status nb-status-<?php echo esc_attr( $booking->get_booking_status() ); ?>">
                                    <?php
                                    // A request held for the organizer's approval (spec 10) says so.
                                    echo esc_html(
                                        empty( $booking->get_booking_meta()['awaiting_approval'] )
                                            ? ucfirst( $booking->get_booking_status() )
                                            : __( 'Awaiting approval', 'nemtly-booking' )
                                    );
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $booking_meta = $booking->get_booking_meta();
                                if ( 'due' === ( $booking_meta['balance_status'] ?? '' ) && ! $booking->is_cancelled() ) :
                                    ?>
                                    <a class="nb-btn nb-btn-small nb-btn-outline" href="<?php echo esc_url( \NemtlyBooking\Services\Payment_Service::balance_url( $booking->get_booking_uuid() ) ); ?>">
                                        <?php esc_html_e( 'Pay balance', 'nemtly-booking' ); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ( $invoice_service->has_invoice( $booking ) ) : ?>
                                    <a class="nb-btn nb-btn-small nb-btn-outline" href="<?php echo esc_url( \NemtlyBooking\Services\Invoice_Service::download_url( $booking->get_booking_uuid() ) ); ?>" target="_blank" rel="noopener">
                                        <?php esc_html_e( 'Download invoice', 'nemtly-booking' ); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ( '' !== $meeting_url ) : ?>
                                    <a class="nb-btn nb-btn-small nb-btn-outline" href="<?php echo esc_url( $meeting_url ); ?>" target="_blank" rel="noopener noreferrer">
                                        <?php esc_html_e( 'Join meeting', 'nemtly-booking' ); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ( $reschedule_service->can_reschedule( $booking ) ) : ?>
                                    <button type="button" class="nb-btn nb-btn-small nb-btn-outline nemtly-reschedule-booking"
                                        data-booking-id="<?php echo esc_attr( $booking->get_id() ); ?>"
                                        data-event-id="<?php echo esc_attr( $booking->get_event_id() ); ?>"
                                        data-staff-id="<?php echo esc_attr( (int) $booking->get_staff_id() ); ?>"
                                        data-needs-slot="<?php echo esc_attr( $reschedule_service->needs_slot( $booking ) ? '1' : '0' ); ?>"
                                        data-date="<?php echo esc_attr( $booking->get_booking_date() ); ?>"
                                        data-nonce="<?php echo esc_attr( wp_create_nonce( 'nemtly_reschedule_booking_' . $booking->get_id() ) ); ?>">
                                        <?php esc_html_e( 'Reschedule', 'nemtly-booking' ); ?>
                                    </button>
                                <?php endif; ?>
                                <?php if ( $cancellation_service->can_cancel( $booking ) ) : ?>
                                    <button type="button" class="nb-btn nb-btn-small nb-btn-outline nemtly-cancel-booking"
                                        data-booking-id="<?php echo esc_attr( $booking->get_id() ); ?>"
                                        data-nonce="<?php echo esc_attr( wp_create_nonce( 'nemtly_cancel_booking_' . $booking->get_id() ) ); ?>">
                                        <?php esc_html_e( 'Cancel Booking', 'nemtly-booking' ); ?>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div id="nemtly-reschedule-root"></div>
</div>
<script>
    ( function () {
        var root = document.querySelector( '.nemtly-customer-dashboard' );
        var error = root.querySelector( '.nemtly-cancel-error' );
        var restUrl = <?php echo wp_json_encode( esc_url_raw( rest_url( 'nemtly-booking/v1/bookings/' ) ) ); ?>;
        var confirmText = <?php echo wp_json_encode( __( 'Are you sure you want to cancel this booking?', 'nemtly-booking' ) ); ?>;
        var failText = <?php echo wp_json_encode( __( 'Could not cancel the booking.', 'nemtly-booking' ) ); ?>;
        var reloadUrl = <?php echo wp_json_encode( esc_url_raw( add_query_arg( 'booking_cancelled', '1', $current_url ) ) ); ?>;
        root.querySelectorAll( '.nemtly-cancel-booking' ).forEach( function ( button ) {
            button.addEventListener( 'click', function () {
                if ( ! window.confirm( confirmText ) ) {
                    return;
                }
                button.disabled = true;
                fetch( restUrl + button.dataset.bookingId + '/cancel', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify( { nonce: button.dataset.nonce } )
                } ).then( function ( response ) {
                    return response.json().then( function ( body ) {
                        if ( ! response.ok ) {
                            throw new Error( body.message || failText );
                        }
                        window.location.href = reloadUrl;
                    } );
                } ).catch( function ( e ) {
                    button.disabled = false;
                    error.textContent = e.message || failText;
                    error.hidden = false;
                } );
            } );
        } );
    }() );
</script>
<style>
    /* Inline styles for MVP */
    .nemtly-customer-dashboard .nb-dashboard-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .nemtly-customer-dashboard .nb-table {
        width: 100%;
        border-collapse: collapse;
    }

    .nemtly-customer-dashboard .nb-table th,
    .nemtly-customer-dashboard .nb-table td {
        padding: 10px;
        border-bottom: 1px solid #eee;
        text-align: left;
    }

    .nemtly-customer-dashboard .nb-btn-small {
        padding: 5px 10px;
        font-size: 14px;
    }

    .nemtly-customer-dashboard .nb-status {
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: bold;
    }

    .nemtly-customer-dashboard .nb-status-confirmed {
        background: #e6fffa;
        color: #2c7a7b;
    }

    .nemtly-customer-dashboard .nb-status-pending {
        background: #fffaf0;
        color: #dd6b20;
    }

    .nemtly-customer-dashboard .nb-status-cancelled {
        background: #fff5f5;
        color: #c53030;
    }
</style>