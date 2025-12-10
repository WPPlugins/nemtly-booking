import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import Header from './Header';
import EventList from './EventList';
import CreateEventForm from './CreateEventForm';
import EditEventForm from './EditEventForm';

const EventsApp = () => {
    const [currentRoute, setCurrentRoute] = useState('');
    const [eventId, setEventId] = useState(null);

    // Parse hash route
    const parseRoute = () => {
        const hash = window.location.hash.slice(1); // Remove #

        if (!hash || hash === '/' || hash === '/events') {
            return { route: 'list', id: null };
        }

        if (hash === '/events/new') {
            return { route: 'create', id: null };
        }

        // Match /events/123 pattern
        const editMatch = hash.match(/^\/events\/(\d+)$/);
        if (editMatch) {
            return { route: 'edit', id: parseInt(editMatch[1]) };
        }

        // Default to list for unknown routes
        return { route: 'list', id: null };
    };

    // Update route state when hash changes
    useEffect(() => {
        const handleHashChange = () => {
            const { route, id } = parseRoute();
            setCurrentRoute(route);
            setEventId(id);
        };

        // Set initial route
        handleHashChange();

        // Listen for hash changes
        window.addEventListener('hashchange', handleHashChange);

        return () => {
            window.removeEventListener('hashchange', handleHashChange);
        };
    }, []);

    // Navigation functions
    const navigateToList = () => {
        window.location.hash = '#/events';
    };

    const navigateToCreate = () => {
        window.location.hash = '#/events/new';
    };

    const navigateToEdit = (id) => {
        window.location.hash = `#/events/${id}`;
    };

    // Handle successful create
    const handleEventCreated = (event) => {
        // Redirect to list with success state
        navigateToList();
        // TODO: Add success toast notification
    };

    // Handle successful edit
    const handleEventUpdated = (event) => {
        // Redirect to list with success state
        navigateToList();
        // TODO: Add success toast notification
    };

    // Render current view
    const renderCurrentView = () => {
        switch (currentRoute) {
            case 'create':
                return (
                    <>
                        <Header
                            version={nemtlyCreateEvent?.version || ''}
                            heading={__('Create New Event', 'nemtly-booking')}
                            subheading={__('Fill in the details below to create a new event', 'nemtly-booking')}
                        />
                        <CreateEventForm
                            onSave={handleEventCreated}
                            onCancel={navigateToList}
                        />
                    </>
                );

            case 'edit':
                return (
                    <>
                        <Header
                            version={nemtlyCreateEvent?.version || ''}
                            heading={__('Edit Event', 'nemtly-booking')}
                            subheading={__('Update the event details below', 'nemtly-booking')}
                        />
                        <EditEventForm
                            eventId={eventId}
                            onSave={handleEventUpdated}
                            onCancel={navigateToList}
                        />
                    </>
                );

            case 'list':
            default:
                return (
                    <>
                        <Header
                            version={nemtlyCreateEvent?.version || ''}
                            heading={__('Events', 'nemtly-booking')}
                            subheading={__('Manage your events and bookings', 'nemtly-booking')}
                        />
                        <EventList
                            onCreateNew={navigateToCreate}
                            onEditEvent={navigateToEdit}
                        />
                    </>
                );
        }
    };

    return (
        <div className="nb-events-app">
            {renderCurrentView()}
        </div>
    );
};

export default EventsApp; 