/**
 * DESCRIPTION: Book Now button block - modern CTA button for event bookings
 */
import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

registerBlockType('nemtly/book-now-button', {
    apiVersion: 3,
    title: __('Book Now Button', 'nemtly-booking'),
    description: __('A call-to-action button to book an event', 'nemtly-booking'),
    category: 'nemtly',
    icon: 'button',
    supports: {
        html: false,
        color: {
            text: true,
            background: true,
        },
        typography: {
            fontSize: true,
        },
    },
    usesContext: ['postId', 'postType'],
    attributes: {
        buttonText: {
            type: 'string',
            default: __('Book Now', 'nemtly-booking'),
        },
    },

    edit: function Edit({ attributes, setAttributes, context }) {
        const { postId, postType } = context;
        const { buttonText } = attributes;

        if (!postId || postType !== 'nemtly_event') {
            return (
                <div className="nemtly-book-now-button-placeholder">
                    {__('This block only works inside event query loops', 'nemtly-booking')}
                </div>
            );
        }

        return (
            <button
                className="nemtly-book-now-button"
                onClick={() => {
                    // Trigger booking modal - will be handled by frontend script
                    document.dispatchEvent(
                        new CustomEvent('nemtly-open-booking-modal', {
                            detail: { eventId: postId },
                        })
                    );
                }}
            >
                {buttonText}
            </button>
        );
    },

    save: function Save() {
        return null;
    },
});
