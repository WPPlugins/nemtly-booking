/**
 * DESCRIPTION: Event Date block - displays event date in a modern format
 */
import { registerBlockType } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

registerBlockType('nemtly/event-date', {
    apiVersion: 3,
    title: __('Event Date', 'nemtly-booking'),
    description: __('Display the event date', 'nemtly-booking'),
    category: 'nemtly',
    icon: 'calendar-alt',
    supports: {
        html: false,
        color: {
            text: true,
            background: false,
        },
        typography: {
            fontSize: true,
        },
    },
    usesContext: ['postId', 'postType'],

    edit: function Edit({ context }) {
        const { postId, postType } = context;
        const eventDate = useSelect((select) => {
            if (!postId || postType !== 'nemtly_event') return null;
            return select('core').getEditedPostAttribute('meta')?.nemtly_event_date;
        }, [postId, postType]);

        if (!eventDate) {
            return null;
        }

        const date = new Date(eventDate);
        const formattedDate = date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        });

        return (
            <div className="nemtly-event-date">
                <time dateTime={eventDate}>{formattedDate}</time>
            </div>
        );
    },

    save: function Save() {
        return null;
    },
});
