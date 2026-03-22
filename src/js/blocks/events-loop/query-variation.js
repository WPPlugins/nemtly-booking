/**
 * WordPress dependencies
 */
import { registerBlockVariation } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

registerBlockVariation('core/query', {
    name: 'nemtly/events',
    title: __('Nemtly Events', 'nemtly-booking'),
    description: __('Display a modern grid of upcoming events.', 'nemtly-booking'),
    icon: 'calendar-alt',
    attributes: {
        query: {
            postType: 'nemtly_event',
            perPage: 6,
            offset: 0,
            order: 'asc',
            orderBy: 'meta_value',
            metaKey: 'nemtly_event_date',
        },
        displayLayout: {
            type: 'flex',
            columns: 3,
        },
    },
    innerBlocks: [
        [
            'core/post-template',
            {},
            [
                ['core/post-featured-image', { isLink: true, height: '200px' }],
                ['nemtly/event-date', { showTime: true, showIcon: true }],
                ['core/post-title', { isLink: true, level: 3 }],
                ['core/post-excerpt'],
                ['nemtly/price'],
                ['nemtly/booking-trigger', { text: 'Book Now' }],
            ],
        ],
        ['core/query-pagination'],
        ['core/query-no-results'],
    ],
    scope: ['inserter'],
    isActive: (blockAttributes, variationAttributes) => {
        // Active if postType matches 'nemtly_event'
        return blockAttributes.query?.postType === 'nemtly_event';
    },
});
