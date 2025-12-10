import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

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

    // Load event details and check availability
    useEffect(() => {
        if (eventId) {
            loadEventDetails();
        }
    }, [eventId]);

    const loadEventDetails = async () => {
        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/events/${eventId}`,
            });

            if (response.success) {
                setEvent(response.result);
                await checkAvailability();
            }
        } catch (error) {
            console.error('Failed to load event details:', error);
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
            console.error('Failed to check availability:', error);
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
            const response = await apiFetch({
                path: '/nemtly-booking/v1/bookings',
                method: 'POST',
                data: {
                    event_id: eventId,
                    ...formData
                }
            });

            if (response.success) {
                setIsSubmitted(true);
                if (onSuccess) {
                    onSuccess(response.result, response.message);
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
        } finally {
            setIsLoading(false);
        }
    };

    // Show success message after booking
    if (isSubmitted) {
        return (
            <div className={`nb-booking-form-success ${className}`}>
                <div className="nb-success-message">
                    <div className="nb-success-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <polyline points="20,6 9,17 4,12"></polyline>
                        </svg>
                    </div>
                    <h3>{__('Booking Confirmed!', 'nemtly-booking')}</h3>
                    <p>{__('Thank you for your booking. You will receive a confirmation email shortly.', 'nemtly-booking')}</p>
                </div>
            </div>
        );
    }

    // Show unavailable message if event is full
    if (availability && !availability.available) {
        return (
            <div className={`nb-booking-form-unavailable ${className}`}>
                <div className="nb-unavailable-message">
                    <h3>{__('Booking Unavailable', 'nemtly-booking')}</h3>
                    <p>{availability.message || __('This event is currently full.', 'nemtly-booking')}</p>
                </div>
            </div>
        );
    }

    return (
        <div className={`nb-booking-form ${className}`}>
            {/* Event Summary Card */}
            {event && (
                <div className="nb-bg-white nb-rounded-xl nb-shadow-sm nb-border nb-border-slate-200 nb-p-6 nb-mb-6">
                    <div className="nb-flex nb-items-start nb-gap-4">
                        {/* Event Icon */}
                        <div className="nb-w-12 nb-h-12 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center nb-flex-shrink-0">
                            <svg className="nb-w-6 nb-h-6 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        
                        {/* Event Details */}
                        <div className="nb-flex-1 nb-min-w-0">
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900 nb-mb-2">
                                {event.title.rendered}
                            </h3>
                            <div className="nb-space-y-1">
                                <div className="nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-slate-600">
                                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <span>{event.event_date}</span>
                                </div>
                                <div className="nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-slate-600">
                                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span>{event.event_time}</span>
                                </div>
                                {event.location && (
                                    <div className="nb-flex nb-items-center nb-gap-2 nb-text-sm nb-text-slate-600">
                                        <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <span>{event.location}</span>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Booking Form */}
            <div className="nb-bg-white nb-rounded-xl nb-shadow-sm nb-border nb-border-slate-200 nb-p-6">
                <div className="nb-mb-6">
                    <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900 nb-mb-2">
                        {__('Book Your Spot', 'nemtly-booking')}
                    </h3>
                    <p className="nb-text-sm nb-text-slate-600">
                        {__('Please provide your details to complete your booking.', 'nemtly-booking')}
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="nb-space-y-6" noValidate>
                    {/* Attendee Name Field */}
                    <div>
                        <label htmlFor="attendee_name" className="nb-block nb-text-sm nb-font-medium nb-text-slate-700 nb-mb-2">
                            {__('Full Name', 'nemtly-booking')} 
                            <span className="nb-text-red-500">*</span>
                        </label>
                        <div className="nb-relative">
                            <div className="nb-absolute nb-inset-y-0 nb-left-0 nb-pl-3 nb-flex nb-items-center nb-pointer-events-none">
                                <svg className="nb-w-5 nb-h-5 nb-text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </div>
                            <input
                                type="text"
                                id="attendee_name"
                                name="attendee_name"
                                value={formData.attendee_name}
                                onChange={handleInputChange}
                                className={`nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-3 nb-border nb-rounded-lg nb-text-sm nb-transition-colors nb-duration-200 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-border-slate-500 disabled:nb-bg-slate-50 disabled:nb-cursor-not-allowed ${errors.attendee_name ? 'nb-border-red-300 nb-bg-red-50 focus:nb-ring-red-500 focus:nb-border-red-500' : 'nb-border-slate-300 focus:nb-border-slate-500'}`}
                                placeholder={__('Enter your full name', 'nemtly-booking')}
                                required
                                disabled={isLoading}
                            />
                        </div>
                        {errors.attendee_name && (
                            <p className="nb-mt-1 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1">
                                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {errors.attendee_name}
                            </p>
                        )}
                    </div>

                    {/* Attendee Email Field */}
                    <div>
                        <label htmlFor="attendee_email" className="nb-block nb-text-sm nb-font-medium nb-text-slate-700 nb-mb-2">
                            {__('Email Address', 'nemtly-booking')} 
                            <span className="nb-text-red-500">*</span>
                        </label>
                        <div className="nb-relative">
                            <div className="nb-absolute nb-inset-y-0 nb-left-0 nb-pl-3 nb-flex nb-items-center nb-pointer-events-none">
                                <svg className="nb-w-5 nb-h-5 nb-text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <input
                                type="email"
                                id="attendee_email"
                                name="attendee_email"
                                value={formData.attendee_email}
                                onChange={handleInputChange}
                                className={`nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-3 nb-border nb-rounded-lg nb-text-sm nb-transition-colors nb-duration-200 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-border-slate-500 disabled:nb-bg-slate-50 disabled:nb-cursor-not-allowed ${errors.attendee_email ? 'nb-border-red-300 nb-bg-red-50 focus:nb-ring-red-500 focus:nb-border-red-500' : 'nb-border-slate-300 focus:nb-border-slate-500'}`}
                                placeholder={__('Enter your email address', 'nemtly-booking')}
                                required
                                disabled={isLoading}
                            />
                        </div>
                        {errors.attendee_email && (
                            <p className="nb-mt-1 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1">
                                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {errors.attendee_email}
                            </p>
                        )}
                    </div>

                    {/* Attendee Phone Field (Optional) */}
                    <div>
                        <label htmlFor="attendee_phone" className="nb-block nb-text-sm nb-font-medium nb-text-slate-700 nb-mb-2">
                            {__('Phone Number', 'nemtly-booking')}
                            <span className="nb-text-slate-500 nb-text-xs">{__(' (optional)', 'nemtly-booking')}</span>
                        </label>
                        <div className="nb-relative">
                            <div className="nb-absolute nb-inset-y-0 nb-left-0 nb-pl-3 nb-flex nb-items-center nb-pointer-events-none">
                                <svg className="nb-w-5 nb-h-5 nb-text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                </svg>
                            </div>
                            <input
                                type="tel"
                                id="attendee_phone"
                                name="attendee_phone"
                                value={formData.attendee_phone}
                                onChange={handleInputChange}
                                className={`nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-3 nb-border nb-rounded-lg nb-text-sm nb-transition-colors nb-duration-200 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-border-slate-500 disabled:nb-bg-slate-50 disabled:nb-cursor-not-allowed ${errors.attendee_phone ? 'nb-border-red-300 nb-bg-red-50 focus:nb-ring-red-500 focus:nb-border-red-500' : 'nb-border-slate-300 focus:nb-border-slate-500'}`}
                                placeholder={__('Enter your phone number', 'nemtly-booking')}
                                disabled={isLoading}
                            />
                        </div>
                        {errors.attendee_phone && (
                            <p className="nb-mt-1 nb-text-sm nb-text-red-600 nb-flex nb-items-center nb-gap-1">
                                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {errors.customer_phone}
                            </p>
                        )}
                    </div>

                    {/* Submit Error */}
                    {errors.submit && (
                        <div className="nb-bg-red-50 nb-border nb-border-red-200 nb-rounded-lg nb-p-4">
                            <div className="nb-flex">
                                <div className="nb-flex-shrink-0">
                                    <svg className="nb-w-5 nb-h-5 nb-text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div className="nb-ml-3">
                                    <p className="nb-text-sm nb-text-red-800">{errors.submit}</p>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Submit Button */}
                    <div className="nb-pt-2">
                        <button
                            type="submit"
                            className="nb-w-full nb-inline-flex nb-items-center nb-justify-center nb-gap-2 nb-px-6 nb-py-3 nb-bg-slate-600 nb-text-white nb-font-medium nb-rounded-lg nb-text-sm hover:nb-bg-slate-700 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 disabled:nb-opacity-50 disabled:nb-cursor-not-allowed nb-transition-all nb-duration-200 nb-shadow-sm hover:nb-shadow-md"
                            disabled={isLoading}
                        >
                            {isLoading ? (
                                <>
                                    <svg className="nb-animate-spin nb-w-4 nb-h-4" fill="none" viewBox="0 0 24 24">
                                        <circle className="nb-opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                                        <path className="nb-opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    {__('Booking...', 'nemtly-booking')}
                                </>
                            ) : (
                                <>
                                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    {__('Book Now', 'nemtly-booking')}
                                </>
                            )}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
};

export default BookingForm;