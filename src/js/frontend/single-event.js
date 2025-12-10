/**
 * Single Event Page JavaScript
 *
 * @package NemtlyBooking
 */

import React, { useState, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { __ } from '@wordpress/i18n';

// Import the booking form component
import BookingForm from '../components/BookingForm';

// Import styles
import '../../css/booking-form.css';

/**
 * Single Event Page Component
 */
const SingleEventPage = () => {
    const [eventData, setEventData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);

    useEffect(() => {
        // Get event data from the container element
        const container = document.getElementById('nb-booking-form-container');
        if (!container) {
            setError('Booking form container not found');
            setLoading(false);
            return;
        }

        const eventId = container.dataset.eventId;
        const eventTitle = container.dataset.eventTitle;
        const eventDate = container.dataset.eventDate;
        const eventTime = container.dataset.eventTime;
        const location = container.dataset.location;

        if (!eventId) {
            setError('Event ID not found');
            setLoading(false);
            return;
        }

        // Set event data
        setEventData({
            id: eventId,
            title: eventTitle,
            date: eventDate,
            time: eventTime,
            location: location
        });

        setLoading(false);
    }, []);

    if (loading) {
        return (
            <div className="nb-text-center nb-py-8 nb-text-gray-500">
                <div className="nb-animate-spin nb-rounded-full nb-h-8 nb-w-8 nb-border-b-2 nb-border-gray-900 nb-mx-auto"></div>
                <p className="nb-mt-2">{__('Loading booking form...', 'nemtly-booking')}</p>
            </div>
        );
    }

    if (error) {
        return (
            <div className="nb-text-center nb-py-8 nb-text-red-600">
                <p>{error}</p>
            </div>
        );
    }

    if (!eventData) {
        return (
            <div className="nb-text-center nb-py-8 nb-text-gray-500">
                <p>{__('Event data not available', 'nemtly-booking')}</p>
            </div>
        );
    }

    return (
        <BookingForm 
            eventId={eventData.id}
            eventTitle={eventData.title}
            eventDate={eventData.date}
            eventTime={eventData.time}
            location={eventData.location}
            isSingleEventPage={true}
        />
    );
};

/**
 * Initialize single event page functionality
 */
const initSingleEventPage = () => {
    const container = document.getElementById('nb-booking-form-container');
    
    if (container) {
        const root = createRoot(container);
        root.render(<SingleEventPage />);
    }
};

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSingleEventPage);
} else {
    initSingleEventPage();
}

// Export for potential external use
window.PulseBookingSingleEvent = {
    init: initSingleEventPage
}; 