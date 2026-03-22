import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { loadStripe } from '@stripe/stripe-js';
import { Elements, PaymentElement, useStripe, useElements } from '@stripe/react-stripe-js';

/**
 * Payment Form Component
 *
 * Renders the Stripe Payment Element and handles payment submission
 */
const PaymentForm = ({ onSuccess, onError, bookingId }) => {
    const stripe = useStripe();
    const elements = useElements();
    const [isProcessing, setIsProcessing] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');

    const handleSubmit = async (event) => {
        event.preventDefault();

        if (!stripe || !elements) {
            return;
        }

        setIsProcessing(true);
        setErrorMessage('');

        try {
            const { error } = await stripe.confirmPayment({
                elements,
                confirmParams: {
                    return_url: window.location.href, // This will be handled by the backend webhook mostly, but Stripe redirects here
                },
                redirect: 'if_required',
            });

            if (error) {
                setErrorMessage(error.message);
                if (onError) onError(error.message);
            } else {
                // Payment successful
                onSuccess();
            }
        } catch (e) {
            setErrorMessage(e.message);
            if (onError) onError(e.message);
        } finally {
            setIsProcessing(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="nb-space-y-6">
            <h3 className="nb-text-lg nb-font-medium nb-text-gray-900 nb-mb-4">
                {__('Payment Details', 'nemtly-booking')}
            </h3>

            <div className="nb-bg-gray-50 nb-p-4 nb-rounded-lg nb-border nb-border-gray-200">
                <PaymentElement />
            </div>

            {errorMessage && (
                <div className="nb-bg-red-50 nb-border nb-border-red-100 nb-rounded-lg nb-p-4">
                    <p className="nb-text-sm nb-text-red-700">{errorMessage}</p>
                </div>
            )}

            <button
                type="submit"
                disabled={!stripe || isProcessing}
                className="nb-w-full nb-flex nb-justify-center nb-py-3 nb-px-4 nb-border nb-border-transparent nb-rounded-md nb-shadow-sm nb-text-sm nb-font-medium nb-text-white nb-bg-indigo-600 hover:nb-bg-indigo-700 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-2 focus:nb-ring-indigo-500 disabled:nb-opacity-50 disabled:nb-cursor-not-allowed"
            >
                {isProcessing ? (
                    <>
                        <svg className="nb-animate-spin -nb-ml-1 nb-mr-3 nb-h-5 nb-w-5 nb-text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle className="nb-opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                            <path className="nb-opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        {__('Processing Payment...', 'nemtly-booking')}
                    </>
                ) : (
                    __('Pay Now', 'nemtly-booking')
                )}
            </button>
        </form>
    );
};

/**
 * Booking Form Component
 *
 * Renders a form for users to book events with validation and submission handling
 */
const BookingForm = ({ eventId, onSuccess, onError, className = '' }) => {
    const [formData, setFormData] = useState({
        attendee_name: '',
        attendee_email: '',
        attendee_phone: '',
        booking_meta: {}
    });

    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(false);
    const [isSubmitted, setIsSubmitted] = useState(false);
    const [event, setEvent] = useState(null);
    const [availability, setAvailability] = useState(null);

    // Payment state
    const [clientSecret, setClientSecret] = useState('');
    const [stripePromise, setStripePromise] = useState(null);
    const [bookingId, setBookingId] = useState(null);
    const [requiresPayment, setRequiresPayment] = useState(false);
    const [paymentMethods, setPaymentMethods] = useState(null);
    const [paymentMethod, setPaymentMethod] = useState('stripe');
    const [successVariant, setSuccessVariant] = useState(null);
    const [manualInstructions, setManualInstructions] = useState('');

    // Load event details and check availability
    useEffect(() => {
        if (eventId) {
            loadEventDetails();
        }
    }, [eventId]);

    const loadPaymentMethods = async () => {
        try {
            const response = await apiFetch({ path: '/nemtly-booking/v1/payment-methods' });
            if (response.success && response.data) {
                setPaymentMethods(response.data);
            }
        } catch (err) {
            setPaymentMethods({ accept_stripe: true, accept_manual_payment: false });
        }
    };

    const loadEventDetails = async () => {
        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/events/${eventId}`,
            });

            if (response.success) {
                setEvent(response.result);
                await checkAvailability();
                const ev = response.result;
                if (ev && (ev.price || 0) > 0) {
                    await loadPaymentMethods();
                }
            }
        } catch (error) {
            if (onError) {
                onError(__('Failed to load event details', 'nemtly-booking'));
            }
        }
    };

    const checkAvailability = async () => {
        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/events/${eventId}/availability`,
            });

            if (response.success) {
                setAvailability(response.result);
            }
        } catch (error) {
        }
    };

    const handleInputChange = (e) => {
        const { name, value } = e.target;
        setFormData(prev => ({
            ...prev,
            [name]: value
        }));

        // Clear field error when user starts typing
        if (errors[name]) {
            setErrors(prev => ({
                ...prev,
                [name]: ''
            }));
        }
    };

    const validateForm = () => {
        const newErrors = {};

        // Required field validation
        if (!formData.attendee_name.trim()) {
            newErrors.attendee_name = __('Full name is required', 'nemtly-booking');
        }

        if (!formData.attendee_email.trim()) {
            newErrors.attendee_email = __('Email address is required', 'nemtly-booking');
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.attendee_email)) {
            newErrors.attendee_email = __('Please enter a valid email address', 'nemtly-booking');
        }

        // Phone validation (if provided)
        if (formData.attendee_phone && !/^[\+]?[1-9][\d]{0,15}$/.test(formData.attendee_phone.replace(/[\s\-\(\)]/g, ''))) {
            newErrors.attendee_phone = __('Please enter a valid phone number', 'nemtly-booking');
        }

        setErrors(newErrors);
        return Object.keys(newErrors).length === 0;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();

        if (!validateForm()) {
            return;
        }

        setIsLoading(true);
        setErrors({});

        try {
            const payload = {
                event_id: eventId,
                ...formData
            };
            if (event && (event.price || 0) > 0 && paymentMethods) {
                const canStripe = paymentMethods.accept_stripe !== false;
                const canManual = paymentMethods.accept_manual_payment === true;
                if (canStripe && canManual) {
                    payload.payment_method = paymentMethod;
                } else if (canManual) {
                    payload.payment_method = 'manual';
                } else {
                    payload.payment_method = 'stripe';
                }
            }

            const response = await apiFetch({
                path: '/nemtly-booking/v1/bookings',
                method: 'POST',
                data: payload
            });

            if (response.success) {
                const result = response.data || response.result;

                if (result.requires_payment && result.client_secret && result.stripe_pk) {
                    setStripePromise(loadStripe(result.stripe_pk));
                    setClientSecret(result.client_secret);
                    setBookingId(result.id);
                    setRequiresPayment(true);
                    setIsLoading(false);
                } else if (result.payment_method === 'manual') {
                    setManualInstructions(result.manual_instructions || '');
                    setSuccessVariant('manual');
                    setIsSubmitted(true);
                    if (onSuccess) {
                        onSuccess(result, response.message);
                    }
                } else if (result.payment_pending) {
                    setSuccessVariant('payment_pending');
                    setIsSubmitted(true);
                    if (onSuccess) {
                        onSuccess(result, result.message || response.message);
                    }
                } else {
                    setIsSubmitted(true);
                    if (onSuccess) {
                        onSuccess(result, response.message);
                    }
                }
            } else {
                throw new Error(response.message || __('Booking failed', 'nemtly-booking'));
            }
        } catch (error) {
            const errorMessage = error.message || __('Something went wrong. Please try again.', 'nemtly-booking');
            setErrors({ submit: errorMessage });
            if (onError) {
                onError(errorMessage);
            }
            setIsLoading(false);
        }
    };

    const handlePaymentSuccess = () => {
        setIsSubmitted(true);
        if (onSuccess) {
            onSuccess({ id: bookingId }, __('Payment successful! Booking confirmed.', 'nemtly-booking'));
        }
    };

    // Show success message after booking
    if (isSubmitted) {
        const isManual = successVariant === 'manual';
        const isPaymentPending = successVariant === 'payment_pending';
        return (
            <div className={`nb-booking-form-success nb-bg-green-50 nb-rounded-xl nb-p-8 nb-text-center ${className}`}>
                <div className="nb-mx-auto nb-flex nb-items-center nb-justify-center nb-h-16 nb-w-16 nb-rounded-full nb-bg-green-100 nb-mb-6">
                    <svg className="nb-h-8 nb-w-8 nb-text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h3 className="nb-text-2xl nb-font-bold nb-text-gray-900 nb-mb-2">
                    {isManual
                        ? __('Booking Received!', 'nemtly-booking')
                        : isPaymentPending
                            ? __('Booking Saved', 'nemtly-booking')
                            : __('Booking Confirmed!', 'nemtly-booking')}
                </h3>
                {isManual && (
                    <>
                        <p className="nb-text-gray-600">
                            {__('Please complete payment as instructed below. We will confirm your booking once payment is received.', 'nemtly-booking')}
                        </p>
                        {manualInstructions && (
                            <div className="nb-mt-4 nb-p-4 nb-bg-white nb-rounded-lg nb-text-left nb-text-sm nb-text-gray-700 nb-whitespace-pre-wrap">
                                {manualInstructions}
                            </div>
                        )}
                    </>
                )}
                {isPaymentPending && (
                    <p className="nb-text-gray-600">
                        {__('Your booking is saved. We will contact you to complete payment.', 'nemtly-booking')}
                    </p>
                )}
                {!isManual && !isPaymentPending && (
                    <p className="nb-text-gray-600">
                        {__('Thank you for your booking. You will receive a confirmation email shortly.', 'nemtly-booking')}
                    </p>
                )}
            </div>
        );
    }

    // Show unavailable message if event is full (API returns is_available)
    if (availability && availability.is_available === false) {
        return (
            <div className={`nb-booking-form-unavailable nb-bg-yellow-50 nb-rounded-xl nb-p-8 nb-text-center ${className}`}>
                <div className="nb-mx-auto nb-flex nb-items-center nb-justify-center nb-h-16 nb-w-16 nb-rounded-full nb-bg-yellow-100 nb-mb-6">
                    <svg className="nb-h-8 nb-w-8 nb-text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <h3 className="nb-text-xl nb-font-bold nb-text-gray-900 nb-mb-2">
                    {__('Booking Unavailable', 'nemtly-booking')}
                </h3>
                <p className="nb-text-gray-600">
                    {availability.message || __('This event is currently full.', 'nemtly-booking')}
                </p>
            </div>
        );
    }

    // Show Payment Form if required
    if (requiresPayment && clientSecret && stripePromise) {
        return (
            <div className={`nb-booking-form ${className}`}>
                {/* Event Summary Card - simplified for payment step */}
                {event && (
                    <div className="nb-bg-slate-50 nb-rounded-xl nb-p-6 nb-mb-8 nb-border nb-border-slate-100">
                        <h3 className="nb-text-lg nb-font-semibold nb-text-gray-900 nb-mb-1">
                            {event.title?.rendered || event.title || `Event #${event.id ?? eventId ?? ''}`}
                        </h3>
                        {event.price > 0 && (
                            <div className="nb-text-indigo-600 nb-font-medium">
                                {__('Total to pay:', 'nemtly-booking')} {event.currency} {event.price}
                            </div>
                        )}
                    </div>
                )}

                <Elements stripe={stripePromise} options={{ clientSecret }}>
                    <PaymentForm
                        onSuccess={handlePaymentSuccess}
                        onError={(msg) => setErrors({ submit: msg })}
                        bookingId={bookingId}
                    />
                </Elements>
            </div>
        );
    }

    return (
        <div className={`nb-booking-form ${className}`}>
            {/* Event Summary Card - Only show if not inside modal/custom container that already shows it */}
            {event && !className.includes('nb-p-0') && (
                <div className="nb-bg-slate-50 nb-rounded-xl nb-p-6 nb-mb-8 nb-border nb-border-slate-100">
                    <div className="nb-flex nb-items-start nb-gap-4">
                        <div className="nb-w-12 nb-h-12 nb-bg-white nb-rounded-xl nb-shadow-sm nb-flex nb-items-center nb-justify-center nb-flex-shrink-0 nb-text-indigo-600">
                            <svg className="nb-w-6 nb-h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>

                        <div className="nb-flex-1 nb-min-w-0">
                            <h3 className="nb-text-lg nb-font-semibold nb-text-gray-900 nb-mb-2">
                                {event.title?.rendered || event.title || `Event #${event.id ?? eventId ?? ''}`}
                            </h3>
                            <div className="nb-grid nb-grid-cols-1 sm:nb-grid-cols-2 nb-gap-y-2 nb-gap-x-4">
                                <div className="nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-gray-600">
                                    <svg className="nb-w-4 nb-h-4 nb-text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <span>{event.event_date}</span>
                                </div>
                                <div className="nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-gray-600">
                                    <svg className="nb-w-4 nb-h-4 nb-text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span>{event.event_time}</span>
                                </div>
                                {event.location && (
                                    <div className="nb-col-span-1 sm:nb-col-span-2 nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-gray-600">
                                        <svg className="nb-w-4 nb-h-4 nb-text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <span>{event.location}</span>
                                    </div>
                                )}
                                {event.price > 0 && (
                                    <div className="nb-col-span-1 sm:nb-col-span-2 nb-flex nb-items-center nb-gap-2 nb-text-sm nb-font-medium nb-text-indigo-600">
                                        <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span>{event.currency} {event.price}</span>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            <form onSubmit={handleSubmit} className="nb-space-y-6" noValidate>
                {/* Attendee Name Field */}
                <div>
                    <label htmlFor="attendee_name" className="nb-block nb-text-sm nb-font-medium nb-text-gray-700 nb-mb-2">
                        {__('Full Name', 'nemtly-booking')}
                        <span className="nb-text-red-500 nb-ml-1">*</span>
                    </label>
                    <div className="nb-relative">
                        <input
                            type="text"
                            id="attendee_name"
                            name="attendee_name"
                            value={formData.attendee_name}
                            onChange={handleInputChange}
                            className={`nb-block nb-w-full nb-px-4 nb-py-3 nb-bg-gray-50 nb-border nb-rounded-lg nb-text-sm nb-transition-all nb-duration-200 focus:nb-bg-white focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-0 disabled:nb-bg-gray-100 disabled:nb-text-gray-500 ${errors.attendee_name
                                ? 'nb-border-red-300 focus:nb-border-red-500 focus:nb-ring-red-100'
                                : 'nb-border-gray-200 focus:nb-border-indigo-500 focus:nb-ring-indigo-100 hover:nb-border-gray-300'
                                }`}
                            placeholder={__('Enter your full name', 'nemtly-booking')}
                            required
                            disabled={isLoading}
                        />
                    </div>
                    {errors.attendee_name && (
                        <p className="nb-mt-2 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1.5">
                            <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            {errors.attendee_name}
                        </p>
                    )}
                </div>

                {/* Attendee Email Field */}
                <div>
                    <label htmlFor="attendee_email" className="nb-block nb-text-sm nb-font-medium nb-text-gray-700 nb-mb-2">
                        {__('Email Address', 'nemtly-booking')}
                        <span className="nb-text-red-500 nb-ml-1">*</span>
                    </label>
                    <div className="nb-relative">
                        <input
                            type="email"
                            id="attendee_email"
                            name="attendee_email"
                            value={formData.attendee_email}
                            onChange={handleInputChange}
                            className={`nb-block nb-w-full nb-px-4 nb-py-3 nb-bg-gray-50 nb-border nb-rounded-lg nb-text-sm nb-transition-all nb-duration-200 focus:nb-bg-white focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-0 disabled:nb-bg-gray-100 disabled:nb-text-gray-500 ${errors.attendee_email
                                ? 'nb-border-red-300 focus:nb-border-red-500 focus:nb-ring-red-100'
                                : 'nb-border-gray-200 focus:nb-border-indigo-500 focus:nb-ring-indigo-100 hover:nb-border-gray-300'
                                }`}
                            placeholder={__('name@example.com', 'nemtly-booking')}
                            required
                            disabled={isLoading}
                        />
                    </div>
                    {errors.attendee_email && (
                        <p className="nb-mt-2 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1.5">
                            <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            {errors.attendee_email}
                        </p>
                    )}
                </div>

                {/* Attendee Phone Field (Optional) */}
                <div>
                    <label htmlFor="attendee_phone" className="nb-block nb-text-sm nb-font-medium nb-text-gray-700 nb-mb-2">
                        {__('Phone Number', 'nemtly-booking')}
                        <span className="nb-text-gray-400 nb-font-normal nb-text-xs nb-ml-2">{__('(Optional)', 'nemtly-booking')}</span>
                    </label>
                    <div className="nb-relative">
                        <input
                            type="tel"
                            id="attendee_phone"
                            name="attendee_phone"
                            value={formData.attendee_phone}
                            onChange={handleInputChange}
                            className={`nb-block nb-w-full nb-px-4 nb-py-3 nb-bg-gray-50 nb-border nb-rounded-lg nb-text-sm nb-transition-all nb-duration-200 focus:nb-bg-white focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-0 disabled:nb-bg-gray-100 disabled:nb-text-gray-500 ${errors.attendee_phone
                                ? 'nb-border-red-300 focus:nb-border-red-500 focus:nb-ring-red-100'
                                : 'nb-border-gray-200 focus:nb-border-indigo-500 focus:nb-ring-indigo-100 hover:nb-border-gray-300'
                                }`}
                            placeholder={__('+1 (555) 000-0000', 'nemtly-booking')}
                            disabled={isLoading}
                        />
                    </div>
                    {errors.attendee_phone && (
                        <p className="nb-mt-2 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1.5">
                            <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            {errors.attendee_phone}
                        </p>
                    )}
                </div>

                {/* Payment method (when both Stripe and manual are available) */}
                {event && (event.price || 0) > 0 && paymentMethods?.accept_stripe && paymentMethods?.accept_manual_payment && (
                    <div>
                        <label className="nb-block nb-text-sm nb-font-medium nb-text-gray-700 nb-mb-2">
                            {__('Payment method', 'nemtly-booking')}
                        </label>
                        <div className="nb-flex nb-gap-4 nb-flex-wrap">
                            <label className="nb-inline-flex nb-items-center nb-gap-2 nb-cursor-pointer">
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value="stripe"
                                    checked={paymentMethod === 'stripe'}
                                    onChange={() => setPaymentMethod('stripe')}
                                    className="nb-rounded-full nb-border-gray-300 nb-text-indigo-600 focus:nb-ring-indigo-500"
                                />
                                <span className="nb-text-sm nb-text-gray-700">{__('Pay by card', 'nemtly-booking')}</span>
                            </label>
                            <label className="nb-inline-flex nb-items-center nb-gap-2 nb-cursor-pointer">
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value="manual"
                                    checked={paymentMethod === 'manual'}
                                    onChange={() => setPaymentMethod('manual')}
                                    className="nb-rounded-full nb-border-gray-300 nb-text-indigo-600 focus:nb-ring-indigo-500"
                                />
                                <span className="nb-text-sm nb-text-gray-700">
                                    {paymentMethods.manual_payment_label || __('Bank transfer / Invoice', 'nemtly-booking')}
                                </span>
                            </label>
                        </div>
                    </div>
                )}

                {/* Submit Error */}
                {errors.submit && (
                    <div className="nb-bg-red-50 nb-border nb-border-red-100 nb-rounded-lg nb-p-4">
                        <div className="nb-flex">
                            <svg className="nb-h-5 nb-w-5 nb-text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <div className="nb-ml-3">
                                <h3 className="nb-text-sm nb-font-medium nb-text-red-800">{__('Booking Failed', 'nemtly-booking')}</h3>
                                <div className="nb-mt-1 nb-text-sm nb-text-red-700">
                                    <p>{errors.submit}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* Submit Button */}
                <div className="nb-pt-2">
                    <button
                        type="submit"
                        className="nb-w-full nb-flex nb-justify-center nb-py-3 nb-px-4 nb-border nb-border-transparent nb-rounded-md nb-shadow-sm nb-text-sm nb-font-medium nb-text-white nb-bg-indigo-600 hover:nb-bg-indigo-700 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-2 focus:nb-ring-indigo-500 disabled:nb-opacity-50 disabled:nb-cursor-not-allowed"
                        disabled={isLoading}
                    >

                        {isLoading ? (
                            <>
                                <svg className="nb-animate-spin -nb-ml-1 nb-mr-3 nb-h-5 nb-w-5 nb-text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle className="nb-opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                                    <path className="nb-opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                {__('Processing...', 'nemtly-booking')}
                            </>
                        ) : (
                            <>
                                {event && event.price > 0 ? __('Continue to Payment', 'nemtly-booking') : __('Confirm Booking', 'nemtly-booking')}
                                <svg className="nb-ml-2 nb-w-5 nb-h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </>
                        )}
                    </button>
                    <p className="nb-mt-4 nb-text-center nb-text-xs nb-text-gray-400">
                        {__('By booking, you agree to our terms and conditions.', 'nemtly-booking')}
                    </p>
                </div>
            </form>
        </div>
    );
};

export default BookingForm;