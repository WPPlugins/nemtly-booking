/**
 * Edit component
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl, TextControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';

export default function Edit({ attributes, setAttributes, context }) {
    const { format, showTime, showIcon } = attributes;
    const blockProps = useBlockProps({
        className: 'nemtly-event-date',
    });

    // In a real edit view, we might try to fetch the actual post meta,
    // but for atomic blocks, a placeholder usually suffices if we lack context.
    // However, if we have context.postId, we could use `useEntityProp` to fetch meta.
    // implementing basic placeholder for now.

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Settings', 'nemtly-booking')}>
                    <TextControl
                        label={__('Date Format', 'nemtly-booking')}
                        value={format}
                        onChange={(value) => setAttributes({ format: value })}
                        help={__('Enter a PHP date format string (e.g. F j, Y). Leave empty for system default.', 'nemtly-booking')}
                    />
                    <ToggleControl
                        label={__('Show Time', 'nemtly-booking')}
                        checked={showTime}
                        onChange={(value) => setAttributes({ showTime: value })}
                    />
                    <ToggleControl
                        label={__('Show Icon', 'nemtly-booking')}
                        checked={showIcon}
                        onChange={(value) => setAttributes({ showIcon: value })}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {showIcon && (
                    <svg className="nb-w-5 nb-h-5 nb-mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fillRule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clipRule="evenodd" />
                    </svg>
                )}
                <span className="nemtly-date-preview">
                    {__('Jan 1, 2026', 'nemtly-booking')}
                </span>
                {showTime && (
                    <>
                        <span className="nemtly-event-time-separator"> | </span>
                        <span className="nemtly-time-preview">
                            {__('12:00 PM', 'nemtly-booking')}
                        </span>
                    </>
                )}
            </div>
        </>
    );
}
