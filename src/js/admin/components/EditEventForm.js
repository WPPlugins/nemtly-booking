import { __ } from '@wordpress/i18n';
import EventForm from './EventForm';

const EditEventForm = ({ eventId, onSave, onCancel }) => {
    const handleEventSaved = (event) => {
        if (onSave) {
            onSave(event);
        }
    };

    return (
        <div className="nb-edit-event-form">
            <div className="nb-form-header nb-p-6">
                <div className="nb-flex nb-justify-between nb-items-center">
                    <div>
                        <h3 className="nb-text-lg nb-font-semibold nb-m-0">
                            {__('Edit Event Details', 'nemtly-booking')}
                        </h3>
                        <p className="nb-text-sm nb-text-gray-600 nb-m-0 nb-mt-1">
                            {__('Update the event information below. All fields marked with * are required.', 'nemtly-booking')}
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
                    mode="edit"
                    eventId={eventId}
                    onSave={handleEventSaved}
                />
            </div>
        </div>
    );
};

export default EditEventForm;