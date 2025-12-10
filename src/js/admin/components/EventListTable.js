/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { edit, trash, seen, copy } from '@wordpress/icons';

/**
 * Internal dependencies
 */
import Pagination from './Pagination';

/**
 * Event List Table component
 *
 * @param {Object}   props
 * @param {Array}    props.events        Array of events to display.
 * @param {Function} props.onDeleteEvent Function to handle event deletion.
 * @param {Function} props.onRefresh     Function to refresh the events list.
 * @return {JSX.Element} The EventListTable component.
 */
const EventListTable = ({
    events,
    onDeleteEvent,
    onCreateNew,
    onEditEvent,
    pagination = null,
    isLoading = false
}) => {
    /**
     * Handle edit event click
     *
     * @param {number} eventId The event ID to edit.
     */
    const handleEditEvent = (eventId) => {
        window.location.href = `admin.php?page=nemtly-booking#/events/${eventId}`;
    };

    /**
     * Handle view bookings click
     *
     * @param {number} eventId The event ID to view bookings for.
     */
    const handleViewBookings = (eventId) => {
        window.location.href = `admin.php?page=nemtly-booking-bookings&event_id=${eventId}`;
    };

    /**
     * Handle duplicate event click
     *
     * @param {number} eventId The event ID to duplicate.
     */
    const handleDuplicateEvent = async (eventId) => {
        try {
            const response = await fetch(
                `${window.nemtlyCreateEvent.restUrl}/events/${eventId}/duplicate`,
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': window.nemtlyCreateEvent.nonce,
                    },
                }
            );

            if (!response.ok) {
                throw new Error('Failed to duplicate event');
            }

            const data = await response.json();
            window.location.href = `admin.php?page=nemtly-booking#/events/${data.id}`;
        } catch (error) {
            alert(error.message);
        }
    };

    /**
     * Format date for display (date only)
     *
     * @param {string} dateString The date string to format.
     * @return {string} Formatted date string.
     */
    const formatDateOnly = (dateString) => {
        if (!dateString) return '-';

        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    };

    /**
     * Format time for display (time only)
     *
     * @param {string} timeString The time string in H:i format (e.g., "14:30").
     * @return {string} Formatted time string.
     */
    const formatTimeOnly = (timeString) => {
        if (!timeString) return '-';

        // Handle both "HH:MM" format and full datetime strings
        let hour, minute;
        if (timeString.includes(':')) {
            const parts = timeString.split(':');
            hour = parseInt(parts[0], 10);
            minute = parseInt(parts[1], 10);
        } else {
            const date = new Date(timeString);
            hour = date.getHours();
            minute = date.getMinutes();
        }

        const date = new Date();
        date.setHours(hour, minute);
        return date.toLocaleTimeString('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true
        });
    };

    /**
     * Format date for display (legacy - used for end_date)
     *
     * @param {string} dateString The date string to format.
     * @return {string} Formatted date string.
     */
    const formatDate = (dateString) => {
        if (!dateString) return '-';

        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    };

    /**
     * Get booking status badge
     *
     * @param {Object} event The event object.
     * @return {JSX.Element} Status badge element.
     */
    const getStatusBadge = (event) => {
        const { booking_status } = event;

        let className = 'nemtly-booking-status-badge';
        let text = booking_status || 'open';

        switch (booking_status) {
            case 'closed':
                className += ' nemtly-booking-status-badge--closed';
                text = __('Closed', 'nemtly-booking');
                break;
            case 'full':
                className += ' nemtly-booking-status-badge--full';
                text = __('Full', 'nemtly-booking');
                break;
            default:
                className += ' nemtly-booking-status-badge--open';
                text = __('Open', 'nemtly-booking');
        }

        return <span className={className}>{text}</span>;
    };

    /**
     * Get event type display text
     *
     * @param {Object} event The event object.
     * @return {string} Event type text.
     */
    const getEventType = (event) => {
        if (event.is_recurring === "1" || event.is_recurring === true) {
            return __('Recurring', 'nemtly-booking');
        }

        return event.event_type || __('One-time', 'nemtly-booking');
    };

    /**
     * Get post status badge
     *
     * @param {string} status The post status.
     * @return {JSX.Element} Status badge element.
     */
    const getPostStatusBadge = (status) => {
        let className = 'nb-inline-flex nb-items-center nb-px-2.5 nb-py-0.5 nb-rounded-full nb-text-xs nb-font-medium';
        let text = status || 'draft';

        switch (status) {
            case 'publish':
                className += ' nb-bg-green-100 nb-text-green-800';
                text = __('Published', 'nemtly-booking');
                break;
            case 'draft':
                className += ' nb-bg-gray-100 nb-text-gray-800';
                text = __('Draft', 'nemtly-booking');
                break;
            case 'future':
                className += ' nb-bg-blue-100 nb-text-blue-800';
                text = __('Scheduled', 'nemtly-booking');
                break;
            case 'trash':
                className += ' nb-bg-red-100 nb-text-red-800';
                text = __('Trashed', 'nemtly-booking');
                break;
            default:
                className += ' nb-bg-gray-100 nb-text-gray-800';
                text = status.charAt(0).toUpperCase() + status.slice(1);
        }

        return <span className={className}>{text}</span>;
    };

    if (!events || events.length === 0) {
        return (
            <div className="nemtly-booking-empty-state">
                <h3>{__('No events found', 'nemtly-booking')}</h3>
                <p>{__('Create your first event to get started.', 'nemtly-booking')}</p>
                <button
                    type="button"
                    className="nemtly-button-primary"
                    onClick={onCreateNew}
                >
                    {__('Add New Event', 'nemtly-booking')}
                </button>
            </div>
        );
    }

    return (
        <div className="">
            <div className="sm:nb-flex sm:nb-items-center">
                <div className="sm:nb-flex-auto">
                    <h1 className="nb-text-base nb-font-semibold nb-text-gray-900">
                        {__('Events', 'nemtly-booking')}
                    </h1>
                    <p className="nb-mt-2 nb-text-sm nb-text-gray-700">
                        {__('Manage your events here. You can add, edit, or delete events as needed.', 'nemtly-booking')}
                    </p>
                </div>
                <div className="nb-mt-4 sm:nb-ml-16 sm:nb-mt-0 sm:nb-flex-none">
                    <button
                        type="button"
                        onClick={onCreateNew}
                        className="nemtly-button-primary"
                    >
                        {__('Add New Event', 'nemtly-booking')}
                    </button>
                </div>
            </div>
            <div className="nb-mt-8 nb-flow-root">
                <div className="nb--mx-4 nb--my-2 nb-overflow-x-auto sm:nb--mx-6 lg:nb--mx-8">
                    <div className="nb-inline-block nb-min-w-full nb-py-2 nb-align-middle sm:nb-px-6 lg:nb-px-8">
                        <div className="nb-relative nb-shadow sm:nb-rounded-lg">
                            {/* Loading overlay */}
                            {isLoading && (
                                <div className="nb-absolute nb-inset-0 nb-bg-white nb-bg-opacity-75 nb-flex nb-items-center nb-justify-center nb-z-10">
                                    <div className="nb-animate-spin nb-rounded-full nb-h-8 nb-w-8 nb-border-b-2 nb-border-indigo-600"></div>
                                </div>
                            )}

                            <table className="nb-min-w-full nb-divide-y nb-divide-gray-300">
                                <thead className="nb-bg-gray-50">
                                    <tr>
                                        <th scope="col"
                                            className="nb-py-3.5 nb-pl-4 nb-pr-3 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900 sm:nb-pl-6">
                                            {__('Event Title', 'nemtly-booking')}
                                        </th>
                                        <th scope="col"
                                            className="nb-px-3 nb-py-3.5 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900">
                                            {__('Date & Time', 'nemtly-booking')}
                                        </th>
                                        <th scope="col"
                                            className="nb-px-3 nb-py-3.5 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900">
                                            {__('Booking Status', 'nemtly-booking')}
                                        </th>
                                        <th scope="col"
                                            className="nb-px-3 nb-py-3.5 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900">
                                            {__('Attendees', 'nemtly-booking')}
                                        </th>
                                        <th scope="col"
                                            className="nb-px-3 nb-py-3.5 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900">
                                            {__('Type', 'nemtly-booking')}
                                        </th>
                                        <th scope="col"
                                            className="nb-px-3 nb-py-3.5 nb-text-left nb-text-sm nb-font-semibold nb-text-gray-900">
                                            {__('Status', 'nemtly-booking')}
                                        </th>
                                        <th scope="col" className="nb-relative nb-py-3.5 nb-pl-3 nb-pr-4 sm:nb-pr-6">
                                            <span className="nb-sr-only">{__('Actions', 'nemtly-booking')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="nb-divide-y nb-divide-gray-200 nb-bg-white">
                                    {events.map((event) => (
                                        <tr key={event.id}>
                                            <td className="nb-whitespace-nowrap nb-py-4 nb-pl-4 nb-pr-3 nb-text-sm nb-font-medium sm:nb-pl-6">
                                                <div className="nemtly-booking-table__title nb-text-gray-900">
                                                    <strong
                                                        className="hover:nb-cursor-pointer"
                                                        onClick={() => onEditEvent(event.id)}
                                                    >
                                                        {event.title?.rendered || event.title}
                                                    </strong>
                                                    {event.location && (
                                                        <div className="nemtly-booking-table__location nb-text-gray-500">
                                                            {event.location}
                                                        </div>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="nb-whitespace-nowrap nb-px-3 nb-py-4 nb-text-sm nb-text-gray-500">
                                                <div className="nemtly-booking-table__date">
                                                    <div>{formatDateOnly(event.event_date)}</div>
                                                    {event.event_time && (
                                                        <div className="nb-text-gray-400">{formatTimeOnly(event.event_time)}</div>
                                                    )}
                                                    {event.end_date && event.end_date !== event.event_date && (
                                                        <>
                                                            <br />
                                                            <small className="nb-text-gray-400">to {formatDate(event.end_date)}</small>
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="nb-whitespace-nowrap nb-px-3 nb-py-4 nb-text-sm nb-text-gray-500">
                                                {getStatusBadge(event)}
                                            </td>
                                            <td className="nb-whitespace-nowrap nb-px-3 nb-py-4 nb-text-sm nb-text-gray-500">
                                                <span className="nemtly-booking-table__attendees">
                                                    {event.confirmed_bookings || 0}
                                                    {event.capacity && ` / ${event.capacity}`}
                                                </span>
                                            </td>
                                            <td className="nb-whitespace-nowrap nb-px-3 nb-py-4 nb-text-sm nb-text-gray-500">
                                                {getEventType(event)}
                                            </td>
                                            <td className="nb-whitespace-nowrap nb-px-3 nb-py-4 nb-text-sm">
                                                {getPostStatusBadge(event.status)}
                                            </td>
                                            <td className="nb-relative nb-whitespace-nowrap nb-py-4 nb-pl-3 nb-pr-4 nb-text-right nb-text-sm nb-font-medium sm:nb-pr-6">
                                                <div className="nb-flex nb-gap-2">
                                                    <button
                                                        type="button"
                                                        className="nemtly-button-secondary nemtly-button-sm"
                                                        onClick={() => onEditEvent(event.id)}
                                                        title={__('Edit', 'nemtly-booking')}
                                                    >
                                                        {__('Edit', 'nemtly-booking')}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="nemtly-button-secondary nemtly-button-sm"
                                                        onClick={() => handleDuplicateEvent(event.id)}
                                                        title={__('Duplicate', 'nemtly-booking')}
                                                    >
                                                        {__('Duplicate', 'nemtly-booking')}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="nemtly-button-secondary nemtly-button-sm"
                                                        onClick={() => handleViewBookings(event.id)}
                                                        title={__('Bookings', 'nemtly-booking')}
                                                    >
                                                        {__('Bookings', 'nemtly-booking')}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="nemtly-button-danger nemtly-button-sm"
                                                        onClick={() => onDeleteEvent(event.id)}
                                                        title={__('Delete', 'nemtly-booking')}
                                                    >
                                                        {__('Delete', 'nemtly-booking')}
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Pagination */}
                        {pagination && (
                            <Pagination
                                currentPage={pagination.currentPage}
                                totalPages={pagination.totalPages}
                                totalItems={pagination.totalItems}
                                itemsPerPage={pagination.itemsPerPage}
                                onPageChange={pagination.onPageChange}
                                onItemsPerPageChange={pagination.onItemsPerPageChange}
                                disabled={isLoading}
                                showInfo={true}
                                showItemsPerPage={true}
                            />
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
};

export default EventListTable;