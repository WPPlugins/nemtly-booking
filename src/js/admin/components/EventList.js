import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import {
    Card,
    CardBody,
    Notice,
    Spinner,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import EventListTable from './EventListTable';

const EventList = ({ onCreateNew, onEditEvent }) => {
    const [events, setEvents] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [notices, setNotices] = useState([]);

    // Pagination state
    const [currentPage, setCurrentPage] = useState(1);
    const [itemsPerPage, setItemsPerPage] = useState(10);
    const [totalItems, setTotalItems] = useState(0);
    const [totalPages, setTotalPages] = useState(1);

    // Load events with pagination
    const loadEvents = async (page = currentPage, perPage = itemsPerPage) => {
        try {
            setIsLoading(true);
            const response = await apiFetch({
                path: `/nemtly-booking/v1/events?page=${page}&per_page=${perPage}&status=publish,draft`,
            });

            // Handle new response format from updated Events API
            if (response.success && response.result && response.pagination) {
                setEvents(Array.isArray(response.result) ? response.result : []);
                setTotalItems(response.pagination.total_items || 0);
                setTotalPages(response.pagination.total_pages || 1);
                setCurrentPage(response.pagination.current_page || page);

                // Clear any previous notices on successful load
                setNotices([]);
            } else if (response.success === false) {
                // Handle API error response
                throw new Error(response.message || __('Failed to load events.', 'nemtly-booking'));
            } else {
                // Fallback for unexpected response format
                console.warn('Unexpected response format:', response);
                setEvents([]);
                setTotalItems(0);
                setTotalPages(1);
                setNotices([
                    {
                        type: 'warning',
                        message: __('Unexpected response format from server.', 'nemtly-booking'),
                    },
                ]);
            }
        } catch (error) {
            console.error('Error loading events:', error);
            setNotices([
                {
                    type: 'error',
                    message: error.message || __('Failed to load events.', 'nemtly-booking'),
                },
            ]);
            setEvents([]);
            setTotalItems(0);
            setTotalPages(1);
        } finally {
            setIsLoading(false);
        }
    };

    // Load events on component mount and when pagination changes
    useEffect(() => {
        loadEvents(currentPage, itemsPerPage);
    }, [currentPage, itemsPerPage]);

    /**
     * Handle page change
     *
     * @param {number} page New page number.
     */
    const handlePageChange = (page) => {
        setCurrentPage(page);
    };

    /**
     * Handle items per page change
     *
     * @param {number} perPage New items per page.
     */
    const handleItemsPerPageChange = (perPage) => {
        setItemsPerPage(perPage);
        setCurrentPage(1); // Reset to first page when changing page size
    };

    const formatDate = (dateString) => {
        if (!dateString) return '';
        return new Date(dateString).toLocaleDateString();
    };

    const getStatusColor = (status) => {
        const colors = {
            draft: '#50575e',
            scheduled: '#0073aa',
            published: '#00a32a',
            cancelled: '#d63638',
            full: '#b32d2e',
        };
        return colors[status] || '#50575e';
    };

    /**
     * Handle event deletion
     *
     * @param {number} eventId The event ID to delete.
     */
    const handleDeleteEvent = async (eventId) => {
        if (!confirm(__('Are you sure you want to delete this event?', 'nemtly-booking'))) {
            return;
        }

        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/events/${eventId}`,
                method: 'DELETE',
            });

            // Show success message
            setNotices([
                {
                    type: 'success',
                    message: __('Event deleted successfully.', 'nemtly-booking'),
                },
            ]);

            // If current page is empty after deletion and we're not on page 1, go back one page
            if (events.length === 1 && currentPage > 1) {
                setCurrentPage(currentPage - 1);
            } else {
                // Refresh the events list - stay on current page
                await loadEvents(currentPage, itemsPerPage);
            }
        } catch (err) {
            console.error('Error deleting event:', err);
            setNotices([
                {
                    type: 'error',
                    message: err.message || __('Failed to delete event.', 'nemtly-booking'),
                },
            ]);
        }
    };

    /**
     * Refresh events list
     */
    const handleRefresh = () => {
        loadEvents(currentPage, itemsPerPage);
    };

    if (isLoading && events.length === 0) {
        return (
            <div style={{ textAlign: 'center', padding: '2rem' }}>
                <Spinner />
                <p>{__('Loading events...', 'nemtly-booking')}</p>
            </div>
        );
    }

    // Prepare pagination object
    const paginationProps = totalPages > 1 ? {
        currentPage,
        totalPages,
        totalItems,
        itemsPerPage,
        onPageChange: handlePageChange,
        onItemsPerPageChange: handleItemsPerPageChange,
    } : null;

    return (
        <div className="nb-event-list">
            {notices.map((notice, index) => (
                <Notice
                    key={index}
                    status={notice.type}
                    onRemove={() =>
                        setNotices((prev) => prev.filter((_, i) => i !== index))
                    }
                >
                    {notice.message}
                </Notice>
            ))}

            <div className="nb-event-list-content nb-p-6">
                {events.length === 0 && !isLoading ? (
                    <Card>
                        <CardBody>
                            <div className="nb-text-center nb-py-12">
                                <div className="nb-text-gray-400 nb-text-6xl nb-mb-4">
                                    📅
                                </div>
                                <h3 className="nb-text-lg nb-font-medium nb-mb-2">
                                    {__('No events yet', 'nemtly-booking')}
                                </h3>
                                <p className="nb-text-gray-600 nb-mb-4">
                                    {__('Get started by creating your first event.', 'nemtly-booking')}
                                </p>
                                <button
                                    type="button"
                                    className="nemtly-button-primary"
                                    onClick={onCreateNew}
                                >
                                    {__('Create Your First Event', 'nemtly-booking')}
                                </button>
                            </div>
                        </CardBody>
                    </Card>
                ) : (
                    <EventListTable
                        events={events}
                        onDeleteEvent={handleDeleteEvent}
                        onEditEvent={onEditEvent}
                        onRefresh={handleRefresh}
                        onCreateNew={onCreateNew}
                        pagination={paginationProps}
                        isLoading={isLoading}
                    />
                )}
            </div>
        </div>
    );
};

export default EventList;