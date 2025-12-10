/**
 * WordPress dependencies
 */
import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    Card,
    CardHeader,
    CardBody,
    TextControl,
    SelectControl,
    TextareaControl,
    Button,
    Notice,
    Spinner
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

/**
 * Edit Booking Form component
 *
 * @param {Object}   props
 * @param {number}   props.bookingId The booking ID to edit.
 * @param {Function} props.onSave     Callback when booking is saved.
 * @param {Function} props.onCancel   Callback when form is cancelled.
 * @return {JSX.Element} The EditBookingForm component.
 */
const EditBookingForm = ({ bookingId, onSave, onCancel }) => {
    const [formData, setFormData] = useState({
        attendee_name: '',
        attendee_email: '',
        attendee_phone: '',
        booking_date: '',
        booking_start: '',
        booking_end: '',
        booking_status: 'pending',
        booking_meta: {}
    });
    const [isLoading, setIsLoading] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [notices, setNotices] = useState([]);

    // Booking status options
    const statusOptions = [
        { label: __('Pending', 'nemtly-booking'), value: 'pending' },
        { label: __('Confirmed', 'nemtly-booking'), value: 'confirmed' },
        { label: __('Cancelled', 'nemtly-booking'), value: 'cancelled' }
    ];

    // Load booking data
    useEffect(() => {
        if (bookingId) {
            loadBookingData();
        }
    }, [bookingId]);

    /**
     * Load booking data from API
     */
    const loadBookingData = async () => {
        try {
            setIsLoading(true);
            const response = await apiFetch({
                path: `/nemtly-booking/v1/bookings/${bookingId}`
            });

            if (response.success && response.result) {
                const booking = response.result;
                setFormData({
                    attendee_name: booking.attendee_name || '',
                    attendee_email: booking.attendee_email || '',
                    attendee_phone: booking.attendee_phone || '',
                    booking_date: booking.booking_date || '',
                    booking_start: booking.booking_start || '',
                    booking_end: booking.booking_end || '',
                    booking_status: booking.booking_status || 'pending',
                    booking_meta: booking.booking_meta || {}
                });
            } else {
                throw new Error(response.message || __('Failed to load booking data.', 'nemtly-booking'));
            }
        } catch (error) {
            console.error('Error loading booking:', error);
            setNotices([{
                type: 'error',
                message: error.message || __('Failed to load booking data.', 'nemtly-booking')
            }]);
        } finally {
            setIsLoading(false);
        }
    };

    /**
     * Handle form input changes
     *
     * @param {string} field The field name.
     * @param {*}      value The new value.
     */
    const handleInputChange = (field, value) => {
        setFormData(prev => ({
            ...prev,
            [field]: value
        }));
    };

    /**
     * Validate form data
     *
     * @return {Array} Array of validation errors.
     */
    const validateForm = () => {
        const errors = [];

        if (!formData.attendee_name.trim()) {
            errors.push(__('Attendee name is required.', 'nemtly-booking'));
        }

        if (!formData.attendee_email.trim()) {
            errors.push(__('Attendee email is required.', 'nemtly-booking'));
        } else if (!isValidEmail(formData.attendee_email)) {
            errors.push(__('Please enter a valid email address.', 'nemtly-booking'));
        }

        if (!formData.booking_date) {
            errors.push(__('Booking date is required.', 'nemtly-booking'));
        }

        return errors;
    };

    /**
     * Validate email format
     *
     * @param {string} email Email to validate.
     * @return {boolean} True if email is valid.
     */
    const isValidEmail = (email) => {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    };

    /**
     * Handle form submission
     */
    const handleSubmit = async () => {
        const errors = validateForm();
        if (errors.length > 0) {
            setNotices(errors.map(error => ({
                type: 'error',
                message: error
            })));
            return;
        }

        try {
            setIsSaving(true);
            setNotices([]);

            const response = await apiFetch({
                path: `/nemtly-booking/v1/bookings/${bookingId}`,
                method: 'PUT',
                data: formData
            });

            if (response.success) {
                setNotices([{
                    type: 'success',
                    message: __('Booking updated successfully.', 'nemtly-booking')
                }]);

                if (onSave) {
                    onSave(response.result);
                }
            } else {
                throw new Error(response.message || __('Failed to update booking.', 'nemtly-booking'));
            }
        } catch (error) {
            console.error('Error updating booking:', error);
            setNotices([{
                type: 'error',
                message: error.message || __('Failed to update booking.', 'nemtly-booking')
            }]);
        } finally {
            setIsSaving(false);
        }
    };

    if (isLoading) {
        return (
            <div style={{ textAlign: 'center', padding: '2rem' }}>
                <Spinner />
                <p>{__('Loading booking data...', 'nemtly-booking')}</p>
            </div>
        );
    }

    return (
        <div className="nb-edit-booking-form nb-max-w-4xl nb-mx-auto">
            {notices.map((notice, index) => (
                <Notice
                    key={index}
                    status={notice.type}
                    onRemove={() => setNotices(prev => prev.filter((_, i) => i !== index))}
                >
                    {notice.message}
                </Notice>
            ))}

            <Card>
                <CardHeader>
                    <h3>{__('Booking Details', 'nemtly-booking')}</h3>
                </CardHeader>
                <CardBody>
                    <div className="nb-form-row nb-mb-6">
                        <TextControl
                            label={__('Attendee Name *', 'nemtly-booking')}
                            value={formData.attendee_name}
                            onChange={(value) => handleInputChange('attendee_name', value)}
                            required={true}
                            help={__('Full name of the attendee', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <TextControl
                            label={__('Attendee Email *', 'nemtly-booking')}
                            type="email"
                            value={formData.attendee_email}
                            onChange={(value) => handleInputChange('attendee_email', value)}
                            required={true}
                            help={__('Email address for booking confirmations', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <TextControl
                            label={__('Attendee Phone', 'nemtly-booking')}
                            value={formData.attendee_phone}
                            onChange={(value) => handleInputChange('attendee_phone', value)}
                            help={__('Phone number for contact purposes', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>

                    <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                        <TextControl
                            type="date"
                            label={__('Booking Date *', 'nemtly-booking')}
                            value={formData.booking_date}
                            onChange={(value) => handleInputChange('booking_date', value)}
                            required={true}
                            help={__('Date of the booking', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />

                        <SelectControl
                            label={__('Booking Status', 'nemtly-booking')}
                            value={formData.booking_status}
                            options={statusOptions}
                            onChange={(value) => handleInputChange('booking_status', value)}
                            help={__('Current status of this booking', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>

                    <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                        <TextControl
                            type="time"
                            label={__('Start Time', 'nemtly-booking')}
                            value={formData.booking_start}
                            onChange={(value) => handleInputChange('booking_start', value)}
                            help={__('Start time of the booking (optional)', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />

                        <TextControl
                            type="time"
                            label={__('End Time', 'nemtly-booking')}
                            value={formData.booking_end}
                            onChange={(value) => handleInputChange('booking_end', value)}
                            help={__('End time of the booking (optional)', 'nemtly-booking')}
                            __next40pxDefaultSize={true}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <TextareaControl
                            label={__('Additional Notes', 'nemtly-booking')}
                            value={formData.booking_meta?.notes || ''}
                            onChange={(value) => handleInputChange('booking_meta', {
                                ...formData.booking_meta,
                                notes: value
                            })}
                            rows={3}
                            help={__('Any additional notes about this booking', 'nemtly-booking')}
                            __nextHasNoMarginBottom={true}
                        />
                    </div>
                </CardBody>
            </Card>

            <div className="nb-form-actions nb-flex nb-gap-2 nb-mt-8 nb-pt-4 nb-border-t nb-border-gray-200">
                <Button
                    isPrimary
                    onClick={handleSubmit}
                    disabled={isSaving}
                    className="nemtly-button-primary"
                >
                    {isSaving ? __('Saving...', 'nemtly-booking') : __('Update Booking', 'nemtly-booking')}
                </Button>

                {onCancel && (
                    <Button
                        isSecondary
                        onClick={onCancel}
                        disabled={isSaving}
                        className="nemtly-button-secondary"
                    >
                        {__('Cancel', 'nemtly-booking')}
                    </Button>
                )}
            </div>
        </div>
    );
};

export default EditBookingForm;