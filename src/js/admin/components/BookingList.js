/**
 * WordPress dependencies
 */
import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Spinner, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import BookingListTable from './BookingListTable';
import BookingFilters from './BookingFilters';
import Pagination from './Pagination';

const BookingList = ({ onEditBooking, onCreateNew }) => {
    const [bookings, setBookings] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [notices, setNotices] = useState([]);

    // Pagination state
    const [currentPage, setCurrentPage] = useState(1);
    const [itemsPerPage, setItemsPerPage] = useState(10);
    const [totalItems, setTotalItems] = useState(0);
    const [totalPages, setTotalPages] = useState(1);

    // Filter state
    const [filters, setFilters] = useState({
        status: '',
        search: '',
        event_id: 0,
        date_from: '',
        date_to: ''
    });

    // Load bookings with pagination and filters
    const loadBookings = async (page = currentPage, perPage = itemsPerPage, filterParams = filters) => {
        try {
            setIsLoading(true);

            // Build query parameters
            const params = new URLSearchParams({
                page: page.toString(),
                per_page: perPage.toString(),
                ...filterParams
            });

            const response = await apiFetch({
                path: `/nemtly-booking/v1/bookings?${params.toString()}`
            });

            // Handle response format from Booking API
            if (response.success && response.result && response.pagination) {
                setBookings(Array.isArray(response.result) ? response.result : []);
                setTotalItems(response.pagination.total_items || 0);
                setTotalPages(response.pagination.total_pages || 1);
                setCurrentPage(response.pagination.current_page || page);

                // Clear any previous notices on successful load
                setNotices([]);
            } else if (response.success === false) {
                // Handle API error response
                throw new Error(response.message || __('Failed to load bookings.', 'nemtly-booking'));
            } else {
                // Fallback for unexpected response format
                console.warn('Unexpected response format:', response);
                setBookings([]);
                setTotalItems(0);
                setTotalPages(1);
                setNotices([{
                    type: 'warning',
                    message: __('Unexpected response format from server.', 'nemtly-booking')
                }]);
            }
        } catch (error) {
            console.error('Error loading bookings:', error);
            setNotices([{
                type: 'error',
                message: error.message || __('Failed to load bookings.', 'nemtly-booking')
            }]);
            setBookings([]);
            setTotalItems(0);
            setTotalPages(1);
        } finally {
            setIsLoading(false);
        }
    };

    // Load bookings on component mount and when pagination/filters change
    useEffect(() => {
        loadBookings(currentPage, itemsPerPage, filters);
    }, [currentPage, itemsPerPage, filters]);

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

    /**
     * Handle filter changes
     *
     * @param {Object} newFilters New filter values.
     */
    const handleFilterChange = (newFilters) => {
        setFilters(newFilters);
        setCurrentPage(1); // Reset to first page when filters change
    };

    /**
     * Handle booking deletion
     *
     * @param {number} bookingId The booking ID to delete.
     */
    const handleDeleteBooking = async (bookingId) => {
        if (!confirm(__('Are you sure you want to delete this booking?', 'nemtly-booking'))) {
            return;
        }

        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/bookings/${bookingId}`,
                method: 'DELETE'
            });

            // Show success message
            setNotices([{
                type: 'success',
                message: __('Booking deleted successfully.', 'nemtly-booking')
            }]);

            // If current page is empty after deletion and we're not on page 1, go back one page
            if (bookings.length === 1 && currentPage > 1) {
                setCurrentPage(currentPage - 1);
            } else {
                // Refresh the bookings list - stay on current page
                await loadBookings(currentPage, itemsPerPage, filters);
            }
        } catch (err) {
            console.error('Error deleting booking:', err);
            setNotices([{
                type: 'error',
                message: err.message || __('Failed to delete booking.', 'nemtly-booking')
            }]);
        }
    };

    /**
     * Handle booking status update
     *
     * @param {number} bookingId The booking ID to update.
     * @param {string} status New status.
     */
    const handleStatusUpdate = async (bookingId, status) => {
        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/bookings/${bookingId}`,
                method: 'PUT',
                data: {
                    booking_status: status
                }
            });

            // Show success message
            setNotices([{
                type: 'success',
                message: __('Booking status updated successfully.', 'nemtly-booking')
            }]);

            // Refresh the bookings list
            await loadBookings(currentPage, itemsPerPage, filters);
        } catch (err) {
            console.error('Error updating booking status:', err);
            setNotices([{
                type: 'error',
                message: err.message || __('Failed to update booking status.', 'nemtly-booking')
            }]);
        }
    };

    /**
     * Refresh bookings list
     */
    const handleRefresh = () => {
        loadBookings(currentPage, itemsPerPage, filters);
    };

    /**
     * Handle create new booking
     */
    const handleCreateNew = () => {
        if (onCreateNew) {
            onCreateNew();
        } else {
            // Default navigation to booking creation page
            window.location.href = 'admin.php?page=nemtly-booking-create-booking';
        }
    };

    if (isLoading && bookings.length === 0) {
        return (
            <div style={{ textAlign: 'center', padding: '2rem' }}>
                <Spinner />
                <p>{__('Loading bookings...', 'nemtly-booking')}</p>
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
        onItemsPerPageChange: handleItemsPerPageChange
    } : null;

    return (
        <div className="nb-booking-list">
            {notices.map((notice, index) => (
                <Notice
                    key={index}
                    status={notice.type}
                    onRemove={() => setNotices(prev => prev.filter((_, i) => i !== index))}
                >
                    {notice.message}
                </Notice>
            ))}
            <BookingFilters
                filters={filters}
                onFilterChange={handleFilterChange}
                onRefresh={handleRefresh}
            />
            <div className="nb-booking-list-content nb-p-6">
                {bookings.length === 0 && !isLoading ? (
                    <div className="nb-text-center nb-py-12">
                        <div className="nb-text-gray-400 nb-text-6xl nb-mb-4">📋</div>
                        <h3 className="nb-text-lg nb-font-medium nb-mb-2">
                            {__('No bookings found', 'nemtly-booking')}
                        </h3>
                        <p className="nb-text-gray-600 nb-mb-4">
                            {__('No bookings match your current filters.', 'nemtly-booking')}
                        </p>
                    </div>
                ) : (
                    <>
                        <BookingListTable
                            bookings={bookings}
                            onDeleteBooking={handleDeleteBooking}
                            onEditBooking={onEditBooking}
                            onStatusUpdate={handleStatusUpdate}
                            onCreateNew={handleCreateNew}
                            isLoading={isLoading}
                        />

                        {paginationProps && (
                            <Pagination
                                {...paginationProps}
                                disabled={isLoading}
                                showInfo={true}
                                showItemsPerPage={true}
                            />
                        )}
                    </>
                )}
            </div>
        </div>
    );
};

export default BookingList;