import { __ } from '@wordpress/i18n';
import EventForm from './EventForm';

const CreateEventForm = ({ onSave, onCancel }) => {
    const handleEventSaved = (event) => {
        if (onSave) {
            onSave(event);
        }
    };

    return (
        <div className="nb-create-event-form">
            <div className="nb-form-header nb-p-6 nb-bg-white nb-border-b">
                <div className="nb-flex nb-justify-between nb-items-center">
                    <div>
                        <h3 className="nb-text-lg nb-font-semibold nb-m-0">
                            {__('Create New Event', 'nemtly-booking')}
                        </h3>
                        <p className="nb-text-sm nb-text-gray-600 nb-m-0 nb-mt-1">
                            {__('Fill in the information below to create your event. All fields marked with * are required.', 'nemtly-booking')}
                        </p>
                    </div>
                    {onCancel && (
                        <button
                            type="button"
                            className="nemtly-button-secondary"
                            onClick={onCancel}
                        >
                            {__('Cancel', 'nemtly-booking')}
                        </button>
                    )}
                </div>
            </div>

            <div className="nb-form-content nb-p-6">
                <EventForm
                    mode="create"
                    onSave={handleEventSaved}
                    initialData={{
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
                        event_type: '',  // Empty string forces user to choose
                        buffer_time: 0,
                        featured_image: '',
                        price: 0.00
                    }}
                />
            </div>
        </div>
    );
};

export default CreateEventForm;