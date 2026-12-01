<?php
/**
 * Bookings REST API Controller
 *
 * @since   PBOOKING_SINCE
 * @package Nemtly_Booking
 */

namespace NemtlyBooking\API;

use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Payment;
use NemtlyBooking\Services\Payment_Service;
use NemtlyBooking\Services\Settings_Service;
use NemtlyBooking\Services\Pricing_Service;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;
use NemtlyBooking\Services\Booking_Service;
use NemtlyBooking\Services\Attendee_Export_Service;
use NemtlyBooking\Services\Staff_Service;
use NemtlyBooking\Repositories\Booking_Repository;
use NemtlyBooking\Repositories\Event_Repository;
use NemtlyBooking\Core\Container;
use NemtlyBooking\Core\Status;

/**
 * Bookings Controller class
 *
 * Handles REST API endpoints for bookings
 *
 * @since PBOOKING_SINCE
 */
class Booking_Controller extends Nemtly_API {

    /**
     * Transient prefix for issued text CAPTCHA answers, keyed by challenge id.
     *
     * @var string
     */
    private const CAPTCHA_TRANSIENT_PREFIX = 'nemtly_booking_captcha_';

    /**
     * Rest base for the current object
     *
     * @var string
     */
    protected $rest_base = 'bookings';

    /**
     * Booking service
     *
     * @var Booking_Service
     */
    private $booking_service;

    /**
     * Payment service
     *
     * @var Payment_Service
     */
    private $payment_service;

    /**
     * Settings service
     *
     * @var Settings_Service
     */
    private $settings_service;

    /**
     * Booking form service
     *
     * @var \NemtlyBooking\Services\Booking_Form_Service
     */
    private $booking_form_service;

    /**
     * Invoice service
     *
     * @var \NemtlyBooking\Services\Invoice_Service
     */
    private $invoice_service;

    /**
     * Calendar file (.ics) service
     *
     * @var \NemtlyBooking\Services\Ics_Service
     */
    private $ics_service;

    /**
     * Booking repository
     *
     * @var Booking_Repository
     */
    private $booking_repository;

    /**
     * Event repository
     *
     * @var Event_Repository
     */
    private $event_repository;

    /**
     * Payment repository
     *
     * @var Payment_Repository_Interface
     */
    private $payment_repository;

    /**
     * Pricing service (coupon and tax).
     *
     * @var \NemtlyBooking\Services\Pricing_Service
     */
    private $pricing_service;

    /**
     * Dependency injection container
     *
     * @var Container
     */
    private $container;

    /**
     * Constructor
     *
     * @since PBOOKING_SINCE
     *
     * @param Container $container Dependency injection container.
     */
    public function __construct( Container $container ) {
        parent::__construct();
        $this->container = $container;

        // Get services from container
        $this->booking_repository = $container->get( 'booking_repository' );
        $this->event_repository   = $container->get( 'event_repository' );
        $this->booking_service    = $container->get( 'booking_service' );
        $this->payment_service    = $container->get( 'payment_service' );
        $this->payment_repository = $container->get( 'payment_repository' );
        $this->settings_service   = $container->get( 'settings_service' );
        $this->pricing_service    = $container->get( 'pricing_service' );
        $this->invoice_service    = $container->get( 'invoice_service' );

        $this->booking_form_service = $container->get( 'booking_form_service' );
        $this->ics_service          = $container->get( 'ics_service' );

        add_filter( 'rest_pre_serve_request', [ $this, 'serve_ics' ], 10, 3 );
    }

