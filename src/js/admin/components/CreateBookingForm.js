/**
 * WordPress dependencies
 */
import {useState, useEffect} from '@wordpress/element';
import {__} from '@wordpress/i18n';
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
 * Create Booking Form component
 *
 * @param {Object}   props
 * @param {Function} props.onSave   Callback when booking is created.
 * @param {Function} props.onCancel Callback when form is cancelled.
 * @return {JSX.Element} The CreateBookingForm component.
 */
const CreateBookingForm = ( {onSave, onCancel} ) => {
    const [formData, setFormData] = useState( {
        event_id: '',
        attendee_name: '',
        attendee_email: '',
        attendee_phone: '',
        booking_date: '',
        booking_start: '',
        booking_end: '',
        booking_status: 'pending',
        booking_meta: {}
    } );
    const [events, setEvents] = useState( [] );
    const [selectedEvent, setSelectedEvent] = useState( null );
    const [isLoading, setIsLoading] = useState( false );
    const [isSaving, setIsSaving] = useState( false );
    const [notices, setNotices] = useState( [] );

    // Booking status options
    const statusOptions = [
        {label: __( 'Pending', 'nemtly-booking' ), value: 'pending'},
        {label: __( 'Confirmed', 'nemtly-booking' ), value: 'confirmed'},
        {label: __( 'Cancelled', 'nemtly-booking' ), value: 'cancelled'}
    ];

    // Load available events
    useEffect( () => {
        loadEvents();
    }, [] );

    /**
     * Load available events from API
     */
    const loadEvents = async () => {
        try {
            setIsLoading( true );
            const response = await apiFetch( {
                path: '/nemtly-booking/v1/events?per_page=100&status=publish'
            } );

            if (response.success && response.result) {
                setEvents( Array.isArray( response.result ) ? response.result : [] );
            } else {
                throw new Error( response.message || __( 'Failed to load events.', 'nemtly-booking' ) );
            }
        } catch (error) {
            console.error( 'Error loading events:', error );
            setNotices( [{
                type: 'error',
                message: error.message || __( 'Failed to load events.', 'nemtly-booking' )
            }] );
        } finally {
            setIsLoading( false );
        }
    };

    /**
     * Handle form input changes
     *
     * @param {string} field The field name.
     * @param {*}      value The new value.
     */
    const handleInputChange = ( field, value ) => {
        if (field === 'event_id') {
            const event = events.find( e => e.id.toString() === value );
            setSelectedEvent( event );

            if (event) {
                // Pre-fill booking date and time from event data
                const eventDate = event.event_date ? event.event_date.split( ' ' )[0] : '';
                const startTime = event.event_time ? event.event_time.replace( /:00$/, '' ) : '';
                const endTime = event.end_time ? event.end_time.replace( /:00$/, '' ) : '';

                setFormData( prev => ( {
                    ...prev,
                    [field]: value,
                    booking_date: eventDate,
                    booking_start: startTime,
                    booking_end: endTime
                } ) );
            } else {
                setFormData( prev => ( {
                    ...prev,
                    [field]: value,
                    booking_date: '',
                    booking_start: '',
                    booking_end: ''
                } ) );
            }
        } else {
            setFormData( prev => ( {
                ...prev,
                [field]: value
            } ) );
        }
    };

    /**
     * Validate form data
     *
     * @return {Array} Array of validation errors.
     */
    const validateForm = () => {
        const errors = [];

        if (!formData.event_id) {
            errors.push( __( 'Please select an event.', 'nemtly-booking' ) );
        }

        if (!formData.attendee_name.trim()) {
            errors.push( __( 'Attendee name is required.', 'nemtly-booking' ) );
        }

        if (!formData.attendee_email.trim()) {
            errors.push( __( 'Attendee email is required.', 'nemtly-booking' ) );
        } else if (!isValidEmail( formData.attendee_email )) {
            errors.push( __( 'Please enter a valid email address.', 'nemtly-booking' ) );
        }

        if (!formData.booking_date) {
            errors.push( __( 'Booking date is required.', 'nemtly-booking' ) );
        }

        return errors;
    };

    /**
     * Validate email format
     *
     * @param {string} email Email to validate.
     * @return {boolean} True if email is valid.
     */
    const isValidEmail = ( email ) => {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test( email );
    };

    /**
     * Handle form submission
     */
    const handleSubmit = async () => {
        const errors = validateForm();
        if (errors.length > 0) {
            setNotices( errors.map( error => ( {
                type: 'error',
                message: error
            } ) ) );
            return;
        }

        try {
            setIsSaving( true );
            setNotices( [] );

            const response = await apiFetch( {
                path: '/nemtly-booking/v1/bookings',
                method: 'POST',
                data: formData
            } );

            if (response.success) {
                setNotices( [{
                    type: 'success',
                    message: __( 'Booking created successfully.', 'nemtly-booking' )
                }] );

                if (onSave) {
                    onSave( response.result );
                }
            } else {
                throw new Error( response.message || __( 'Failed to create booking.', 'nemtly-booking' ) );
            }
        } catch (error) {
            console.error( 'Error creating booking:', error );
            setNotices( [{
                type: 'error',
                message: error.message || __( 'Failed to create booking.', 'nemtly-booking' )
            }] );
        } finally {
            setIsSaving( false );
        }
    };

    /**
     * Format date for display
     *
     * @param {string} dateString The date string to format.
     * @return {string} Formatted date string.
     */
    const formatDisplayDate = ( dateString ) => {
        if (!dateString) return '';
        const date = new Date( dateString );
        return date.toLocaleDateString( 'en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        } );
    };

    /**
     * Format time for display
     *
     * @param {string} timeString The time string to format (HH:mm).
     * @return {string} Formatted time string (e.g., 10:00 AM).
     */
    const formatDisplayTime = ( timeString ) => {
        if (!timeString) return '';
        const [hours, minutes] = timeString.split( ':' );
        const date = new Date();
        date.setHours( hours );
        date.setMinutes( minutes );
        return date.toLocaleTimeString( 'en-US', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true
        } );
    };

    if (isLoading) {
        return (
            <div style={{textAlign: 'center', padding: '2rem'}}>
                <Spinner/>
                <p>{__( 'Loading events...', 'nemtly-booking' )}</p>
            </div>
        );
    }

    // Prepare event options for select
    const eventOptions = [
        {label: __( 'Select an event...', 'nemtly-booking' ), value: ''},
        ...events.map( event => ( {
            label: event.title?.rendered || event.title || `Event #${event.id}`,
            value: event.id.toString()
        } ) )
    ];

    return (
        <div className="nb-create-booking-form nb-max-w-4xl nb-mx-auto">
            {notices.map( ( notice, index ) => (
                <Notice
                    key={index}
                    status={notice.type}
                    onRemove={() => setNotices( prev => prev.filter( ( _, i ) => i !== index ) )}
                >
                    {notice.message}
                </Notice>
            ) )}

            <Card>
                <CardHeader>
                    <h2>{__( 'Booking Details', 'nemtly-booking' )}</h2>
                </CardHeader>
                <CardBody>
                    <div className="nb-form-row">
                        <SelectControl
                            label={__( 'Event', 'nemtly-booking' )}
                            value={formData.event_id}
                            options={eventOptions}
                            onChange={( value ) => handleInputChange( 'event_id', value )}
                            required
                        />
                    </div>

                    <div className="nb-form-row">
                        <TextControl
                            label={__( 'Attendee Name', 'nemtly-booking' )}
                            value={formData.attendee_name}
                            onChange={( value ) => handleInputChange( 'attendee_name', value )}
                            required
                        />
                    </div>

                    <div className="nb-form-row">
                        <TextControl
                            label={__( 'Attendee Email', 'nemtly-booking' )}
                            type="email"
                            value={formData.attendee_email}
                            onChange={( value ) => handleInputChange( 'attendee_email', value )}
                            required
                        />
                    </div>

                    <div className="nb-form-row">
                        <TextControl
                            label={__( 'Attendee Phone', 'nemtly-booking' )}
                            value={formData.attendee_phone}
                            onChange={( value ) => handleInputChange( 'attendee_phone', value )}
                        />
                    </div>

                    <div className="nb-form-row">
                        <div className="nb-flex nb-items-center nb-gap-4">
                            <div>
                                <TextControl
                                    label={__( 'Booking Date', 'nemtly-booking' )}
                                    type="date"
                                    value={formData.booking_date}
                                    onChange={( value ) => handleInputChange( 'booking_date', value )}
                                    required
                                />
                            </div>
                            {selectedEvent && (
                                <div className="nb-text-sm">
                                    <div
                                        className="nb-font-medium nb-text-gray-700">{__( 'Event Date', 'nemtly-booking' )}</div>
                                    <div className="nb-text-orange-600">
                                        {formatDisplayDate( selectedEvent.event_date )} {selectedEvent.end_date && selectedEvent.end_date !== selectedEvent.event_date ? `${__( 'to', 'nemtly-booking' )} ${formatDisplayDate( selectedEvent.end_date )}` : ''}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="nb-form-row">
                        <div className="nb-flex nb-items-center nb-gap-4">
                            <div>
                                <TextControl
                                    label={__( 'Start Time', 'nemtly-booking' )}
                                    type="time"
                                    value={formData.booking_start}
                                    onChange={( value ) => handleInputChange( 'booking_start', value )}
                                />
                            </div>
                            {selectedEvent && selectedEvent.event_time && (
                                <div className="nb-mt-6 nb-text-sm">
                                    <div
                                        className="nb-font-medium nb-text-gray-700">{__( 'Event Time', 'nemtly-booking' )}</div>
                                    <div className="nb-text-orange-600">
                                        {__( 'From', 'nemtly-booking' )} {formatDisplayTime( selectedEvent.event_time )} {selectedEvent.end_time && selectedEvent.end_time !== selectedEvent.event_time ? `${__( 'to', 'nemtly-booking' )} ${formatDisplayTime( selectedEvent.end_time )}` : ''}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="nb-form-row">
                        <TextControl
                            label={__( 'End Time', 'nemtly-booking' )}
                            type="time"
                            value={formData.booking_end}
                            onChange={( value ) => handleInputChange( 'booking_end', value )}
                        />
                    </div>

                    <div className="nb-form-row">
                        <SelectControl
                            label={__( 'Status', 'nemtly-booking' )}
                            value={formData.booking_status}
                            options={statusOptions}
                            onChange={( value ) => handleInputChange( 'booking_status', value )}
                        />
                    </div>

                    <div className="nb-form-row">
                        <TextareaControl
                            label={__( 'Additional Notes', 'nemtly-booking' )}
                            value={formData.booking_meta?.notes || ''}
                            onChange={( value ) => handleInputChange( 'booking_meta', {
                                ...formData.booking_meta,
                                notes: value
                            } )}
                            rows={4}
                        />
                    </div>

                    <div className="nb-form-actions">
                        <Button
                            isPrimary
                            onClick={handleSubmit}
                            isBusy={isSaving}
                            disabled={isSaving}
                        >
                            {isSaving ? __( 'Creating...', 'nemtly-booking' ) : __( 'Create Booking', 'nemtly-booking' )}
                        </Button>
                        <Button
                            isSecondary
                            onClick={onCancel}
                            disabled={isSaving}
                        >
                            {__( 'Cancel', 'nemtly-booking' )}
                        </Button>
                    </div>
                </CardBody>
            </Card>
        </div>
    );
};

export default CreateBookingForm;