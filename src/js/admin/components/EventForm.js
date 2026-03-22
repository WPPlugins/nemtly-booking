import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import {
    Card,
    CardBody,
    CardHeader,
    TextControl,
    TextareaControl,
    SelectControl,
    ToggleControl,
    Notice,
    Spinner,
    __experimentalNumberControl as NumberControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

// WordPress media upload functionality
const { media } = window.wp || {};

const EventForm = ({ eventId = null, mode = 'create', initialData = null, onSave = null }) => {
    const [formData, setFormData] = useState({
        title: '',
        content: '',
        status: 'draft',
        event_date: '',
        event_time: '',
        event_duration: 60,
        location: '',
        max_attendees: 0,
        booking_cutoff: 0,
        allow_waitlist: false,
        recurrence_pattern: 'none',
        recurrence_count: 1,
        recurrence_end: '',
        event_type: 'one-on-one',
        buffer_time: 0,
        featured_image: '',
        price: 0.00,
    });

    const [eventTypes, setEventTypes] = useState({});
    const [isLoading, setIsLoading] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [notices, setNotices] = useState([]);

    // Recurrence patterns from Event Object Documentation
    const recurrencePatterns = [
        { label: __('Daily', 'nemtly-booking'), value: 'daily' },
        { label: __('Weekly', 'nemtly-booking'), value: 'weekly' },
        { label: __('Monthly', 'nemtly-booking'), value: 'monthly' },
    ];

    // Event statuses from WordPress core
    const eventStatuses = [
        { label: __('Draft', 'nemtly-booking'), value: 'draft' },
        { label: __('Published', 'nemtly-booking'), value: 'publish' },
        { label: __('Trash', 'nemtly-booking'), value: 'trash' },
    ];

    // Load event types
    useEffect(() => {
        apiFetch({
            path: '/nemtly-booking/v1/settings/event-types',
        })
            .then((response) => {
                if (response.success) {
                    setEventTypes(response.data);
                }
            })
            .catch((error) => {
                setNotices(prev => [...prev, {
                    type: 'error',
                    message: __('Failed to load event types. Some features may not work correctly.', 'nemtly-booking')
                }]);
            });
    }, []);

    // Initialize form data based on mode
    useEffect(() => {
        if (mode === 'create' && initialData) {
            setFormData(initialData);
        }
    }, [mode, initialData]);

    // Load event data if editing
    useEffect(() => {
        if (eventId && mode === 'edit') {
            setIsLoading(true);
            apiFetch({
                path: `/nemtly-booking/v1/events/${eventId}`,
            })
                .then((response) => {
                    const event = response?.result ?? response;
                    setFormData({
                        title: event.title?.rendered || event.title || '',
                        content: event.content?.rendered || event.content || '',
                        status: event.status || 'draft',
                        event_date: event.event_date || '',
                        event_time: event.event_time || '',
                        event_duration: event.event_duration || 60,
                        featured_image: event.featured_image || '',
                        location: event.location || '',
                        max_attendees: event.max_attendees || 0,
                        booking_cutoff: event.booking_cutoff || 0,
                        allow_waitlist: event.allow_waitlist || false,
                        is_recurring: event.is_recurring || false,
                        recurrence_pattern: event.recurrence_pattern || 'none',
                        recurrence_count: event.recurrence_count || 1,
                        recurrence_end: event.recurrence_end || '',
                        event_type: event.event_type || 'one-on-one',
                        buffer_time: event.buffer_time || 0,
                        price: parseFloat(event.price) || 0.00,
                    });
                })
                .catch((error) => {
                    setNotices([
                        {
                            type: 'error',
                            message: __('Failed to load event data.', 'nemtly-booking'),
                        },
                    ]);
                })
                .finally(() => {
                    setIsLoading(false);
                });
        }
    }, [eventId, mode]);

    const handleInputChange = (field, value) => {
        setFormData((prev) => ({
            ...prev,
            [field]: value,
        }));
    };

    const openMediaUpload = () => {
        // Check if WordPress media library is available
        if (!media) {
            setNotices([{
                type: 'error',
                message: __('Media uploader is not available. Please refresh the page and try again.', 'nemtly-booking')
            }]);
            return;
        }

        try {
            const frame = media({
                title: __('Select Featured Image', 'nemtly-booking'),
                button: {
                    text: __('Use this image', 'nemtly-booking')
                },
                multiple: false,
                library: {
                    type: 'image'
                }
            });

            frame.on('select', () => {
                const attachment = frame.state().get('selection').first().toJSON();
                if (attachment && attachment.url) {
                    handleInputChange('featured_image', attachment.url);
                }
            });

            frame.open();
        } catch (error) {
            setNotices([{
                type: 'error',
                message: __('Failed to open media uploader. Please try again.', 'nemtly-booking')
            }]);
        }
    };

    const validateForm = () => {
        const errors = [];

        // Required fields validation per Event Object Documentation
        if (!formData.title.trim()) {
            errors.push(__('Event title is required.', 'nemtly-booking'));
        }

        if (!formData.event_type) {
            errors.push(__('Event type is required.', 'nemtly-booking'));
        }

        if (!formData.event_date) {
            errors.push(__('Event date is required.', 'nemtly-booking'));
        }

        if (!formData.event_time) {
            errors.push(__('Event time is required.', 'nemtly-booking'));
        }

        // Validate duration is positive integer
        if (formData.event_duration <= 0) {
            errors.push(__('Event duration must be a positive number.', 'nemtly-booking'));
        }

        // Validate max_attendees is non-negative
        if (formData.max_attendees < 0) {
            errors.push(__('Maximum attendees cannot be negative.', 'nemtly-booking'));
        }

        // Validate booking_cutoff is non-negative
        if (formData.booking_cutoff < 0) {
            errors.push(__('Booking cutoff cannot be negative.', 'nemtly-booking'));
        }

        // Validate price is non-negative
        if (formData.price < 0) {
            errors.push(__('Price cannot be negative.', 'nemtly-booking'));
        }

        // Recurrence validation
        if (formData.recurrence_pattern !== 'none') {
            if (formData.recurrence_count < 1) {
                errors.push(__('Recurrence count must be at least 1.', 'nemtly-booking'));
            }

            if (formData.recurrence_end && formData.recurrence_end < formData.event_date) {
                errors.push(__('Recurrence end date must be after event start date.', 'nemtly-booking'));
            }
        }

        return errors;
    };

    const handleSubmit = async (isDraft = false) => {
        const errors = validateForm();
        if (errors.length > 0) {
            setNotices(
                errors.map((error) => ({
                    type: 'error',
                    message: error,
                }))
            );
            return;
        }

        setIsSaving(true);
        setNotices([]);

        // Prepare data according to Event Object Documentation structure
        const submitData = {
            title: formData.title,
            content: formData.content,
            status: isDraft ? 'draft' : formData.status,
            event_date: formData.event_date,
            event_time: formData.event_time,
            event_duration: parseInt(formData.event_duration) || 60,
            location: formData.location,
            max_attendees: parseInt(formData.max_attendees) || 0,
            booking_cutoff: parseInt(formData.booking_cutoff) || 0,
            allow_waitlist: Boolean(formData.allow_waitlist),
            recurrence_pattern: formData.recurrence_pattern,
            recurrence_count: parseInt(formData.recurrence_count) || 1,
            recurrence_end: formData.recurrence_end || null,
            is_recurring: Boolean(formData.is_recurring),
            event_type: formData.event_type,
            buffer_time: parseInt(formData.buffer_time) || 0,
            featured_image: formData.featured_image,
            price: parseFloat(formData.price) || 0.00,
        };



        try {
            const response = await apiFetch({
                path: eventId && mode === 'edit'
                    ? `/nemtly-booking/v1/events/${eventId}`
                    : '/nemtly-booking/v1/events',
                method: eventId && mode === 'edit' ? 'PUT' : 'POST',
                data: submitData,
            });

            setNotices([
                {
                    type: 'success',
                    message: mode === 'edit'
                        ? __('Event updated successfully.', 'nemtly-booking')
                        : __('Event created successfully.', 'nemtly-booking'),
                },
            ]);

            if (onSave) {
                onSave(response);
            }
        } catch (error) {
            setNotices([
                {
                    type: 'error',
                    message: error.message || __('Failed to save event.', 'nemtly-booking'),
                },
            ]);
        } finally {
            setIsSaving(false);
        }
    };

    if (isLoading) {
        return (
            <div style={{ textAlign: 'center', padding: '2rem' }}>
                <Spinner />
                <p>{__('Loading event data...', 'nemtly-booking')}</p>
            </div>
        );
    }

    return (
        <div className="nb-event-form nb-max-w-4xl nb-mx-auto">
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

            <Card>
                <CardHeader>
                    <h3>{mode === 'edit' ? __('Edit Event', 'nemtly-booking') : __('Event Details', 'nemtly-booking')}</h3>
                </CardHeader>
                <CardBody>
                    <div className="nb-form-row nb-mb-6">
                        <SelectControl
                            label={__('Event Type *', 'nemtly-booking')}
                            value={formData.event_type}
                            options={[
                                { label: __('Choose an event type...', 'nemtly-booking'), value: '', disabled: true },
                                ...Object.entries(eventTypes).map(([key, type]) => ({
                                    label: `${type.icon || '📅'} ${type.label}`,
                                    value: key,
                                }))
                            ]}
                            onChange={(value) => {
                                if (value) {
                                    handleInputChange('event_type', value);
                                    // Auto-apply event type defaults
                                    const selectedType = eventTypes[value];
                                    if (selectedType && mode === 'create') {
                                        handleInputChange('event_duration', selectedType.duration);
                                        handleInputChange('max_attendees', selectedType.max_attendees);
                                        handleInputChange('buffer_time', selectedType.buffer_time || 0);
                                        handleInputChange('booking_cutoff', selectedType.booking_cutoff || 2);
                                        handleInputChange('allow_waitlist', selectedType.allow_waitlist || false);

                                        // Show a notice about auto-configuration
                                        setNotices([{
                                            type: 'info',
                                            message: __(`Event configured as "${selectedType.label}". Settings have been auto-filled based on this type.`, 'nemtly-booking'),
                                        }]);
                                    }
                                }
                            }}
                            help={__('Select the type of event. This will pre-fill default settings like duration, attendees, and buffer time.', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                        {Object.keys(eventTypes).length === 0 && (
                            <div className="nb-text-sm nb-text-red-600 nb-mt-2">
                                {__('⚠️ Event types not loaded. Please check your settings.', 'nemtly-booking')}
                            </div>
                        )}
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <TextControl
                            label={__('Event Title *', 'nemtly-booking')}
                            value={formData.title}
                            onChange={(value) => handleInputChange('title', value)}
                            required
                            help={__('Enter a descriptive title for your event', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <TextareaControl
                            label={__('Event Description', 'nemtly-booking')}
                            value={formData.content}
                            onChange={(value) => handleInputChange('content', value)}
                            rows={5}
                            help={__('Detailed description of your event (HTML allowed)', 'nemtly-booking')}
                            __nextHasNoMarginBottom
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <div className="nb-featured-image-upload">
                            <label className="nb-block nb-text-sm nb-font-medium nb-text-gray-700 nb-mb-2">
                                {__('Featured Image', 'nemtly-booking')}
                            </label>

                            {formData.featured_image ? (
                                <div className="nb-image-preview nb-mb-4">
                                    <img
                                        src={formData.featured_image}
                                        alt={__('Event featured image', 'nemtly-booking')}
                                        className="nb-max-w-xs nb-rounded-lg nb-border nb-border-gray-200"
                                    />
                                    <div className="nb-mt-2 nb-flex nb-gap-2">
                                        <button
                                            type="button"
                                            className="nemtly-button-secondary"
                                            onClick={() => handleInputChange('featured_image', '')}
                                        >
                                            {__('Remove Image', 'nemtly-booking')}
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="nb-upload-area nb-border-2 nb-border-dashed nb-border-gray-300 nb-rounded-lg nb-p-6 nb-text-center nb-bg-gray-50 hover:nb-bg-gray-100 nb-transition-colors nb-cursor-pointer"
                                    onClick={() => {
                                        // Try WordPress media library first
                                        if (media) {
                                            openMediaUpload();
                                        } else {
                                            // Fallback to file input
                                            document.getElementById('featured-image-input').click();
                                        }
                                    }}>
                                    <svg className="nb-mx-auto nb-h-12 nb-w-12 nb-text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                                        <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                    <p className="nb-mt-2 nb-text-sm nb-text-gray-600">
                                        {__('Click to upload featured image', 'nemtly-booking')}
                                    </p>
                                    <p className="nb-mt-1 nb-text-xs nb-text-gray-500">
                                        {__('PNG, JPG, GIF up to 10MB', 'nemtly-booking')}
                                    </p>

                                    {/* Fallback file input for when media library is not available */}
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="nb-hidden"
                                        onChange={(e) => {
                                            const file = e.target.files[0];
                                            if (file) {
                                                const reader = new FileReader();
                                                reader.onload = (e) => {
                                                    handleInputChange('featured_image', e.target.result);
                                                };
                                                reader.readAsDataURL(file);
                                            }
                                        }}
                                        id="featured-image-input"
                                    />
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                        <TextControl
                            type="date"
                            label={__('Event Date *', 'nemtly-booking')}
                            value={formData.event_date}
                            onChange={(value) => handleInputChange('event_date', value)}
                            required
                            help={__('Date when the event will occur', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                        <TextControl
                            type="time"
                            label={__('Event Time *', 'nemtly-booking')}
                            value={formData.event_time}
                            onChange={(value) => handleInputChange('event_time', value)}
                            required
                            help={__('Start time of the event (24-hour format)', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                    </div>

                    <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                        <NumberControl
                            label={__('Duration (minutes)', 'nemtly-booking')}
                            value={formData.event_duration}
                            onChange={(value) => handleInputChange('event_duration', parseInt(value) || 60)}
                            min={15}
                            step={15}
                            help={__('Event duration in minutes', 'nemtly-booking')}
                            __next40pxDefaultSize
                        />
                        <TextControl
                            label={__('Location', 'nemtly-booking')}
                            value={formData.location}
                            onChange={(value) => handleInputChange('location', value)}
                            help={__('Where the event will take place', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                    </div>

                    <div className="nb-form-row nb-mb-6">
                        <SelectControl
                            label={__('Event Status', 'nemtly-booking')}
                            value={formData.status}
                            options={eventStatuses}
                            onChange={(value) => handleInputChange('status', value)}
                            help={__('Current status of this event', 'nemtly-booking')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                        />
                    </div>
                </CardBody>
            </Card>

            <div className="nb-mt-4">
                <Card>
                    <CardHeader>
                        <h3>{__('Recurrence Settings', 'nemtly-booking')}</h3>
                    </CardHeader>
                    <CardBody>
                        <ToggleControl
                            label={__('Enable Recurrence', 'nemtly-booking')}
                            checked={formData.is_recurring}
                            onChange={(value) => handleInputChange('is_recurring', value)}
                            help={__('Set this event to repeat on a schedule', 'nemtly-booking')}
                            __nextHasNoMarginBottom
                        />
                        {formData.is_recurring && (
                            <div className="nb-form-row nb-mb-6">
                                <SelectControl
                                    label={__('Recurrence Pattern', 'nemtly-booking')}
                                    value={formData.recurrence_pattern}
                                    options={recurrencePatterns}
                                    onChange={(value) => handleInputChange('recurrence_pattern', value)}
                                    help={__('How often this event repeats', 'nemtly-booking')}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                />
                            </div>
                        )}

                        {formData.is_recurring && (
                            <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                                <NumberControl
                                    label={__('Repeat Count', 'nemtly-booking')}
                                    value={formData.recurrence_count}
                                    onChange={(value) => handleInputChange('recurrence_count', parseInt(value) || 1)}
                                    min={1}
                                    max={365}
                                    help={__('Number of times to repeat', 'nemtly-booking')}
                                    __next40pxDefaultSize
                                />
                                <TextControl
                                    type="date"
                                    label={__('End Date (optional)', 'nemtly-booking')}
                                    value={formData.recurrence_end}
                                    onChange={(value) => handleInputChange('recurrence_end', value)}
                                    help={__('Stop repeating after this date', 'nemtly-booking')}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                />
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            <div className="nb-mt-4">
                <Card>
                    <CardHeader>
                        <h3>{__('Booking Settings', 'nemtly-booking')}</h3>
                    </CardHeader>
                    <CardBody>
                        <div className="nb-form-row nb-mb-6">
                            <NumberControl
                                label={__('Price ($)', 'nemtly-booking')}
                                value={formData.price}
                                onChange={(value) => handleInputChange('price', parseFloat(value) || 0.00)}
                                min={0}
                                step={0.01}
                                help={__('Event price in USD. Set to 0.00 for free events.', 'nemtly-booking')}
                                __next40pxDefaultSize
                            />
                        </div>

                        <div className="nb-form-row nb-form-columns nb-mb-6 nb-grid nb-grid-cols-1 md:nb-grid-cols-3 nb-gap-4">
                            <NumberControl
                                label={__('Maximum Attendees', 'nemtly-booking')}
                                value={formData.max_attendees}
                                onChange={(value) => handleInputChange('max_attendees', parseInt(value) || 0)}
                                min={0}
                                help={__('0 = unlimited attendees', 'nemtly-booking')}
                                __next40pxDefaultSize
                            />
                            <NumberControl
                                label={__('Booking Cutoff (hours)', 'nemtly-booking')}
                                value={formData.booking_cutoff}
                                onChange={(value) => handleInputChange('booking_cutoff', parseInt(value) || 0)}
                                min={0}
                                help={__('Stop bookings X hours before event', 'nemtly-booking')}
                                __next40pxDefaultSize
                            />
                            <NumberControl
                                label={__('Buffer Time (minutes)', 'nemtly-booking')}
                                value={formData.buffer_time}
                                onChange={(value) => handleInputChange('buffer_time', parseInt(value) || 0)}
                                min={0}
                                step={5}
                                help={__('Time gap between bookings', 'nemtly-booking')}
                                __next40pxDefaultSize
                            />
                        </div>

                        <div className="nb-form-row nb-mb-6">
                            <ToggleControl
                                label={__('Allow Waitlist', 'nemtly-booking')}
                                checked={formData.allow_waitlist}
                                onChange={(value) => handleInputChange('allow_waitlist', value)}
                                help={__('Enable waitlist when event is full', 'nemtly-booking')}
                                __nextHasNoMarginBottom
                            />
                        </div>
                    </CardBody>
                </Card>
            </div>

            <div className="nb-form-actions nb-flex nb-gap-2 nb-mt-8 nb-pt-4 nb-border-t nb-border-gray-200">
                <button
                    type="button"
                    className="nemtly-button-primary"
                    onClick={() => handleSubmit(false)}
                    disabled={isSaving}
                >
                    {isSaving ? __('Saving...', 'nemtly-booking') : (
                        mode === 'edit'
                            ? __('Update Event', 'nemtly-booking')
                            : __('Create Event', 'nemtly-booking')
                    )}
                </button>
            </div>
        </div>
    );
};

export default EventForm;