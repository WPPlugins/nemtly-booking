/**
 * Frontend Events Display
 *
 * @package PulseBooking
 */

import React, { useState, useEffect } from 'react';
import ReactDOM from 'react-dom/client';
import { __ } from '@wordpress/i18n';

// Sanitize function - HTML is already sanitized server-side via wp_kses_post
// This is a pass-through that ensures we have a string value
const sanitize = (html) => {
    if (!html || typeof html !== 'string') return '';
    // HTML is already sanitized on the server, so we can trust it
    // Just return it as-is for rendering
    return html;
};

// Import styles
import '../../css/events-frontend.css';

/**
 * Filter Buttons Component
 */
import BookingModal from '../components/BookingModal';

/**
 * Filter Buttons Component
 * ... (unchanged)
 */
const FilterButtons = ({ activeFilter, onFilterChange }) => {
    // ... (unchanged)
    const filters = [
        {
            key: 'all',
            label: __('All Events', 'nemtly-booking'),
            description: __('All upcoming events (from today onward)', 'nemtly-booking'),
            icon: (
                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
            )
        },
        {
            key: 'today',
            label: __('Today', 'nemtly-booking'),
            description: __('Today only', 'nemtly-booking'),
            icon: (
                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            )
        },
        {
            key: 'this-week',
            label: __('This Week', 'nemtly-booking'),
            description: __('From today through end of week', 'nemtly-booking'),
            icon: (
                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
            )
        },
        {
            key: 'this-month',
            label: __('This Month', 'nemtly-booking'),
            description: __('From today through end of month', 'nemtly-booking'),
            icon: (
                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            )
        }
    ];

    const activeFilterData = filters.find(f => f.key === activeFilter);

    return (
        <div className="nb-mb-8">
            <div className="nb-flex nb-gap-3 nb-mb-3 nb-justify-center nb-flex-wrap">
                {filters.map((filter) => (
                    <button
                        key={filter.key}
                        className={`nb-inline-flex nb-items-center nb-gap-2 nb-px-4 nb-py-2.5 nb-rounded-lg nb-font-medium nb-text-sm nb-transition-all nb-duration-200 nb-shadow-sm hover:nb-shadow-md focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-offset-2 ${activeFilter === filter.key ? 'nb-bg-slate-600 nb-text-white nb-shadow-md' : 'nb-bg-white nb-text-slate-700 nb-border nb-border-slate-200 hover:nb-bg-slate-50 hover:nb-border-slate-300 focus:nb-ring-slate-500'}`}
                        onClick={() => onFilterChange(filter.key)}
                        data-filter={filter.key}
                    >
                        {filter.icon}
                        {filter.label}
                    </button>
                ))}
            </div>
            {/* Filter description message */}
            {activeFilterData && (
                <div className="nb-text-center nb-text-sm nb-text-gray-600">
                    <p>{activeFilterData.description}</p>
                </div>
            )}
        </div>
    );
};

/**
 * Events Display Component
 */
