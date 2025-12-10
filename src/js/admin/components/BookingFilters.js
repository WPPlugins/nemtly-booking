/**
 * WordPress dependencies
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { TextControl, SelectControl, Button } from '@wordpress/components';

/**
 * Booking Filters component
 *
 * @param {Object}   props
 * @param {Object}   props.filters        Current filter values.
 * @param {Function} props.onFilterChange Callback when filters change.
 * @param {Function} props.onRefresh      Callback to refresh the list.
 * @return {JSX.Element} The BookingFilters component.
 */
const BookingFilters = ({ filters, onFilterChange, onRefresh }) => {
    const [localFilters, setLocalFilters] = useState(filters);

    /**
     * Handle filter input change
     *
     * @param {string} field The field name.
     * @param {*}      value The new value.
     */
    const handleFilterChange = (field, value) => {
        const newFilters = { ...localFilters, [field]: value };
        setLocalFilters(newFilters);
    };

    /**
     * Apply filters
     */
    const applyFilters = () => {
        onFilterChange(localFilters);
    };

    /**
     * Clear all filters
     */
    const clearFilters = () => {
        const clearedFilters = {
            status: '',
            search: '',
            event_id: 0,
            date_from: '',
            date_to: ''
        };
        setLocalFilters(clearedFilters);
        onFilterChange(clearedFilters);
    };

    /**
     * Check if any filters are active
     *
     * @return {boolean} True if any filters are active.
     */
    const hasActiveFilters = () => {
        return Object.values(localFilters).some(value =>
            value !== '' && value !== 0 && value !== null && value !== undefined
        );
    };

    const statusOptions = [
        { label: __('All Statuses', 'nemtly-booking'), value: '' },
        { label: __('Pending', 'nemtly-booking'), value: 'pending' },
        { label: __('Confirmed', 'nemtly-booking'), value: 'confirmed' },
        { label: __('Cancelled', 'nemtly-booking'), value: 'cancelled' },
        { label: __('Waitlisted', 'nemtly-booking'), value: 'waitlisted' }
    ];

    return (
        <div className="nb-bg-white nb-rounded-lg nb-shadow-sm nb-border nb-border-slate-200 nb-mb-6">
            {/* Filter Header */}
            <div className="nb-px-6 nb-py-4 nb-border-b nb-border-slate-200">
                <div className="nb-flex nb-items-center nb-justify-between">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Filter Bookings', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Search and filter your booking list', 'nemtly-booking')}</p>
                        </div>
                    </div>
                    <div className="nb-flex nb-items-center nb-gap-2">
                        <Button
                            onClick={applyFilters}
                            className="nb-flex nb-bg-slate-600 hover:nb-bg-slate-700 focus:nb-ring-slate-600 nb-text-white nb-px-4 nb-py-2 nb-rounded-lg nb-font-medium nb-text-sm nb-transition-colors nb-duration-200"
                        >
                            <svg className="nb-w-4 nb-h-4 nb-mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            {__('Apply Filters', 'nemtly-booking')}
                        </Button>

                        {hasActiveFilters() && (
                            <Button
                                onClick={clearFilters}
                                className="nb-flex nb-bg-white nb-text-slate-700 nb-border nb-border-slate-300 hover:nb-bg-slate-50 hover:nb-border-slate-400 focus:nb-ring-slate-600 nb-px-4 nb-py-2 nb-rounded-lg nb-font-medium nb-text-sm nb-transition-colors nb-duration-200"
                            >
                                <svg className="nb-w-4 nb-h-4 nb-mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                                </svg>
                                {__('Clear All', 'nemtly-booking')}
                            </Button>
                        )}
                    </div>
                </div>
            </div>

            {/* Filter Fields */}
            <div className="nb-px-6 nb-py-6">
                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 lg:nb-grid-cols-4 nb-gap-6">
                    {/* Search */}
                    <div className="nb-space-y-2">
                        <label className="nb-block nb-text-sm nb-font-medium nb-text-slate-700">
                            {__('Search', 'nemtly-booking')}
                        </label>
                        <div className="nb-relative">
                            <input
                                type="text"
                                value={localFilters.search}
                                onChange={(e) => handleFilterChange('search', e.target.value)}
                                placeholder={__('Search by name, email, or booking ID...', 'nemtly-booking')}
                                className="nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-2.5 nb-border nb-border-slate-300 nb-rounded-lg nb-text-sm focus:nb-ring-2 focus:nb-ring-slate-600 focus:nb-border-slate-600 nb-transition-colors"
                            />
                        </div>
                        <p className="nb-text-xs nb-text-slate-500">{__('Search in customer name, email, or booking UUID', 'nemtly-booking')}</p>
                    </div>

                    {/* Status Filter */}
                    <div className="nb-space-y-2">
                        <label className="nb-block nb-text-sm nb-font-medium nb-text-slate-700">
                            {__('Status', 'nemtly-booking')}
                        </label>
                        <select
                            value={localFilters.status}
                            onChange={(e) => handleFilterChange('status', e.target.value)}
                            className="nb-block nb-w-full nb-px-3 nb-py-2.5 nb-border nb-border-slate-300 nb-rounded-lg nb-text-sm focus:nb-ring-2 focus:nb-ring-slate-600 focus:nb-border-slate-600 nb-transition-colors"
                        >
                            {statusOptions.map(option => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <p className="nb-text-xs nb-text-slate-500">{__('Filter by booking status', 'nemtly-booking')}</p>
                    </div>

                    {/* Date From */}
                    <div className="nb-space-y-2">
                        <label className="nb-block nb-text-sm nb-font-medium nb-text-slate-700">
                            {__('From Date', 'nemtly-booking')}
                        </label>
                        <div className="nb-relative">
                            <input
                                type="date"
                                value={localFilters.date_from}
                                onChange={(e) => handleFilterChange('date_from', e.target.value)}
                                className="nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-2.5 nb-border nb-border-slate-300 nb-rounded-lg nb-text-sm focus:nb-ring-2 focus:nb-ring-slate-600 focus:nb-border-slate-600 nb-transition-colors"
                            />
                        </div>
                        <p className="nb-text-xs nb-text-slate-500">{__('Filter bookings from this date', 'nemtly-booking')}</p>
                    </div>

                    {/* Date To */}
                    <div className="nb-space-y-2">
                        <label className="nb-block nb-text-sm nb-font-medium nb-text-slate-700">
                            {__('To Date', 'nemtly-booking')}
                        </label>
                        <div className="nb-relative">
                            <input
                                type="date"
                                value={localFilters.date_to}
                                onChange={(e) => handleFilterChange('date_to', e.target.value)}
                                className="nb-block nb-w-full nb-pl-10 nb-pr-3 nb-py-2.5 nb-border nb-border-slate-300 nb-rounded-lg nb-text-sm focus:nb-ring-2 focus:nb-ring-slate-600 focus:nb-border-slate-600 nb-transition-colors"
                            />
                        </div>
                        <p className="nb-text-xs nb-text-slate-500">{__('Filter bookings until this date', 'nemtly-booking')}</p>
                    </div>
                </div>
            </div>

            {/* Active Filters Summary */}
            {hasActiveFilters() && (
                <div className="nb-px-6 nb-py-4 nb-bg-slate-50 nb-border-t nb-border-slate-200">
                    <div className="nb-flex nb-items-center nb-gap-3 nb-flex-wrap">
                        <span className="nb-text-sm nb-text-slate-600 nb-font-medium">
                            {__('Active filters:', 'nemtly-booking')}
                        </span>
                        {localFilters.search && (
                            <span className="nb-inline-flex nb-items-center nb-gap-1 nb-px-3 nb-py-1.5 nb-bg-slate-600 nb-text-white nb-text-xs nb-font-medium nb-rounded-full">
                                <svg className="nb-w-3 nb-h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                                {__('Search:', 'nemtly-booking')} {localFilters.search}
                            </span>
                        )}
                        {localFilters.status && (
                            <span className="nb-inline-flex nb-items-center nb-gap-1 nb-px-3 nb-py-1.5 nb-bg-teal-600 nb-text-white nb-text-xs nb-font-medium nb-rounded-full">
                                <svg className="nb-w-3 nb-h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {__('Status:', 'nemtly-booking')} {statusOptions.find(opt => opt.value === localFilters.status)?.label}
                            </span>
                        )}
                        {localFilters.date_from && (
                            <span className="nb-inline-flex nb-items-center nb-gap-1 nb-px-3 nb-py-1.5 nb-bg-cyan-600 nb-text-white nb-text-xs nb-font-medium nb-rounded-full">
                                <svg className="nb-w-3 nb-h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                {__('From:', 'nemtly-booking')} {localFilters.date_from}
                            </span>
                        )}
                        {localFilters.date_to && (
                            <span className="nb-inline-flex nb-items-center nb-gap-1 nb-px-3 nb-py-1.5 nb-bg-emerald-600 nb-text-white nb-text-xs nb-font-medium nb-rounded-full">
                                <svg className="nb-w-3 nb-h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                {__('To:', 'nemtly-booking')} {localFilters.date_to}
                            </span>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
};

export default BookingFilters;