    /**
     * Register the routes for bookings
     *
     * @since PBOOKING_SINCE
     */
    public function register_routes() {
        // Public endpoint for frontend to know which payment methods are available
        register_rest_route(
            $this->namespace,
            '/payment-methods',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_payment_methods' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        // Public price breakdown (coupon and tax) for the booking form.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/quote',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'get_quote' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                ],
            ]
        );

        // Public endpoint that issues a text CAPTCHA question; the answer stays here.
        register_rest_route(
            $this->namespace,
            '/captcha',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_captcha_challenge' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                ],
            ]
        );

        // Register collection endpoints
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => $this->get_collection_params(),
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                    'args'                => $this->get_endpoint_args_for_item_schema(),
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Sessions (date + start time) an event has bookings for, feeding the Session filter.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/sessions',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_sessions' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => [
                        'event_id' => [
                            'description' => __( 'Event to list sessions for.', 'nemtly-booking' ),
                            'type'        => 'integer',
                            'required'    => true,
                            'minimum'     => 1,
                        ],
                        'status'   => $this->get_collection_params()['status'],
                    ],
                ],
            ]
        );

        // Attendee list download, honouring the same filters as the collection.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/export',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'export_items' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => array_merge(
                        array_diff_key( $this->get_collection_params(), array_flip( [ 'per_page', 'page', 'orderby', 'order' ] ) ),
                        [
                            'format' => [
                                'description' => __( 'Export format.', 'nemtly-booking' ),
                                'type'        => 'string',
                                'default'     => 'csv',
                            ],
                        ]
                    ),
                ],
            ]
        );

        // Register single booking endpoints
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                'args'   => [
                    'id' => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_item' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Public link from the balance email and My Bookings. The `token` is the
        // authorisation; it redirects to a Stripe Checkout page for the balance.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/uuid/(?P<uuid>[a-zA-Z0-9\-]+)/pay-balance',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'pay_balance' ],
                    'permission_callback' => '__return_true',
                    'args'                => [
                        'token' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // Admin: record a balance paid at the venue.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/payments',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'record_payment' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => [
                        'amount' => [
                            'type'     => 'number',
                            'required' => true,
                        ],
                        'method' => [
                            'type' => 'string',
                            'enum' => [ 'cash', 'card', 'other' ],
                        ],
                    ],
                ],
            ]
        );

        // Admin: email the balance link now.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/send-balance-link',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'send_balance_link' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Admin: create the meeting link again after a provider failure.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/meeting',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_meeting' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Admin: meeting providers for the event wizard.
        register_rest_route(
            $this->namespace,
            '/settings/meeting-providers',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_meeting_providers' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Admin: email the invoice to the customer again.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/resend-invoice',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'resend_invoice' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Admin: a sample invoice from the saved invoice settings.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/invoice-preview',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_invoice_preview' ],
                    'permission_callback' => [ $this, 'admin_permission_check' ],
                ],
            ]
        );

        // Invoice PDF download. The HMAC in `sig` is the authorisation, as for the .ics file.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/uuid/(?P<uuid>[a-zA-Z0-9\-]+)/invoice',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_invoice' ],
                    'permission_callback' => '__return_true',
                    'args'                => [
                        'sig' => [
                            'type'     => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // Register booking by UUID endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/uuid/(?P<uuid>[a-zA-Z0-9\-]+)',
            [
                'args' => [
                    'uuid' => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'string',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item_by_uuid' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                ],
            ]
        );

        // Public calendar file download. The HMAC in `sig` is the authorisation:
        // the file carries the customer's name and email.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/uuid/(?P<uuid>[a-zA-Z0-9\-]+)/ics',
            [
                'args' => [
                    'uuid' => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'string',
                    ],
                    'sig'  => [
                        'description' => __( 'Download signature from the booking email or confirmation screen.', 'nemtly-booking' ),
                        'type'        => 'string',
                        'required'    => true,
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item_ics' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        // Attendee self-service cancellation, authorized by the magic-link session cookie.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/cancel',
            [
                'args' => [
                    'id'    => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                    'nonce' => [
                        'description' => __( 'Cancellation nonce issued with the dashboard.', 'nemtly-booking' ),
                        'type'        => 'string',
                        'required'    => true,
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'cancel_own_booking' ],
                    'permission_callback' => [ $this, 'cancel_own_booking_permissions_check' ],
                ],
            ]
        );

        // Attendee self-service rescheduling, authorized like cancellation.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/reschedule',
            [
                'args' => [
                    'id'            => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                    'nonce'         => [
                        'description' => __( 'Reschedule nonce issued with the dashboard.', 'nemtly-booking' ),
                        'type'        => 'string',
                        'required'    => true,
                    ],
                    'booking_date'  => [
                        'description' => __( 'New booking date (Y-m-d).', 'nemtly-booking' ),
                        'type'        => 'string',
                        'required'    => true,
                    ],
                    'booking_start' => [
                        'description' => __( 'New slot start (H:i) for slot-based events.', 'nemtly-booking' ),
                        'type'        => 'string',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'reschedule_own_booking' ],
                    'permission_callback' => [ $this, 'reschedule_own_booking_permissions_check' ],
                ],
            ]
        );

        // Register booking status update endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/status',
            [
                'args' => [
                    'id' => [
                        'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_booking_status' ],
                    'permission_callback' => [ $this, 'permission_check' ],
                    'args'                => [
                        'status' => [
                            'description' => __( 'New booking status.', 'nemtly-booking' ),
                            'type'        => 'string',
                            'enum'        => [ 'pending', 'confirmed', 'cancelled', 'rejected', 'waitlisted' ],
                            'required'    => true,
                        ],
                        'reason' => [
                            'description' => __( 'Why the status changed. A rejection reason is emailed to the customer.', 'nemtly-booking' ),
                            'type'        => 'string',
                            'default'     => '',
                        ],
                    ],
                ],
            ]
        );

        // Register booking statistics endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/stats',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_booking_statistics' ],
                    'permission_callback' => [ $this, 'admin_permission_check' ],
                ],
            ]
        );

        // Register bulk update endpoint
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/bulk-update',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'bulk_update_bookings' ],
                    // Admin only: it deletes and writes raw booking data without the per-role rules.
                    'permission_callback' => [ $this, 'admin_permission_check' ],
                    'args'                => [
                        'booking_ids' => [
                            'description' => __( 'Array of booking IDs to update.', 'nemtly-booking' ),
                            'type'        => 'array',
                            'items'       => [
                                'type' => 'integer',
                            ],
                            'required'    => true,
                        ],
                        'action'      => [
                            'description' => __( 'Action to perform on bookings.', 'nemtly-booking' ),
                            'type'        => 'string',
                            'enum'        => [ 'update_status', 'delete' ],
                            'required'    => true,
                        ],
                        'data'        => [
                            'description' => __( 'Data for the action.', 'nemtly-booking' ),
                            'type'        => 'object',
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Get available payment methods for the booking form (public).
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_payment_methods( $request ) {
        $data = [
            'accept_stripe'               => (bool) $this->settings_service->get_setting( 'accept_stripe', true ),
            'accept_manual_payment'       => (bool) $this->settings_service->get_setting( 'accept_manual_payment', false ),
            'manual_payment_label'        => $this->settings_service->get_setting( 'manual_payment_label', '' ),
            'manual_payment_instructions' => $this->settings_service->get_setting( 'manual_payment_instructions', '' ),
            'coupons_enabled'             => (bool) $this->settings_service->get_setting( 'coupons_enabled', false ),
        ];
        return new WP_REST_Response(
            [
                'success' => true,
                'data'    => $data,
            ],
            200
        );
    }

    /**
     * Send the customer to Stripe to pay a booking's balance.
     *
     * Problems send them back to My Bookings with `balance_error`.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response A redirect.
     */
    public function pay_balance( $request ) {
        $uuid    = (string) $request->get_param( 'uuid' );
        $token   = (string) $request->get_param( 'token' );
        $booking = hash_equals( Payment_Service::balance_token( $uuid ), $token ) ? $this->booking_service->get_booking_by_uuid( $uuid ) : null;

        $target = $booking ? $this->payment_service->start_balance_checkout( $booking ) : new WP_Error( 'invalid_link' );
        if ( is_wp_error( $target ) ) {
            $target = add_query_arg( 'balance_error', $target->get_error_code(), $this->payment_service->dashboard_url() );
        }

        $response = new WP_REST_Response( null, 302 );
        $response->header( 'Location', esc_url_raw( $target ) );

        return $response;
    }

    /**
     * Record a balance paid at the venue.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function record_payment( $request ) {
        $booking = $this->booking_service->get_booking( (int) $request->get_param( 'id' ) );
        if ( ! $booking || $this->is_outside_staff_scope( $booking ) ) {
            return $this->booking_not_found_error();
        }

        $payment = $this->payment_service->record_venue_payment(
            $booking->get_id(),
            (float) $request->get_param( 'amount' ),
            sanitize_key( (string) $request->get_param( 'method' ) )
        );
        if ( is_wp_error( $payment ) ) {
            return $payment;
        }

        return new WP_REST_Response(
            [
                'success' => true,
                'data'    => $this->prepare_item_for_response( $this->booking_service->get_booking( $booking->get_id() ), $request ),
            ],
            201
        );
    }

    /**
     * Email the balance link to the customer now.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function send_balance_link( $request ) {
        $booking = $this->booking_service->get_booking( (int) $request->get_param( 'id' ) );
        if ( ! $booking || $this->is_outside_staff_scope( $booking ) ) {
            return $this->booking_not_found_error();
        }

        if ( ! $this->payment_service->send_balance_link( $booking ) ) {
            return new WP_Error( 'nothing_due', __( 'There is nothing left to pay on this booking.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }

        return new WP_REST_Response(
            [
                'success' => true,
                'message' => __( 'Balance link sent.', 'nemtly-booking' ),
            ],
            200
        );
    }

    /**
     * Create (or join) the booking's session meeting now. The admin "Create link" button.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function create_meeting( $request ) {
        $booking = $this->booking_service->get_booking( (int) $request->get_param( 'id' ) );
        if ( ! $booking || $this->is_outside_staff_scope( $booking ) ) {
            return $this->booking_not_found_error();
        }
        if ( ! $booking->is_confirmed() ) {
            return new WP_Error( 'not_confirmed', __( 'Only confirmed bookings get a meeting link.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }

        $meeting = $this->container->get( 'meeting_service' )->attach( $booking );
        if ( null === $meeting ) {
            return new WP_Error( 'no_meeting_provider', __( 'This event doesn\'t create meeting links.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }
        if ( is_wp_error( $meeting ) ) {
            return $meeting;
        }

        return new WP_REST_Response(
            [
                'success'     => true,
                'meeting_url' => $meeting['url'],
            ],
            200
        );
    }

    /**
     * Meeting providers an event can use, for the wizard.
     *
     * @since PBOOKING_SINCE
     *
     * @return WP_REST_Response
     */
    public function get_meeting_providers() {
        $providers = [];
        foreach ( $this->container->get( 'meeting_service' )->providers() as $provider ) {
            $providers[] = [
                'id'        => $provider->get_id(),
                'label'     => $provider->get_label(),
                'available' => $provider->is_available(),
            ];
        }

        return new WP_REST_Response( $providers, 200 );
    }

    /**
     * Email a booking's invoice to the customer again.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function resend_invoice( $request ) {
        $booking = $this->booking_service->get_booking( (int) $request->get_param( 'id' ) );
        if ( ! $booking || $this->is_outside_staff_scope( $booking ) ) {
            return $this->booking_not_found_error();
        }

        if ( ! $this->invoice_service->resend( $booking ) ) {
            return new WP_Error( 'no_invoice', __( 'This booking has nothing to invoice.', 'nemtly-booking' ), [ 'status' => 409 ] );
        }

        return new WP_REST_Response(
            [
                'success' => true,
                'message' => __( 'Invoice sent.', 'nemtly-booking' ),
            ],
            200
        );
    }

    /**
     * Download a booking's invoice PDF.
     *
     * A wrong or missing signature answers like a missing booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error The PDF bytes, sent raw by serve_ics().
     */
    public function get_invoice( $request ) {
        $uuid    = (string) $request->get_param( 'uuid' );
        $booking = $this->booking_service->get_booking_by_uuid( $uuid );

        if ( ! $booking || ! hash_equals( \NemtlyBooking\Services\Invoice_Service::sign( $uuid ), (string) $request->get_param( 'sig' ) ) || ! $this->invoice_service->has_invoice( $booking ) ) {
            return $this->booking_not_found_error();
        }

        return $this->pdf_response( $this->invoice_service->pdf( $this->invoice_service->data_for( $booking ) ), $this->invoice_service->number( $booking->get_id() ) );
    }

    /**
     * A sample invoice PDF for the settings screen.
     *
     * @since PBOOKING_SINCE
     *
     * @return WP_REST_Response|WP_Error
     */
    public function get_invoice_preview() {
        return $this->pdf_response( $this->invoice_service->pdf( $this->invoice_service->sample_data() ), 'invoice-preview' );
    }

    /**
     * Wrap PDF bytes in a response that serve_ics() sends raw.
     *
     * @param string|WP_Error $pdf      PDF bytes.
     * @param string          $filename File name without extension.
     *
     * @return WP_REST_Response|WP_Error
     */
    private function pdf_response( $pdf, string $filename ) {
        if ( is_wp_error( $pdf ) ) {
            return $pdf;
        }

        $response = new WP_REST_Response( $pdf );
        $response->header( 'Content-Type', 'application/pdf' );
        $response->header( 'Content-Disposition', 'inline; filename="' . sanitize_file_name( $filename ) . '.pdf"' );

        return $response;
    }

    /**
     * Price breakdown for a prospective booking: price, coupon, tax and total.
     *
     * Prices the same way create_item() does, so the form shows what will be charged.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function get_quote( $request ) {
        $data = $request->get_json_params();
        if ( empty( $data ) ) {
            $data = $request->get_body_params();
        }

        $event = $this->event_repository->find( (int) ( $data['event_id'] ?? 0 ) );
        $post  = $event ? get_post( $event->get_id() ) : null;
        if ( ! $post || ( 'publish' !== $post->post_status && ! parent::permission_check() ) ) {
            return new WP_Error( 'event_not_found', __( 'Event not found.', 'nemtly-booking' ), [ 'status' => 404 ] );
        }

        if ( ! empty( $data['booking_time'] ) && empty( $data['booking_start'] ) ) {
            $data['booking_start'] = $data['booking_time'];
        }

        try {
            $terms = $this->booking_service->resolve_booking_terms( $event, $data );
        } catch ( \Exception $e ) {
            return new WP_Error( 'quote_unavailable', $e->getMessage(), [ 'status' => 409 ] );
        }

        $quote = $this->pricing_service->quote(
            (float) $terms['price'],
            $event->get_id(),
            sanitize_text_field( (string) ( $data['coupon_code'] ?? '' ) ),
            sanitize_email( (string) ( $data['attendee_email'] ?? '' ) )
        );
        if ( is_wp_error( $quote ) ) {
            return $quote;
        }

        unset( $quote['coupon_id'] );

        return new WP_REST_Response(
            [
                'success' => true,
                'data'    => $quote,
            ],
            200
        );
    }

    /**
     * Get a collection of bookings
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_items( $request ) {
        $per_page = $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 10;
        $page     = $request->get_param( 'page' ) ? $request->get_param( 'page' ) : 1;
        $args     = [
            'per_page' => $per_page,
            'page'     => $page,
        ];

        $args = array_merge( $args, $this->get_filter_args( $request ) );

        // Sorting (repository validates against an allowlist of columns).
        $orderby = $request->get_param( 'orderby' );
        if ( ! empty( $orderby ) ) {
            $args['orderby'] = sanitize_text_field( $orderby );
        }
        $order = $request->get_param( 'order' );
        if ( ! empty( $order ) ) {
            $args['order'] = strtoupper( sanitize_text_field( $order ) );
        }

        // Remove empty values
        $args = array_filter(
            $args,
            function ( $value ) {
                return ! empty( $value );
            }
        );

        // A staff member only ever sees their own bookings. Forced after
        // array_filter so it cannot be dropped, and after the request's own
        // params so it cannot be widened from the outside.
        $staff_scope = $this->get_forced_staff_scope();
        if ( $staff_scope > 0 ) {
            $args['staff_id'] = $staff_scope;
        }

        try {
            $bookings    = $this->booking_service->get_bookings( $args );
            $total_items = $this->booking_repository->count( $args );
            $total_pages = ceil( $total_items / $args['per_page'] );

            $response_data = [];
            foreach ( $bookings as $booking ) {
                try {
                    $response_data[] = $this->prepare_item_for_response( $booking, $request );
                } catch ( \Exception $e ) {
                    continue;
                }
            }

            return rest_ensure_response(
                [
                    'success'    => true,
                    'result'     => $response_data,
                    'pagination' => [
                        'total_items'  => $total_items,
                        'total_pages'  => $total_pages,
                        'current_page' => $args['page'],
                        'per_page'     => $args['per_page'],
                    ],
                ]
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_retrieval_failed',
                $e->getMessage(),
                [ 'status' => 500 ]
            );
        }
    }

    /**
     * Read the booking filters shared by the list and the attendee export.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return array Repository filters; empty filters are omitted.
     */
    private function get_filter_args( $request ): array {
        $args = [];

        $status = $request->get_param( 'status' );
        if ( ! empty( $status ) ) {
            $args['status'] = $status;
        }

        $event_id = $request->get_param( 'event_id' );
        if ( ! empty( $event_id ) && '0' !== $event_id ) {
            $args['event_id'] = intval( $event_id );
        }

        $user_id = $request->get_param( 'user_id' );
        if ( ! empty( $user_id ) && '0' !== $user_id ) {
            $args['user_id'] = intval( $user_id );
        }

        // Managers filter by staff member; for staff, get_items() forces their own ID over this.
        $staff_id = $request->get_param( 'staff_id' );
        if ( ! empty( $staff_id ) && '0' !== $staff_id ) {
            $args['staff_id'] = intval( $staff_id );
        }

        if ( $request->get_param( 'balance_due' ) ) {
            $args['balance_due'] = true;
        }

        foreach ( [ 'date_from', 'date_to', 'search', 'session_start' ] as $key ) {
            $value = $request->get_param( $key );
            if ( ! empty( $value ) ) {
                $args[ $key ] = $value;
            }
        }

        return $args;
    }

    /**
     * List the sessions an event has bookings for.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response
     */
    public function get_sessions( $request ) {
        $sessions = $this->booking_repository->find_sessions(
            absint( $request->get_param( 'event_id' ) ),
            $this->get_forced_staff_scope(),
            (array) $request->get_param( 'status' )
        );

        return rest_ensure_response(
            [
                'success' => true,
                'result'  => $sessions,
            ]
        );
    }

    /**
     * Download the attendee list matching the current filters.
     *
     * The body is streamed from `rest_pre_serve_request` so large events never
     * build the whole file in memory.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function export_items( $request ) {
        $export_service = $this->container->get( 'attendee_export_service' );

        /**
         * Filters the available attendee export formats.
         *
         * @since PBOOKING_SINCE
         *
         * @param array $formats Format key => callable( resource $handle, array $filters ) that writes the file.
         */
        $formats = apply_filters( 'nemtly_booking_export_formats', [ 'csv' => [ $export_service, 'stream_csv' ] ] );
        $format  = (string) $request->get_param( 'format' );
        if ( ! isset( $formats[ $format ] ) || ! is_callable( $formats[ $format ] ) ) {
            return new WP_Error(
                'booking_export_format',
                __( 'Unsupported export format.', 'nemtly-booking' ),
                [ 'status' => 400 ]
            );
        }

        $filters     = $this->get_filter_args( $request );
        $staff_scope = $this->get_forced_staff_scope();
        if ( $staff_scope > 0 ) {
            $filters['staff_id'] = $staff_scope;
        }

        $event_slug = ! empty( $filters['event_id'] ) ? (string) get_post_field( 'post_name', $filters['event_id'] ) : '';
        $date       = ! empty( $filters['date_from'] ) && ( $filters['date_to'] ?? '' ) === $filters['date_from'] ? $filters['date_from'] : '';
        $filename   = Attendee_Export_Service::build_filename( $event_slug, $date );
        if ( 'csv' !== $format ) {
            $filename = preg_replace( '/\.csv$/', '.' . sanitize_key( $format ), $filename );
        }

        add_filter(
            'rest_pre_serve_request',
            function ( $served, $result, $served_request ) use ( $request, $formats, $format, $filters, $filename ) {
                if ( $served_request !== $request ) {
                    return $served;
                }

                header( 'Content-Type: ' . ( 'csv' === $format ? 'text/csv' : 'application/octet-stream' ) . '; charset=utf-8' );
                header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
                header( 'X-Content-Type-Options: nosniff' );

                $handle = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download.
                call_user_func( $formats[ $format ], $handle, $filters );
                fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the download.

                return true;
            },
            10,
            3
        );

        return new WP_REST_Response( null, 200 );
    }

    /**
     * Get a single booking
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_item( $request ) {
        $booking_id = $request->get_param( 'id' );

        try {
            $booking = $this->booking_service->get_booking( $booking_id );

            if ( ! $booking ) {
                return new WP_Error(
                    'booking_not_found',
                    __( 'Booking not found.', 'nemtly-booking' ),
                    [ 'status' => 404 ]
                );
            }

            // Staff may only read bookings assigned to them.
            if ( $this->is_outside_staff_scope( $booking ) ) {
                return $this->booking_not_found_error();
            }

            $response_data = $this->prepare_item_for_response( $booking, $request );

            return new WP_REST_Response(
                [
                    'success' => true,
                    'result'  => $response_data,
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_retrieval_failed',
                $e->getMessage(),
                [ 'status' => 500 ]
            );
        }
    }

    /**
     * Get a single booking by UUID
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_item_by_uuid( $request ) {
        $uuid = $request->get_param( 'uuid' );

        try {
            $booking = $this->booking_service->get_booking_by_uuid( $uuid );

            if ( ! $booking || $this->is_outside_staff_scope( $booking ) ) {
                return $this->booking_not_found_error();
            }

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => $this->prepare_item_for_response( $booking, $request ),
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_retrieval_failed',
                $e->getMessage(),
                [ 'status' => 500 ]
            );
        }
    }

    /**
     * Check if the request may create a booking.
     *
     * Admins always can. Everyone else, including logged-out visitors, can
     * book through the public booking form, subject to the public rate limit.
     * create_item() strips admin-only fields from those requests.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return bool
     */
    public function create_item_permissions_check( $request ) {
        if ( parent::permission_check() ) {
            return true;
        }

        return $this->check_public_permissions();
    }

    /**
     * Create a new booking
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( $request ) {
        $booking_data = $request->get_json_params();
        if ( empty( $booking_data ) ) {
            $booking_data = $request->get_body_params();
        }

        // Public (non-admin) bookings: drop fields only the server or an admin may
        // set, and only allow booking published events.
        if ( ! parent::permission_check() ) {
            unset(
                $booking_data['admin_payment_action'],
                $booking_data['booking_status'],
                $booking_data['user_id'],
                $booking_data['exclude_booking_id']
            );

            if ( isset( $booking_data['booking_meta'] ) && is_array( $booking_data['booking_meta'] ) ) {
                /**
                 * Filters which booking_meta keys a visitor's booking may set.
                 *
                 * Every other key (pricing, refunds, reschedule count, calendar IDs…)
                 * is set by the server or an admin only.
                 *
                 * @since PBOOKING_SINCE
                 *
                 * @param string[] $keys Allowed keys.
                 */
                $public_keys = (array) apply_filters( 'nemtly_booking_public_booking_meta_keys', [ 'reminder', 'notes', 'custom_fields' ] );

                $booking_data['booking_meta'] = array_intersect_key( $booking_data['booking_meta'], array_flip( $public_keys ) );
            }

            $event_post = get_post( (int) ( $booking_data['event_id'] ?? 0 ) );
            if ( ! $event_post || 'nemtly_event' !== $event_post->post_type || 'publish' !== $event_post->post_status ) {
                return new WP_Error(
                    'event_not_found',
                    __( 'Event not found.', 'nemtly-booking' ),
                    [ 'status' => 404 ]
                );
            }
        }

        // Map frontend slot field names to service-expected names.
        if ( ! empty( $booking_data['booking_time'] ) && empty( $booking_data['booking_start'] ) ) {
            $booking_data['booking_start'] = $booking_data['booking_time'];
        }
        if ( ! empty( $booking_data['booking_end_time'] ) && empty( $booking_data['booking_end'] ) ) {
            $booking_data['booking_end'] = $booking_data['booking_end_time'];
        }

        // Validate required fields
        $required_fields = [ 'event_id', 'attendee_name', 'attendee_email' ];
        foreach ( $required_fields as $field ) {
            if ( empty( $booking_data[ $field ] ) ) {
                return new WP_Error(
                    'missing_required_field',
                    sprintf(
                        // translators: %s is the name of the missing field.
                        __( 'Missing required field: %s', 'nemtly-booking' ),
                        $field
                    ),
                    [ 'status' => 400 ]
                );
            }
        }

        // CAPTCHA validation for public bookings (skip for admin-created bookings).
        if ( ! parent::permission_check() ) {
            $captcha_result = $this->validate_captcha( $booking_data );
            if ( is_wp_error( $captcha_result ) ) {
                return $captcha_result;
            }
        }

        // Check answers to the booking form questions. Required questions are
        // only enforced on public bookings: an admin creating a booking by hand
        // doesn't fill in the customer's questions. Nor does a waitlist entry,
        // which only asks for a name and email.
        $answers = $this->booking_form_service->resolve_answers(
            $this->booking_form_service->get_event_fields( (int) $booking_data['event_id'] ),
            $booking_data['booking_meta']['custom_fields'] ?? [],
            ! parent::permission_check() && empty( $booking_data['waitlist'] )
        );
        if ( is_wp_error( $answers ) ) {
            return $answers;
        }
        if ( ! empty( $answers ) ) {
            $booking_data['booking_meta']['custom_fields'] = $answers;
        } else {
            unset( $booking_data['booking_meta']['custom_fields'] );
        }

        // Waitlist entries take a dedicated path: no availability check, no payment.
        if ( ! empty( $booking_data['waitlist'] ) ) {
            try {
                $booking                     = $this->booking_service->create_waitlist_entry( $booking_data );
                $response_data               = $this->prepare_item_for_response( $booking, $request );
                $response_data['waitlisted'] = true;

                return new WP_REST_Response(
                    [
                        'success' => true,
                        'data'    => $response_data,
                        'message' => __( 'You are on the waitlist!', 'nemtly-booking' ),
                    ],
                    201
                );
            } catch ( \Exception $e ) {
                return new WP_Error(
                    'waitlist_failed',
                    $e->getMessage(),
                    [ 'status' => 400 ]
                );
            }
        }

        try {
            // Check if event is paid. With staff assigned the price follows the
            // person who will actually take the booking, resolved server side.
            $event = $this->event_repository->find( $booking_data['event_id'] );
            if ( ! $event ) {
                // The public-booking checks above already reject missing events;
                // authenticated requests reach this path and must not fatal in
                // resolve_booking_terms().
                return new WP_Error(
                    'event_not_found',
                    __( 'Event not found.', 'nemtly-booking' ),
                    [ 'status' => 404 ]
                );
            }
            $terms = $this->booking_service->resolve_booking_terms( $event, $booking_data );
            $price = (float) $terms['price'];

            if ( null !== $terms['staff_id'] ) {
                $booking_data['staff_id'] = $terms['staff_id'];
            }

            // Coupon and tax. From here on $price is what the customer pays: a
            // 100% coupon makes the booking free.
            $quote       = null;
            $coupon_code = sanitize_text_field( (string) ( $booking_data['coupon_code'] ?? '' ) );
            $email       = sanitize_email( (string) $booking_data['attendee_email'] );
            unset( $booking_data['coupon_code'] );

            if ( $price > 0 ) {
                $quote = $this->pricing_service->quote( $price, (int) $booking_data['event_id'], $coupon_code, $email );
                if ( is_wp_error( $quote ) ) {
                    return $quote;
                }
                $price                                   = (float) $quote['total'];
                $booking_data['booking_meta']['pricing'] = $quote;
            }

            // Add payment info to meta if paid
            if ( $price > 0 ) {
                $currency                                       = $this->settings_service->get_setting( 'currency', 'USD' );
                $booking_data['booking_meta']['payment_amount'] = $price;
                $booking_data['booking_meta']['currency']       = $currency;
            }

            // How a paid booking will be paid decides its approval kind (spec 10).
            $payment_method = isset( $booking_data['payment_method'] ) ? sanitize_text_field( $booking_data['payment_method'] ) : 'stripe';
            $accept_stripe  = (bool) $this->settings_service->get_setting( 'accept_stripe', true );
            $accept_manual  = (bool) $this->settings_service->get_setting( 'accept_manual_payment', false );
            $use_manual     = ( 'manual' === $payment_method && $accept_manual ) || ( ! $accept_stripe && $accept_manual );

            $approval_kind = 'free';
            if ( $price > 0 ) {
                $approval_kind = $use_manual ? 'offline' : 'card';
            }

            // Held for approval when the event (or the site default) lists this
            // kind of booking. An admin's own booking is never held.
            $needs_approval = ! parent::permission_check() && $this->settings_service->booking_needs_approval( $event, $approval_kind );

            // Starting status: paid bookings wait for payment, held ones wait for
            // approval, the rest confirm. Public requests never get here with a
            // status, it is stripped above.
            if ( empty( $booking_data['booking_status'] ) ) {
                $booking_data['booking_status'] = $price > 0 || $needs_approval
                    ? Status::BOOKING_PENDING
                    : Status::BOOKING_CONFIRMED;
            }

            // A held card booking only starts awaiting approval once it is paid
            // (Payment_Service); free and offline ones await it straight away.
            if ( $needs_approval ) {
                $booking_data['booking_meta']['approval_kind'] = $approval_kind;
                if ( 'card' !== $approval_kind ) {
                    $booking_data['booking_meta']['awaiting_approval'] = true;
                }
            }

            // Handle admin payment actions — override status before creating booking
            $admin_payment_action = isset( $booking_data['admin_payment_action'] ) ? sanitize_text_field( $booking_data['admin_payment_action'] ) : '';

            if ( $price > 0 && ! empty( $admin_payment_action ) ) {
                // Admin-created bookings with payment action are auto-confirmed
                $booking_data['booking_status'] = Status::BOOKING_CONFIRMED;
            }

            // Deposit (card bookings from the form only): charge part now and
            // the balance later. payment_amount is what Stripe charges now.
            if ( $quote ) {
                $card              = ! $use_manual && $accept_stripe && empty( $admin_payment_action );
                $quote['pay_mode'] = Pricing_Service::pay_mode( $quote, $card, sanitize_key( (string) ( $booking_data['pay_mode'] ?? 'deposit' ) ) );

                $booking_data['booking_meta']['pricing'] = $quote;
                if ( 'deposit' === $quote['pay_mode'] ) {
                    $booking_data['booking_meta']['payment_amount'] = $quote['deposit'];
                    $booking_data['booking_meta']['balance_status'] = 'due';
                }
            }
            unset( $booking_data['pay_mode'] );

            // Hold the coupon use first: saving the booking sends emails, so it
            // can't be undone if the last use is taken meanwhile.
            if ( $quote ) {
                $held = $this->pricing_service->reserve_coupon( $quote, $email );
                if ( is_wp_error( $held ) ) {
                    return $held;
                }
            }

            try {
                $booking = $this->booking_service->create_booking( $booking_data, [ 'actor' => $this->get_actor() ] );
            } catch ( \Exception $e ) {
                if ( $quote ) {
                    $this->pricing_service->cancel_coupon_reservation( $quote );
                }
                return new WP_Error( 'booking_creation_failed', $e->getMessage(), [ 'status' => 400 ] );
            }

            if ( $quote ) {
                $this->pricing_service->attach_coupon( $quote, $booking->get_id(), $email );
            }

            $response_data                      = $this->prepare_item_for_response( $booking, $request );
            $response_data['awaiting_approval'] = $needs_approval;

            // Handle payment based on admin action or standard flow
            if ( $price > 0 && ! empty( $admin_payment_action ) ) {
                // Admin-created booking: handle payment based on selected action
                $currency = $this->settings_service->get_setting( 'currency', 'USD' );

                if ( 'manual_offline' === $admin_payment_action ) {
                    // Payment already collected — create a succeeded payment record
                    $this->create_admin_offline_payment( $booking, $price, $currency );
                    $response_data['requires_payment'] = false;
                }
                // 'waive' — no payment record created, booking is confirmed
            } elseif ( $price > 0 ) {
                // Standard (frontend) payment flow
                $currency = $this->settings_service->get_setting( 'currency', 'USD' );

                if ( $use_manual ) {
                    $this->create_pending_manual_payment( $booking, $price, $currency );
                    $response_data['requires_payment']    = false;
                    $response_data['payment_method']      = 'manual';
                    $response_data['manual_instructions'] = $this->settings_service->get_setting( 'manual_payment_instructions', '' );
                } elseif ( $accept_stripe ) {
                    try {
                        $payment_result = $this->payment_service->initiate_payment( $booking );
                        if ( ! empty( $payment_result['success'] ) && ! empty( $payment_result['client_secret'] ) ) {
                            $response_data['client_secret']    = $payment_result['client_secret'];
                            $response_data['requires_payment'] = true;
                            $response_data['stripe_pk']        = $this->settings_service->get_setting( 'stripe_publishable_key' );
                        } else {
                            $this->create_pending_stripe_fallback_payment( $booking, $price, $currency );
                            $response_data['requires_payment'] = false;
                            $response_data['payment_pending']  = true;
                            $response_data['message']          = __( 'Booking saved. We will contact you to complete payment.', 'nemtly-booking' );
                        }
                    } catch ( \Exception $e ) {
                        $this->create_pending_stripe_fallback_payment( $booking, $price, $currency );
                        $response_data['requires_payment'] = false;
                        $response_data['payment_pending']  = true;
                        $response_data['message']          = __( 'Booking saved. We will contact you to complete payment.', 'nemtly-booking' );
                    }
                } else {
                    $this->create_pending_stripe_fallback_payment( $booking, $price, $currency );
                    $response_data['requires_payment'] = false;
                    $response_data['payment_pending']  = true;
                    $response_data['message']          = __( 'Booking saved. We will contact you to complete payment.', 'nemtly-booking' );
                }
            }

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => $response_data,
                    'message' => __( 'Booking created successfully.', 'nemtly-booking' ),
                ],
                201
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_creation_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Create a pending payment record for manual/offline payment.
     *
     * @param Booking $booking  Booking entity.
     * @param float   $amount   Amount.
     * @param string  $currency Currency code.
     */
    private function create_pending_manual_payment( $booking, $amount, $currency ) {
        $payment_data = [
            'payable_id'     => $booking->get_id(),
            'payable_type'   => 'booking',
            'booking_id'     => $booking->get_id(),
            'transaction_id' => 'manual-' . $booking->get_id(),
            'amount'         => $amount,
            'currency'       => $currency,
            'status'         => 'pending',
            'gateway'        => 'manual',
        ];
        $payment      = new Payment( $payment_data );
        $this->payment_repository->create( $payment );
    }

    /**
     * Create a succeeded payment record for admin offline/manual payment.
     *
     * Used when an admin creates a booking and indicates payment was already
     * collected offline (cash, bank transfer, etc.).
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking $booking  Booking entity.
     * @param float   $amount   Amount.
     * @param string  $currency Currency code.
     */
    private function create_admin_offline_payment( $booking, $amount, $currency ) {
        $payment_data = [
            'payable_id'     => $booking->get_id(),
            'payable_type'   => 'booking',
            'booking_id'     => $booking->get_id(),
            'transaction_id' => 'admin-offline-' . $booking->get_id(),
            'amount'         => $amount,
            'currency'       => $currency,
            'status'         => 'succeeded',
            'gateway'        => 'offline',
        ];
        $payment      = new Payment( $payment_data );
        $this->payment_repository->create( $payment );
    }

    /**
     * Create a pending payment record when Stripe initiation fails (soft fallback).
     *
     * @param Booking $booking  Booking entity.
     * @param float   $amount   Amount.
     * @param string  $currency Currency code.
     */
    private function create_pending_stripe_fallback_payment( $booking, $amount, $currency ) {
        $payment_data = [
            'payable_id'     => $booking->get_id(),
            'payable_type'   => 'booking',
            'booking_id'     => $booking->get_id(),
            'transaction_id' => '',
            'amount'         => $amount,
            'currency'       => $currency,
            'status'         => 'pending',
            'gateway'        => 'stripe',
        ];
        $payment      = new Payment( $payment_data );
        $this->payment_repository->create( $payment );
    }

    /**
     * Download a booking's calendar file (.ics).
     *
     * A wrong or missing signature answers like a missing booking.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response|WP_Error The .ics text, sent raw by serve_ics().
     */
    public function get_item_ics( $request ) {
        $uuid    = (string) $request->get_param( 'uuid' );
        $booking = $this->booking_service->get_booking_by_uuid( $uuid );

        if ( ! $booking || ! hash_equals( \NemtlyBooking\Services\Ics_Service::sign( $uuid ), (string) $request->get_param( 'sig' ) ) ) {
            return $this->booking_not_found_error();
        }

        $event = $this->event_repository->find( $booking->get_event_id() );
        if ( ! $event ) {
            return $this->booking_not_found_error();
        }

        $method   = Status::BOOKING_CANCELLED === $booking->get_booking_status() ? 'CANCEL' : 'REQUEST';
        $response = new WP_REST_Response( $this->ics_service->build( $this->ics_service->get_event_props( $booking, $event ), $method ) );
        $response->header( 'Content-Type', 'text/calendar; charset=utf-8' );
        $response->header( 'Content-Disposition', 'attachment; filename="booking.ics"' );

        return $response;
    }

    /**
     * Send the .ics and invoice PDF downloads raw instead of as JSON.
     *
     * Headers from the response (text/calendar, attachment) are already sent
     * by the REST server when this filter runs.
     *
     * @since PBOOKING_SINCE
     *
     * @param bool             $served  Whether the request has already been served.
     * @param WP_HTTP_Response $result  Result to send.
     * @param WP_REST_Request  $request The request.
     *
     * @return bool True when this filter sent the body.
     */
    public function serve_ics( $served, $result, $request ) {
        if ( $served || ! preg_match( '#^/' . preg_quote( $this->namespace, '#' ) . '/bookings/(uuid/[^/]+/(ics|invoice)|invoice-preview)$#', $request->get_route() ) ) {
            return $served;
        }

        if ( 200 !== $result->get_status() || ! is_string( $result->get_data() ) ) {
            return $served;
        }

        echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/calendar file escaped per RFC 5545 by Ics_Service::build(), or an invoice PDF.

        return true;
    }

    /**
     * Update a booking
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {
        $booking_id   = (int) $request->get_param( 'id' );
        $booking_data = (array) $request->get_json_params();

        // Team panel: managers and staff change only status, time and (managers) contact details.
        if ( ! parent::permission_check() ) {
            if ( $this->is_outside_staff_scope( $this->booking_service->get_booking( $booking_id ) ) ) {
                return $this->booking_not_found_error();
            }
            $allowed  = [ 'booking_status', 'booking_date', 'booking_start' ];
            $statuses = [ Status::BOOKING_CONFIRMED, Status::BOOKING_CANCELLED ];
            if ( current_user_can( Staff_Service::CAP_MANAGE_BOOKINGS ) ) {
                $allowed = array_merge( $allowed, [ 'attendee_name', 'attendee_email', 'attendee_phone' ] );
                // Rejecting refunds a held payment, so it's for managers, not staff.
                $statuses[] = Status::BOOKING_REJECTED;
            }
            $booking_data = array_intersect_key( $booking_data, array_flip( $allowed ) );
            if ( isset( $booking_data['booking_status'] ) && ! in_array( $booking_data['booking_status'], $statuses, true ) ) {
                return new WP_Error( 'invalid_status', __( 'You can confirm or cancel a booking here.', 'nemtly-booking' ), [ 'status' => 400 ] );
            }
        }

        try {
            $booking = $this->booking_service->update_booking( $booking_id, $booking_data, [ 'actor' => $this->get_actor() ] );

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => $this->prepare_item_for_response( $booking, $request ),
                    'message' => __( 'Booking updated successfully.', 'nemtly-booking' ),
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_update_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Update booking status
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_booking_status( $request ) {
        $booking_id = (int) $request->get_param( 'id' );
        $status     = $request->get_param( 'status' );

        try {
            // Emails and calendar sync follow from the lifecycle hooks this fires.
            $booking = $this->booking_service->transition_status(
                $booking_id,
                $status,
                [
                    'actor'  => $this->get_actor(),
                    'reason' => sanitize_textarea_field( (string) $request->get_param( 'reason' ) ),
                ]
            );
            // Listeners may have changed it (a rejected card booking records its refund).
            $booking = $this->booking_service->get_booking( $booking_id ) ?? $booking;

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => $this->prepare_item_for_response( $booking, $request ),
                    'message' => __( 'Booking status updated successfully.', 'nemtly-booking' ),
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_status_update_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Delete a booking
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item( $request ) {
        $booking_id = (int) $request->get_param( 'id' );

        try {
            $this->booking_service->delete_booking( $booking_id );

            return new WP_REST_Response(
                [
                    'success' => true,
                    'message' => __( 'Booking deleted successfully.', 'nemtly-booking' ),
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_deletion_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Get booking statistics
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_booking_statistics( $request ) {
        try {
            $stats = $this->booking_service->get_booking_statistics();

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => $stats,
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'booking_statistics_failed',
                $e->getMessage(),
                [ 'status' => 500 ]
            );
        }
    }

    /**
     * Bulk update bookings
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error
     *
     * @throws \Exception If the action is not recognized.
     */
    public function bulk_update_bookings( $request ) {
        $booking_ids = $request->get_param( 'booking_ids' );
        $action      = $request->get_param( 'action' );
        $data        = $request->get_param( 'data' );

        try {
            $results       = [];
            $success_count = 0;
            $error_count   = 0;

            foreach ( $booking_ids as $booking_id ) {
                try {
                    switch ( $action ) {
                        case 'update_status':
                            $this->booking_service->update_booking( $booking_id, (array) $data, [ 'actor' => $this->get_actor() ] );
                            ++$success_count;
                            break;
                        case 'delete':
                            $this->booking_service->delete_booking( $booking_id );
                            ++$success_count;
                            break;
                        default:
                            throw new \Exception(
                                sprintf(
                                // translators: %s is the action that was not recognized.
                                    __( 'Unknown action: %s', 'nemtly-booking' ),
                                    $action
                                )
                            );
                    }
                } catch ( \Exception $e ) {
                    ++$error_count;
                    $results[] = [
                        'booking_id' => $booking_id,
                        'error'      => $e->getMessage(),
                    ];
                }
            }

            return new WP_REST_Response(
                [
                    'success' => true,
                    'data'    => [
                        'success_count' => $success_count,
                        'error_count'   => $error_count,
                        'errors'        => $results,
                    ],
                    'message' => sprintf(
                        // translators: %1$d successful, %2$d failed.
                        __( 'Bulk update completed. %1$d successful, %2$d failed.', 'nemtly-booking' ),
                        $success_count,
                        $error_count
                    ),
                ],
                200
            );
        } catch ( \Exception $e ) {
            return new WP_Error(
                'bulk_update_failed',
                $e->getMessage(),
                [ 'status' => 400 ]
            );
        }
    }

    /**
     * Prepare a booking for response
     *
     * @param Booking         $booking The booking object.
     * @param WP_REST_Request $request Request object.
     * @return array
     */
    public function prepare_item_for_response( $booking, $request ) {
        $event    = null;
        $event_id = $booking->get_event_id();

        // Only try to find event if event_id is valid
        if ( ! empty( $event_id ) && $event_id > 0 ) {
            try {
                $event = $this->event_repository->find( $event_id );
            } catch ( \Exception $e ) {
                $event = null;
            }
        }

        // Get payment information
        $payments = $this->payment_repository->find_by_booking_id( $booking->get_id() );
        $payment  = ! empty( $payments ) ? $payments[0]->to_array() : null;
        // Staff see that a payment exists, not the gateway's raw reply.
        if ( $payment && $this->get_forced_staff_scope() > 0 ) {
            unset( $payment['gateway_response'] );
        }

        return [
            'id'              => $booking->get_id(),
            'uuid'            => $booking->get_booking_uuid(),
            'event_id'        => $booking->get_event_id(),
            'user_id'         => $booking->get_user_id(),
            'staff_id'        => $booking->get_staff_id(),
            'staff_name'      => Attendee_Export_Service::staff_name( $booking ),
            'attendee_name'   => $booking->get_attendee_name(),
            'attendee_email'  => $booking->get_attendee_email(),
            'attendee_phone'  => $booking->get_attendee_phone(),
            'booking_date'    => $booking->get_booking_date(),
            'booking_start'   => $booking->get_booking_start(),
            'booking_end'     => $booking->get_booking_end(),
            'booking_status'  => $booking->get_booking_status(),
            'booking_meta'    => $booking->get_booking_meta(),
            'created_at'      => $booking->get_created_at(),
            'updated_at'      => $booking->get_updated_at(),
            'event'           => $event ? [
                'id'         => $event->get_id(),
                'title'      => method_exists( $event, 'get_title' ) ? $event->get_title() : '',
                'date'       => method_exists( $event, 'get_date' ) ? $event->get_date() : '',
                'time'       => method_exists( $event, 'get_time' ) ? $event->get_time() : '',
                'location'   => method_exists( $event, 'get_location' ) ? $event->get_location() : '',
                // The Team panel groups class sessions and offers rescheduling by type.
                'event_type' => $event->get_event_type(),
            ] : null,
            'payment'         => $payment,
            // Total, paid and due for priced bookings; `status` is `due` or `paid` when a deposit was taken.
            'balance'         => isset( $booking->get_booking_meta()['pricing'] )
                ? Payment_Service::balance_of( (array) $booking->get_booking_meta()['pricing'], (array) $payments ) + [ 'status' => (string) ( $booking->get_booking_meta()['balance_status'] ?? '' ) ]
                : null,
            // Signed PDF link for bookings with something to invoice.
            'invoice_url'     => $this->invoice_service->has_invoice( $booking ) ? \NemtlyBooking\Services\Invoice_Service::download_url( $booking->get_booking_uuid() ) : null,
            // Only confirmed bookings are worth adding to a calendar.
            'calendar_links'  => $event && $booking->is_confirmed() ? $this->ics_service->get_calendar_links( $booking, $event ) : null,
            'meeting_url'     => $event ? $booking->get_meeting_url( $event ) : '',
            // True when the event makes meeting links but this confirmed booking has none (admin "Create link").
            'meeting_missing' => $event && '' !== $event->get_meeting_provider() && $booking->is_confirmed() && empty( $booking->get_booking_meta()['meeting'] ),
        ];
    }

    /**
     * Check permissions for booking endpoints.
     *
     * Extends the admin-only base check: managers get everything but delete,
     * and staff may read and update bookings, which each handler then scopes
     * to their own.
     *
     * @since PBOOKING_SINCE
     *
     * @param \WP_REST_Request|null $request The request being authorised.
     *
     * @return bool
     */
    public function permission_check( $request = null ) {
        if ( parent::permission_check() ) {
            return true;
        }

        if ( ! $request instanceof WP_REST_Request || ! is_user_logged_in() ) {
            return false;
        }

        // Team panel managers: every booking, everything but deleting.
        if ( current_user_can( Staff_Service::CAP_MANAGE_BOOKINGS ) ) {
            return 'DELETE' !== $request->get_method();
        }

        if ( ! current_user_can( Staff_Service::CAP_VIEW_OWN ) ) {
            return false;
        }

        if ( 'GET' === $request->get_method() ) {
            return true;
        }

        // Staff may update their own bookings (confirm, cancel, reschedule) and nothing else.
        return current_user_can( Staff_Service::CAP_MANAGE_OWN )
            && in_array( $request->get_method(), [ 'PUT', 'PATCH', 'POST' ], true )
            && (bool) preg_match( '#^/' . preg_quote( $this->namespace, '#' ) . '/bookings/\d+$#', $request->get_route() );
    }

    /**
     * Admin-only check, without the manager and staff allowances of permission_check().
     *
     * @since PBOOKING_SINCE
     *
     * @return bool
     */
    public function admin_permission_check() {
        return parent::permission_check();
    }

    /**
     * Name who is making this request, for the lifecycle hooks' context.
     *
     * @since PBOOKING_SINCE
     *
     * @return string `admin`, `staff` or `customer`.
     */
    private function get_actor(): string {
        // Managers act for the site owner, so their changes follow the admin rules.
        if ( parent::permission_check() || current_user_can( Staff_Service::CAP_MANAGE_BOOKINGS ) ) {
            return 'admin';
        }

        return $this->get_forced_staff_scope() > 0 ? 'staff' : 'customer';
    }

    /**
     * Whether the current user is a staff member and this booking isn't theirs.
     *
     * Every single-booking read and the update route check this. A missing
     * booking counts as outside the scope.
     *
     * @since PBOOKING_SINCE
     *
     * @param Booking|null $booking The booking being accessed.
     *
     * @return bool True when access must be refused.
     */
    private function is_outside_staff_scope( ?Booking $booking ): bool {
        $staff_scope = $this->get_forced_staff_scope();

        return $staff_scope > 0 && ( ! $booking || (int) $booking->get_staff_id() !== $staff_scope );
    }

    /**
     * The 404 returned for a booking that doesn't exist, or that the current
     * staff member may not see, so the response never reveals which.
     *
     * @since PBOOKING_SINCE
     *
     * @return WP_Error
     */
    private function booking_not_found_error(): WP_Error {
        return new WP_Error(
            'booking_not_found',
            __( 'Booking not found.', 'nemtly-booking' ),
            [ 'status' => 404 ]
        );
    }

    /**
     * Get the staff ID that bookings must be restricted to, if any.
     *
     * Returns 0 for anyone who may see every booking. Any other value must be
     * applied as a hard filter, not merged with request parameters.
     *
     * @since PBOOKING_SINCE
     *
     * @return int Staff user ID to scope to, or 0 for unrestricted access.
     */
    private function get_forced_staff_scope(): int {
        if ( current_user_can( 'manage_options' ) || current_user_can( Staff_Service::CAP_MANAGE_BOOKINGS ) ) {
            return 0;
        }

        if ( current_user_can( Staff_Service::CAP_VIEW_OWN ) ) {
            return get_current_user_id();
        }

        return 0;
    }

    /**
     * Get the booking schema
     *
     * @return array
     */
    public function get_item_schema() {
        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'booking',
            'type'       => 'object',
            'properties' => [
                'id'             => [
                    'description' => __( 'Unique identifier for the booking.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'readonly'    => true,
                ],
                'uuid'           => [
                    'description' => __( 'Unique UUID for the booking.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'readonly'    => true,
                ],
                'event_id'       => [
                    'description' => __( 'The ID of the event being booked.', 'nemtly-booking' ),
                    'type'        => 'integer',
                    'required'    => true,
                ],
                'user_id'        => [
                    'description' => __( 'The ID of the user making the booking.', 'nemtly-booking' ),
                    'type'        => 'integer',
                ],
                'attendee_name'  => [
                    'description' => __( 'The name of the attendee.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'required'    => true,
                ],
                'attendee_email' => [
                    'description' => __( 'The email of the attendee.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'email',
                    'required'    => true,
                ],
                'attendee_phone' => [
                    'description' => __( 'The phone number of the attendee.', 'nemtly-booking' ),
                    'type'        => 'string',
                ],
                'booking_date'   => [
                    'description' => __( 'The date of the booking.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date',
                ],
                'booking_start'  => [
                    'description' => __( 'The start time of the booking.', 'nemtly-booking' ),
                    'type'        => 'string',
                ],
                'booking_end'    => [
                    'description' => __( 'The end time of the booking.', 'nemtly-booking' ),
                    'type'        => 'string',
                ],
                'booking_status' => [
                    'description' => __( 'The status of the booking.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'enum'        => [ 'pending', 'confirmed', 'cancelled', 'waitlisted' ],
                ],
                'booking_meta'   => [
                    'description' => __( 'Additional booking metadata.', 'nemtly-booking' ),
                    'type'        => 'object',
                ],
                'created_at'     => [
                    'description' => __( 'The date the booking was created.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date-time',
                    'readonly'    => true,
                ],
                'updated_at'     => [
                    'description' => __( 'The date the booking was last updated.', 'nemtly-booking' ),
                    'type'        => 'string',
                    'format'      => 'date-time',
                    'readonly'    => true,
                ],
            ],
        ];
    }

    /**
     * Get collection parameters
     *
     * @return array
     */
    public function get_collection_params() {
        return [
            'per_page'      => [
                'description'       => __( 'Maximum number of items to be returned in result set.', 'nemtly-booking' ),
                'type'              => 'integer',
                'default'           => 10,
                'minimum'           => 1,
                'maximum'           => 100,
                'sanitize_callback' => 'absint',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'page'          => [
                'description'       => __( 'Current page of the collection.', 'nemtly-booking' ),
                'type'              => 'integer',
                'default'           => 1,
                'minimum'           => 1,
                'sanitize_callback' => 'absint',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'status'        => [
                'description'       => __( 'Filter bookings by status. Accepts one status or a list.', 'nemtly-booking' ),
                'type'              => [ 'string', 'array' ],
                'items'             => [
                    'type' => 'string',
                    'enum' => Status::booking_statuses(),
                ],
                'sanitize_callback' => function ( $value ) {
                    return array_values( array_unique( array_filter( array_map( 'strval', (array) $value ) ) ) );
                },
                // An unknown status is an error: dropping it would remove the filter and return every booking.
                'validate_callback' => function ( $value ) {
                    foreach ( (array) $value as $status ) {
                        if ( ! is_string( $status ) || ( '' !== $status && ! in_array( $status, Status::booking_statuses(), true ) ) ) {
                            return false;
                        }
                    }

                    return true;
                },
            ],
            'session_start' => [
                'description'       => __( 'Only bookings starting at this time (H:i), to pick one session.', 'nemtly-booking' ),
                'type'              => 'string',
                'validate_callback' => function ( $value ) {
                    return '' === $value || 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value );
                },
            ],
            'balance_due'   => [
                'description' => __( 'Only bookings with a deposit paid and a balance still due.', 'nemtly-booking' ),
                'type'        => 'boolean',
            ],
            'event_id'      => [
                'description' => __( 'Filter bookings by event ID.', 'nemtly-booking' ),
                'type'        => 'integer',
                'default'     => 0,
            ],
            'user_id'       => [
                'description' => __( 'Filter bookings by user ID.', 'nemtly-booking' ),
                'type'        => 'integer',
                'default'     => 0,
            ],
            'search'        => [
                'description' => __( 'Search bookings by customer name or email.', 'nemtly-booking' ),
                'type'        => 'string',
                'default'     => '',
            ],
            'date_from'     => [
                'description' => __( 'Filter bookings from this date.', 'nemtly-booking' ),
                'type'        => 'string',
                'format'      => 'date',
                'default'     => '',
            ],
            'date_to'       => [
                'description' => __( 'Filter bookings to this date.', 'nemtly-booking' ),
                'type'        => 'string',
                'format'      => 'date',
                'default'     => '',
            ],
            'orderby'       => [
                'description'       => __( 'Sort bookings by column.', 'nemtly-booking' ),
                'type'              => 'string',
                'default'           => 'created_at',
                'enum'              => [ 'id', 'created_at', 'updated_at', 'booking_date', 'attendee_name' ],
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'order'         => [
                'description'       => __( 'Order sort ascending or descending.', 'nemtly-booking' ),
                'type'              => 'string',
                'default'           => 'DESC',
                'enum'              => [ 'ASC', 'DESC' ],
                'sanitize_callback' => function ( $value ) {
                    return strtoupper( sanitize_text_field( $value ) );
                },
                'validate_callback' => 'rest_validate_request_arg',
            ],
        ];
    }

    /**
     * Issue a text CAPTCHA question.
     *
     * The answer is kept server-side in a transient, valid for ten minutes and
     * for one booking request; the client only ever receives the question.
     *
     * @since PBOOKING_SINCE
     *
     * @return WP_REST_Response|WP_Error The challenge id and question.
     */
    public function get_captcha_challenge() {
        if ( 'text' !== $this->settings_service->get_setting( 'captcha_type', 'disabled' ) ) {
            return new WP_Error(
                'captcha_not_text',
                __( 'The text CAPTCHA is not enabled.', 'nemtly-booking' ),
                [ 'status' => 404 ]
            );
        }

        $a  = wp_rand( 2, 9 );
        $b  = wp_rand( 2, 9 );
        $id = wp_generate_uuid4();

        set_transient( self::CAPTCHA_TRANSIENT_PREFIX . $id, $a + $b, 10 * MINUTE_IN_SECONDS );

        return rest_ensure_response(
            [
                'id'       => $id,
                'question' => sprintf(
                    /* translators: 1, 2: numbers between 2 and 9 */
                    __( 'What is %1$d + %2$d?', 'nemtly-booking' ),
                    $a,
                    $b
                ),
            ]
        );
    }

    /**
     * Validate CAPTCHA token for public booking submissions.
     *
     * Checks the plugin's CAPTCHA setting and validates the token accordingly.
     * Skips validation when CAPTCHA is disabled.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $booking_data The booking request data.
     *
     * @return true|WP_Error True on valid CAPTCHA, WP_Error on failure.
     */
    private function validate_captcha( $booking_data ) {
        $captcha_type = $this->settings_service->get_setting( 'captcha_type', 'disabled' );

        if ( 'disabled' === $captcha_type ) {
            return true;
        }

        $token = isset( $booking_data['captcha_token'] ) ? sanitize_text_field( $booking_data['captcha_token'] ) : '';

        if ( empty( $token ) ) {
            return new WP_Error(
                'captcha_required',
                __( 'CAPTCHA verification is required.', 'nemtly-booking' ),
                [ 'status' => 400 ]
            );
        }

        if ( 'text' === $captcha_type ) {
            // The token is "<challenge id>:<answer>" for a question issued by
            // get_captcha_challenge(). Each challenge is spent on its first use,
            // right or wrong, so answers can't be guessed or replayed.
            $parts    = explode( ':', $token, 2 );
            $key      = self::CAPTCHA_TRANSIENT_PREFIX . sanitize_key( $parts[0] );
            $expected = get_transient( $key );
            delete_transient( $key );

            if ( false === $expected || ! isset( $parts[1] ) || ! is_numeric( $parts[1] ) || (int) $parts[1] !== (int) $expected ) {
                return new WP_Error(
                    'captcha_failed',
                    __( 'Incorrect CAPTCHA answer. Please try again.', 'nemtly-booking' ),
                    [ 'status' => 400 ]
                );
            }

            return true;
        }

        if ( 'turnstile' === $captcha_type ) {
            $secret_key = $this->settings_service->get_setting( 'turnstile_secret_key', '' );

            if ( empty( $secret_key ) ) {
                return new WP_Error(
                    'captcha_misconfigured',
                    __( 'CAPTCHA is not configured. Please contact the site owner.', 'nemtly-booking' ),
                    [ 'status' => 400 ]
                );
            }

            $verify_response = wp_remote_post(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                [
                    'body' => [
                        'secret'   => $secret_key,
                        'response' => $token,
                        'remoteip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
                    ],
                ]
            );

            if ( is_wp_error( $verify_response ) ) {
                return new WP_Error(
                    'captcha_verification_failed',
                    __( 'CAPTCHA verification failed. Please try again.', 'nemtly-booking' ),
                    [ 'status' => 400 ]
                );
            }

            $body   = wp_remote_retrieve_body( $verify_response );
            $result = json_decode( $body, true );

            if ( empty( $result['success'] ) ) {
                return new WP_Error(
                    'captcha_failed',
                    __( 'CAPTCHA verification failed. Please try again.', 'nemtly-booking' ),
                    [ 'status' => 400 ]
                );
            }

            return true;
        }

        return true;
    }

    /**
     * Check that the caller holds a valid attendee session and cancellation nonce.
     *
     * Ownership of the specific booking is enforced by the cancellation service.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full request data.
     *
     * @return true|WP_Error
     */
    public function cancel_own_booking_permissions_check( $request ) {
        $session = $this->container->get( 'attendee_session_service' );
        if ( ! $session->get_current_email() ) {
            return new WP_Error( 'rest_forbidden', __( 'Please log in to manage your booking.', 'nemtly-booking' ), [ 'status' => 403 ] );
        }
        if ( ! wp_verify_nonce( (string) $request['nonce'], 'nemtly_cancel_booking_' . (int) $request['id'] ) ) {
            return new WP_Error( 'rest_forbidden', __( 'Security check failed.', 'nemtly-booking' ), [ 'status' => 403 ] );
        }
        return true;
    }

    /**
     * Cancel a booking on behalf of the attendee who owns it.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full request data.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function cancel_own_booking( $request ) {
        $session      = $this->container->get( 'attendee_session_service' );
        $cancellation = $this->container->get( 'attendee_cancellation_service' );
        try {
            $booking = $cancellation->cancel( (int) $request['id'], (string) $session->get_current_email() );
        } catch ( \NemtlyBooking\Exceptions\Nemtly_Booking_Exception $e ) {
            return new WP_Error( 'nemtly_' . $e->get_error_code(), $e->getMessage(), [ 'status' => $e->get_http_status() ] );
        } catch ( \Exception $e ) {
            return new WP_Error( 'nemtly_cancel_failed', $e->getMessage(), [ 'status' => 500 ] );
        }

        return rest_ensure_response(
            [
                'id'             => $booking->get_id(),
                'booking_status' => $booking->get_booking_status(),
            ]
        );
    }

    /**
     * Check that the caller holds a valid attendee session and reschedule nonce.
     *
     * Ownership of the specific booking is enforced by the reschedule service.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full request data.
     *
     * @return true|WP_Error
     */
    public function reschedule_own_booking_permissions_check( $request ) {
        $session = $this->container->get( 'attendee_session_service' );
        if ( ! $session->get_current_email() ) {
            return new WP_Error( 'rest_forbidden', __( 'Please log in to manage your booking.', 'nemtly-booking' ), [ 'status' => 403 ] );
        }
        if ( ! wp_verify_nonce( (string) $request['nonce'], 'nemtly_reschedule_booking_' . (int) $request['id'] ) ) {
            return new WP_Error( 'rest_forbidden', __( 'Security check failed.', 'nemtly-booking' ), [ 'status' => 403 ] );
        }
        return true;
    }

    /**
     * Move a booking to a new date/time on behalf of the attendee who owns it.
     *
     * @since PBOOKING_SINCE
     *
     * @param WP_REST_Request $request Full request data.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function reschedule_own_booking( $request ) {
        $session    = $this->container->get( 'attendee_session_service' );
        $reschedule = $this->container->get( 'attendee_reschedule_service' );
        $start      = $request['booking_start'];
        try {
            $booking = $reschedule->reschedule(
                (int) $request['id'],
                (string) $session->get_current_email(),
                sanitize_text_field( (string) $request['booking_date'] ),
                ! empty( $start ) ? sanitize_text_field( (string) $start ) : null
            );
        } catch ( \NemtlyBooking\Exceptions\Nemtly_Booking_Exception $e ) {
            return new WP_Error( 'nemtly_' . $e->get_error_code(), $e->getMessage(), [ 'status' => $e->get_http_status() ] );
        } catch ( \Exception $e ) {
            return new WP_Error( 'nemtly_reschedule_failed', $e->getMessage(), [ 'status' => 500 ] );
        }

        return rest_ensure_response(
            [
                'id'            => $booking->get_id(),
                'booking_date'  => $booking->get_booking_date(),
                'booking_start' => $booking->get_booking_start(),
            ]
        );
    }
}