const EventsDisplay = ({
    containerId = 'nb-events-grid',
    paginationId = 'nb-events-pagination',
    limit = 12,
    showFilters = true,
    showPagination = true
}) => {
    const [events, setEvents] = useState([]);
    const [loading, setLoading] = useState(false);
    const [currentPage, setCurrentPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [activeFilter, setActiveFilter] = useState('all');

    // Modal state
    const [selectedEvent, setSelectedEvent] = useState(null);
    const [isModalOpen, setIsModalOpen] = useState(false);

    // Load events with current filter and page
    const loadEvents = async (filter = activeFilter, page = 1) => {
        setLoading(true);

        try {
            const response = await fetch(`/wp-json/nemtly-booking/v1/events/frontend`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': window.nemtlyEventsAjax.restNonce,
                },
                body: JSON.stringify({
                    filter,
                    page,
                    limit,
                }),
            });

            const data = await response.json();

            if (data.success) {
                setEvents(data.data.events);
                setTotalPages(data.data.pagination.total_pages);
                setCurrentPage(data.data.pagination.current_page);
            }
        } catch (error) {
        } finally {
            setLoading(false);
        }
    };

    // Handle filter change
    const handleFilterChange = (filter) => {
        setActiveFilter(filter);
        setCurrentPage(1);
        loadEvents(filter, 1);
    };

    // Handle page change
    const handlePageChange = (page) => {
        setCurrentPage(page);
        loadEvents(activeFilter, page);
    };

    // Handle view event
    const handleViewEvent = (eventId, eventSlug) => {
        // Use WordPress permalink structure with slug
        // This will work with the rewrite rules we set up for /events/{slug}/
        const currentUrl = window.location.origin;
        window.location.href = `${currentUrl}/events/${eventSlug}/`;
    };

    // Handle book event
    const handleBookEvent = (event) => {
        setSelectedEvent(event);
        setIsModalOpen(true);
    };

    // Close modal
    const handleCloseModal = () => {
        setIsModalOpen(false);
        setTimeout(() => setSelectedEvent(null), 300); // Clear after animation
    };

    // Initialize on mount
    useEffect(() => {
        loadEvents();
    }, []);

    // Render loading state
    if (loading) {
        return (
            <div className="nb-text-center nb-py-8 nb-text-gray-600">
                {__('Loading events...', 'nemtly-booking')}
            </div>
        );
    }

    // Render no events state
    if (events.length === 0) {
        return (
            <>
                {/* Filter Buttons */}
                {showFilters && (
                    <FilterButtons
                        activeFilter={activeFilter}
                        onFilterChange={handleFilterChange}
                    />
                )}
                <div className="nb-text-center nb-py-12 nb-text-gray-600">
                    <p>{__('No events found.', 'nemtly-booking')}</p>
                </div>
            </>
        );
    }

    return (
        <div className="nb-events-display">
            {/* Filter Buttons */}
            {showFilters && (
                <FilterButtons
                    activeFilter={activeFilter}
                    onFilterChange={handleFilterChange}
                />
            )}

            {/* Events Display using new layout */}
            <div>
                <div className="nb-mt-8">
                    <ul role="list" className="nb-divide-y nb-divide-gray-200 xl:nb-col-span-3" id={containerId}>
                        {events.map((event, index) => (
                            <li key={event.id} className="nb-flex nb-flex-col nb-gap-10 nb-py-12 first:nb-pt-0 last:nb-nb-0 sm:nb-flex-row">
                                <div className="nb-aspect-[4/5] nb-w-52 nb-flex-none nb-rounded-2xl nb-object-cover nb-outline nb-outline-1 nb--outline-offset-1 nb-outline-black/5">
                                    {event.image_url ? (
                                        <img
                                            src={event.image_url}
                                            alt={event.title}
                                            className="nb-aspect-[4/5] nb-w-52 nb-flex-none nb-rounded-2xl nb-object-cover nb-outline nb-outline-1 nb--outline-offset-1 nb-outline-black/5"
                                            loading="lazy"
                                        />
                                    ) : (
                                        <div className="nb-flex nb-flex-col nb-items-center nb-justify-center nb-h-full nb-bg-gradient-to-br nb-from-slate-50 nb-to-slate-100 nb-p-6">
                                            {/* Calendar Icon */}
                                            <div className="nb-w-12 nb-h-12 nb-bg-slate-600 nb-rounded-full nb-flex nb-items-center nb-justify-center nb-mb-4">
                                                <svg className="nb-w-6 nb-h-6 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                </svg>
                                            </div>

                                            {/* Event Date */}
                                            <time dateTime={event.date} className="nb-text-sm nb-font-medium nb-text-slate-600 nb-text-center nb-mb-2">
                                                {event.date && event.time ? `${event.date} at ${event.time}` : event.date || event.time}
                                            </time>

                                            {/* Event Title */}
                                            <h4 className="nb-text-sm nb-font-semibold nb-text-slate-800 nb-text-center nb-leading-tight">
                                                {event.title}
                                            </h4>

                                            {/* Decorative Elements */}
                                            <div className="nb-absolute nb-top-2 nb-right-2 nb-w-2 nb-h-2 nb-bg-slate-300 nb-rounded-full"></div>
                                            <div className="nb-absolute nb-bottom-2 nb-left-2 nb-w-1 nb-h-1 nb-bg-slate-200 nb-rounded-full"></div>
                                        </div>
                                    )}
                                </div>
                                <div className="nb-max-w-xl nb-flex-auto">
                                    <h3 className="nb-text-lg nb-leading-8 nb-font-semibold nb-tracking-tight nb-text-gray-900">
                                        {event.title}
                                    </h3>
                                    <p className="nb-text-base nb-leading-7 nb-text-gray-600">
                                        {event.date && event.time ? `${event.date} at ${event.time}` : event.date || event.time}
                                    </p>
                                    {event.location && (
                                        <p className="nb-text-base nb-leading-7 nb-text-gray-600">
                                            {event.location}
                                        </p>
                                    )}
                                    <div className="nb-mt-6 nb-text-base nb-leading-7 nb-text-gray-600">
                                        {event.description ?
                                            (event.description.length > 200 ?
                                                <div dangerouslySetInnerHTML={{ __html: sanitize(`${event.description.substring(0, 200)}...`) }} /> :
                                                <div dangerouslySetInnerHTML={{ __html: sanitize(event.description) }} />
                                            ) :
                                            <p>{__('No description available.', 'nemtly-booking')}</p>
                                        }
                                    </div>
                                    <ul role="list" className="nb-mt-6 nb-flex nb-gap-x-4">
                                        <li>
                                            <button
                                                className="nb-inline-flex nb-items-center nb-gap-2 nb-px-4 nb-py-2.5 nb-bg-slate-600 nb-text-white nb-rounded-lg nb-font-medium nb-text-sm hover:nb-bg-slate-700 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm hover:nb-shadow-md"
                                                onClick={() => handleViewEvent(event.id, event.slug)}
                                                data-event-id={event.id}
                                            >
                                                <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                                {__('View Event', 'nemtly-booking')}
                                            </button>
                                        </li>
                                        {event.is_bookable && (
                                            <li>
                                                <button
                                                    className="nb-inline-flex nb-items-center nb-gap-2 nb-px-4 nb-py-2.5 nb-bg-emerald-500 nb-text-white nb-rounded-lg nb-font-medium nb-text-sm hover:nb-bg-emerald-600 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-emerald-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm hover:nb-shadow-md"
                                                    onClick={() => handleBookEvent(event)}
                                                    data-event-id={event.id}
                                                >
                                                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                    </svg>
                                                    {__('Book Event', 'nemtly-booking')}
                                                </button>
                                            </li>
                                        )}
                                    </ul>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            {/* Pagination */}
            {showPagination && totalPages > 1 && (
                <Pagination
                    currentPage={currentPage}
                    totalPages={totalPages}
                    onPageChange={handlePageChange}
                />
            )}

            {/* Booking Modal */}
            <BookingModal
                isOpen={isModalOpen}
                onClose={handleCloseModal}
                event={selectedEvent}
            />
        </div>
    );
};

/**
 * Modern Pagination Component
 */
const Pagination = ({ currentPage, totalPages, onPageChange }) => {
    const pages = [];
    const maxVisible = 7;

    // Calculate visible page range with ellipsis
    let startPage = Math.max(1, currentPage - Math.floor(maxVisible / 2));
    let endPage = Math.min(totalPages, startPage + maxVisible - 1);

    if (endPage - startPage + 1 < maxVisible) {
        startPage = Math.max(1, endPage - maxVisible + 1);
    }

    // Generate page buttons with ellipsis
    for (let i = startPage; i <= endPage; i++) {
        pages.push(i);
    }

    return (
        <div className="nb-flex nb-items-center nb-justify-center nb-gap-1 nb-mt-12 nb-mb-8" id="nb-events-pagination">
            {/* Previous button */}
            {currentPage > 1 && (
                <button
                    className="nb-flex nb-items-center nb-gap-2 nb-px-4 nb-py-2.5 nb-rounded-lg nb-border nb-border-slate-200 nb-bg-white nb-text-slate-700 nb-font-medium hover:nb-bg-slate-50 hover:nb-border-slate-300 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm"
                    onClick={() => onPageChange(currentPage - 1)}
                    aria-label={__('Go to previous page', 'nemtly-booking')}
                >
                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 19l-7-7 7-7" />
                    </svg>
                    <span className="nb-hidden sm:nb-inline">{__('Previous', 'nemtly-booking')}</span>
                </button>
            )}

            {/* First page */}
            {startPage > 1 && (
                <>
                    <button
                        className="nb-px-3 nb-py-2.5 nb-rounded-lg nb-border nb-border-slate-200 nb-bg-white nb-text-slate-700 nb-font-medium hover:nb-bg-slate-50 hover:nb-border-slate-300 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm"
                        onClick={() => onPageChange(1)}
                    >
                        1
                    </button>
                    {startPage > 2 && (
                        <span className="nb-px-2 nb-py-2.5 nb-text-slate-400 nb-font-medium">...</span>
                    )}
                </>
            )}

            {/* Page numbers */}
            {pages.map(page => (
                <button
                    key={page}
                    className={`nb-px-3 nb-py-2.5 nb-rounded-lg nb-border nb-font-medium nb-transition-all nb-duration-200 nb-shadow-sm focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 ${page === currentPage
                            ? 'nb-bg-slate-600 nb-text-white nb-border-slate-600 nb-shadow-md'
                            : 'nb-border-slate-200 nb-bg-white nb-text-slate-700 hover:nb-bg-slate-50 hover:nb-border-slate-300'
                        }`}
                    onClick={() => onPageChange(page)}
                    aria-current={page === currentPage ? 'page' : undefined}
                >
                    {page}
                </button>
            ))}

            {/* Last page */}
            {endPage < totalPages && (
                <>
                    {endPage < totalPages - 1 && (
                        <span className="nb-px-2 nb-py-2.5 nb-text-slate-400 nb-font-medium">...</span>
                    )}
                    <button
                        className="nb-px-3 nb-py-2.5 nb-rounded-lg nb-border nb-border-slate-200 nb-bg-white nb-text-slate-700 nb-font-medium hover:nb-bg-slate-50 hover:nb-border-slate-300 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm"
                        onClick={() => onPageChange(totalPages)}
                    >
                        {totalPages}
                    </button>
                </>
            )}

            {/* Next button */}
            {currentPage < totalPages && (
                <button
                    className="nb-flex nb-items-center nb-gap-2 nb-px-4 nb-py-2.5 nb-rounded-lg nb-border nb-border-slate-200 nb-bg-white nb-text-slate-700 nb-font-medium hover:nb-bg-slate-50 hover:nb-border-slate-300 focus:nb-outline-none focus:nb-ring-2 focus:nb-ring-slate-500 focus:nb-ring-offset-2 nb-transition-all nb-duration-200 nb-shadow-sm"
                    onClick={() => onPageChange(currentPage + 1)}
                    aria-label={__('Go to next page', 'nemtly-booking')}
                >
                    <span className="nb-hidden sm:nb-inline">{__('Next', 'nemtly-booking')}</span>
                    <svg className="nb-w-4 nb-h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5l7 7-7 7" />
                    </svg>
                </button>
            )}

            {/* Page info */}
            <div className="nb-ml-6 nb-text-sm nb-text-slate-500 nb-hidden md:nb-block">
                {__('Page', 'nemtly-booking')} {currentPage} {__('of', 'nemtly-booking')} {totalPages}
            </div>
        </div>
    );
};

/**
 * Initialize Events Display
 */
const initEventsDisplay = () => {
    const containers = document.querySelectorAll('.nb-events-display');

    containers.forEach(container => {
        const limit = parseInt(container.dataset.limit) || 12;
        const showFilters = container.dataset.showFilters === 'true';
        const showPagination = container.dataset.showPagination === 'true';

        // Initialize React component
        const root = ReactDOM.createRoot(container);
        root.render(
            <EventsDisplay
                limit={limit}
                showFilters={showFilters}
                showPagination={showPagination}
            />
        );
    });
};

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initEventsDisplay);
} else {
    initEventsDisplay();
}

export default EventsDisplay;