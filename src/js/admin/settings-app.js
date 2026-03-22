import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    Panel,
    PanelBody,
    TextControl,
    SelectControl,
    ToggleControl,
    TextareaControl,
    CheckboxControl,
    Button,
    Notice,
    Spinner,
    Card,
    CardBody,
    CardHeader,
    Flex,
    FlexBlock,
    FlexItem,
    __experimentalHeading as Heading,
    __experimentalDivider as Divider,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import Header from './components/Header';

/**
 * Settings App Component
 *
 * Main component for managing plugin settings
 */
function SettingsApp() {
    const [settings, setSettings] = useState({});
    const [eventTypes, setEventTypes] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [notices, setNotices] = useState([]);
    const [activeTab, setActiveTab] = useState('email');

    // Load initial data
    useEffect(() => {
        loadData();
    }, []);

    /**
     * Load settings and event types from API
     */
    const loadData = async () => {
        setIsLoading(true);
        try {
            const [settingsResponse, eventTypesResponse] = await Promise.all([
                apiFetch({ path: '/nemtly-booking/v1/settings' }),
                apiFetch({ path: '/nemtly-booking/v1/settings/event-types' }),
            ]);

            if (settingsResponse && settingsResponse.success) {
                setSettings(settingsResponse.data || settingsResponse);
            }

            if (eventTypesResponse && eventTypesResponse.success) {
                setEventTypes(eventTypesResponse.data || eventTypesResponse);
            }
        } catch (error) {
            addNotice(__('Failed to load settings', 'nemtly-booking'), 'error');
        } finally {
            setIsLoading(false);
        }
    };

    /**
     * Save settings
     */
    const saveSettings = async () => {
        setIsSaving(true);
        try {
            const response = await apiFetch({
                path: '/nemtly-booking/v1/settings',
                method: 'POST',
                data: settings,
            });

            if (response && response.success) {
                addNotice(__('Settings saved successfully', 'nemtly-booking'), 'success');
                setSettings(response.data || response);
            } else {
                addNotice(__('Failed to save settings', 'nemtly-booking'), 'error');
            }
        } catch (error) {
            addNotice(__('Failed to save settings', 'nemtly-booking'), 'error');
        } finally {
            setIsSaving(false);
        }
    };

    /**
     * Add notice message
     */
    const addNotice = (message, type = 'info') => {
        const notice = { message, type, id: Date.now() };
        setNotices(prev => [...prev, notice]);

        // Auto-remove notice after 4 seconds
        setTimeout(() => {
            setNotices(prev => prev.filter(n => n.id !== notice.id));
        }, 4000);
    };

    /**
     * Update setting value
     */
    const updateSetting = (key, value) => {
        setSettings(prev => ({
            ...prev,
            [key]: value
        }));
    };

    /**
     * Remove notice
     */
    const removeNotice = (noticeId) => {
        setNotices(prev => prev.filter(n => n.id !== noticeId));
    };

    if (isLoading) {
        return (
            <div className="nemtly-booking-settings-loading">
                <Spinner />
                <p>{__('Loading settings...', 'nemtly-booking')}</p>
            </div>
        );
    }

    return (
        <div className="nb-settings-app">
            {/* Header */}
            <Header
                version={nemtlySettings?.version || ''}
                heading={__('Settings', 'nemtly-booking')}
                subheading={__('Configure email notifications, availability settings, and event types', 'nemtly-booking')}
            />

            {/* Notices */}
            <div className="nb-max-w-7xl nb-mx-auto nb-p-6">
                <div className="nb-space-y-3 nb-mb-8">
                    {notices.map(notice => (
                        <Notice
                            key={notice.id}
                            status={notice.type}
                            onRemove={() => removeNotice(notice.id)}
                            isDismissible
                            className="nb-rounded-lg"
                        >
                            {notice.message}
                        </Notice>
                    ))}
                </div>

                {/* Modern Tab Navigation */}
                <div className="nb-mb-8">
                    <div className="nb-border-b nb-border-slate-200">
                        <nav className="nb-flex nb-space-x-8" aria-label="Settings tabs">
                            {[
                                { id: 'email', label: __('Email Settings', 'nemtly-booking'), icon: '' },
                                { id: 'payment', label: __('Payment', 'nemtly-booking'), icon: '' },
                                { id: 'availability', label: __('Availability', 'nemtly-booking'), icon: '' },
                                { id: 'event-types', label: __('Event Types', 'nemtly-booking'), icon: '' }
                            ].map(tab => (
                                <button
                                    key={tab.id}
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`nb-flex nb-items-center nb-gap-2 nb-py-3 nb-px-1 nb-border-b-2 nb-font-medium nb-text-sm nb-transition-colors nb-duration-200 ${activeTab === tab.id
                                            ? 'nb-border-slate-600 nb-text-slate-600'
                                            : 'nb-border-transparent nb-text-slate-500 hover:nb-text-slate-700 hover:nb-border-slate-300'
                                        }`}
                                >
                                    <span>{tab.label}</span>
                                </button>
                            ))}
                        </nav>
                    </div>
                </div>

                {/* Tab Content */}
                <div className="nb-settings-content">
                    {activeTab === 'email' && (
                        <EmailSettings
                            settings={settings}
                            updateSetting={updateSetting}
                        />
                    )}

                    {activeTab === 'payment' && (
                        <PaymentSettings
                            settings={settings}
                            updateSetting={updateSetting}
                            addNotice={addNotice}
                        />
                    )}

                    {activeTab === 'availability' && (
                        <AvailabilitySettings
                            settings={settings}
                            updateSetting={updateSetting}
                        />
                    )}

                    {activeTab === 'event-types' && (
                        <EventTypesSettings
                            eventTypes={eventTypes}
                            onRefresh={loadData}
                            addNotice={addNotice}
                        />
                    )}
                </div>

                {/* Save Button */}
                {activeTab !== 'event-types' && (
                    <div className="nb-mt-8 nb-pt-6 nb-border-t nb-border-slate-200">
                        <div className="nb-flex nb-items-center nb-justify-between">
                            <div className="nb-text-sm nb-text-slate-500">
                                {__('Click save to apply your changes', 'nemtly-booking')}
                            </div>
                            <Button
                                onClick={saveSettings}
                                isBusy={isSaving}
                                disabled={isSaving}
                                className="nb-settings-button-primary nb-px-6 nb-py-2.5 nb-text-white"
                            >
                                {isSaving ? __('Saving...', 'nemtly-booking') : __('Save Settings', 'nemtly-booking')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

/**
 * Payment Settings Component
 */
function PaymentSettings({ settings, updateSetting, addNotice }) {
    const currencyOptions = [
        { label: 'USD - US Dollar', value: 'USD' },
        { label: 'EUR - Euro', value: 'EUR' },
        { label: 'GBP - British Pound', value: 'GBP' },
        { label: 'CAD - Canadian Dollar', value: 'CAD' },
        { label: 'AUD - Australian Dollar', value: 'AUD' },
        { label: 'JPY - Japanese Yen', value: 'JPY' },
    ];

    const paymentGatewayOptions = [
        { label: 'Stripe', value: 'stripe' },
    ];

    return (
        <div className="nb-space-y-6">
            {/* Stripe Settings Card */}
            <Card className="nb-border nb-border-slate-200 nb-shadow-sm">
                <CardHeader className="nb-bg-slate-50">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Payment Settings', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Configure settings for accepting payments', 'nemtly-booking')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardBody className="nb-space-y-6">

                    <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                        <SelectControl
                            label={__('Currency', 'nemtly-booking')}
                            value={settings.currency || 'USD'}
                            options={currencyOptions}
                            onChange={(value) => updateSetting('currency', value)}
                            help={__('Default currency for payments', 'nemtly-booking')}
                        />
                    </div>

                    <div className="nb-space-y-4">
                        <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Payment methods', 'nemtly-booking')}</h4>
                        <p className="nb-text-sm nb-text-slate-500">
                            {__('Choose which payment options to offer on the booking form. Manual payment (e.g. bank transfer, cash) creates a pending booking until you mark it as paid in Bookings.', 'nemtly-booking')}
                        </p>
                        <ToggleControl
                            label={__('Accept Stripe (card payments)', 'nemtly-booking')}
                            checked={settings.accept_stripe !== false}
                            onChange={(value) => updateSetting('accept_stripe', value)}
                            help={__('When disabled, only manual payment is used if enabled below.', 'nemtly-booking')}
                        />
                        <ToggleControl
                            label={__('Accept manual/offline payment', 'nemtly-booking')}
                            checked={settings.accept_manual_payment || false}
                            onChange={(value) => updateSetting('accept_manual_payment', value)}
                            help={__('Allow customers to choose bank transfer, cash, or invoice. You mark these as paid in Bookings.', 'nemtly-booking')}
                        />
                        {(settings.accept_manual_payment || false) && (
                            <div className="nb-space-y-3 nb-pl-4 nb-border-l-2 nb-border-slate-200">
                                <TextControl
                                    label={__('Manual payment option label', 'nemtly-booking')}
                                    value={settings.manual_payment_label || ''}
                                    onChange={(value) => updateSetting('manual_payment_label', value)}
                                    placeholder={__('e.g. Bank transfer / Invoice', 'nemtly-booking')}
                                    help={__('Label shown on the booking form for the manual payment option.', 'nemtly-booking')}
                                />
                                <TextareaControl
                                    label={__('Manual payment instructions', 'nemtly-booking')}
                                    value={settings.manual_payment_instructions || ''}
                                    onChange={(value) => updateSetting('manual_payment_instructions', value)}
                                    placeholder={__('e.g. Pay to account X. Use booking reference as payment reference.', 'nemtly-booking')}
                                    help={__('Shown to the customer after they choose manual payment.', 'nemtly-booking')}
                                    rows={4}
                                />
                            </div>
                        )}
                    </div>

                    <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                        <SelectControl
                            label={__('Select Payment Gateway', 'nemtly-booking')}
                            value={settings.payment_gateway || 'stripe'}
                            options={paymentGatewayOptions}
                            onChange={(value) => updateSetting('payment_gateway', value)}
                            help={__('Select the payment gateway to use', 'nemtly-booking')}
                        />
                    </div>

                    <Divider />

                    <div className="nb-space-y-4">
                        <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Stripe API Keys', 'nemtly-booking')}</h4>
                        <p className="nb-text-sm nb-text-slate-500 nb-mb-4">
                            {__('You can find these keys in your Stripe Dashboard under Developers > API Keys.', 'nemtly-booking')}
                        </p>

                        <TextControl
                            label={__('Publishable Key', 'nemtly-booking')}
                            value={settings.stripe_publishable_key || ''}
                            onChange={(value) => updateSetting('stripe_publishable_key', value)}
                            placeholder="pk_test_..."
                            help={__('Starts with pk_', 'nemtly-booking')}
                        />

                        <TextControl
                            label={__('Secret Key', 'nemtly-booking')}
                            value={settings.stripe_secret_key || ''}
                            onChange={(value) => updateSetting('stripe_secret_key', value)}
                            type="password"
                            placeholder="sk_test_..."
                            help={__('Starts with sk_ or rk_', 'nemtly-booking')}
                        />
                    </div>

                    <Divider />

                    <div className="nb-space-y-4">
                        <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Webhook Configuration', 'nemtly-booking')}</h4>
                        <p className="nb-text-sm nb-text-slate-500 nb-mb-4">
                            {__('Webhooks are required to update booking status after payment. Add the endpoint URL in Stripe Dashboard (Developers → Webhooks → Add endpoint), then paste the signing secret below.', 'nemtly-booking')}
                        </p>

                        <div className="nb-flex nb-gap-2 nb-items-end nb-flex-wrap nb-gap-y-2">
                            <FlexBlock className="nb-min-w-0 nb-flex-1">
                                <TextControl
                                    label={__('Webhook endpoint URL', 'nemtly-booking')}
                                    value={settings.stripe_webhook_url || ''}
                                    disabled
                                    help={__('Copy this URL and add it as an endpoint in Stripe. Subscribe to payment_intent.succeeded and payment_intent.payment_failed.', 'nemtly-booking')}
                                />
                            </FlexBlock>
                            <FlexItem>
                                <Button
                                    variant="secondary"
                                    onClick={() => {
                                        const url = (settings.stripe_webhook_url || '').trim();
                                        if (url && navigator.clipboard?.writeText) {
                                            navigator.clipboard.writeText(url);
                                            if (addNotice) {
                                                addNotice(__('URL copied to clipboard.', 'nemtly-booking'), 'success');
                                            }
                                        }
                                    }}
                                >
                                    {__('Copy URL', 'nemtly-booking')}
                                </Button>
                            </FlexItem>
                        </div>
                        {settings.stripe_webhook_url && !settings.stripe_webhook_url.startsWith('https://') && (
                            <Notice status="warning" isDismissible={false} className="nb-mt-2">
                                {__('Stripe requires HTTPS for webhook endpoints. This URL uses HTTP. Use an HTTPS site or Stripe CLI for local testing.', 'nemtly-booking')}
                            </Notice>
                        )}

                        <TextControl
                            label={__('Webhook signing secret', 'nemtly-booking')}
                            value={settings.stripe_webhook_secret || ''}
                            onChange={(value) => updateSetting('stripe_webhook_secret', value)}
                            type="password"
                            placeholder="whsec_..."
                            help={__('After adding the endpoint in Stripe, copy the signing secret (starts with whsec_) and paste it here.', 'nemtly-booking')}
                        />
                    </div>
                </CardBody>
            </Card>
        </div>
    );
}




/**
 * Email Settings Component
 */
function EmailSettings({ settings, updateSetting }) {
    // Default confirmation message with proper placeholders
    const defaultConfirmationMessage = `Dear {attendee_name},

Thank you for your booking! Your reservation has been confirmed for the following event:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}
Booking Reference: {booking_uuid}

We look forward to seeing you at the event. If you have any questions, please don't hesitate to contact us.

Best regards,
{site_name}

---
This is an automated confirmation email. Please do not reply to this message.`;

    // Default confirmation subject
    const defaultConfirmationSubject = 'Booking Confirmation - {event_title}';

    // Default reminder subject
    const defaultReminderSubject = 'Reminder: {event_title} tomorrow';

    // Default reminder message
    const defaultReminderMessage = `Dear {attendee_name},

This is a friendly reminder about your upcoming event:

Event: {event_title}
Date: {event_date}
Time: {event_time}
Location: {event_location}
Booking Reference: {booking_uuid}

We look forward to seeing you tomorrow!

Best regards,
{site_name}

---
This is an automated reminder email. Please do not reply to this message.`;

    return (
        <div className="nb-space-y-6">
            {/* Email Settings Card */}
            <Card className="nb-border nb-border-slate-200 nb-shadow-sm">
                <CardHeader className="nb-bg-slate-50">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Email Notifications', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Configure email notifications for bookings and reminders', 'nemtly-booking')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardBody className="nb-space-y-6">
                    <ToggleControl
                        label={__('Enable Email Notifications', 'nemtly-booking')}
                        checked={settings.email_notifications_enabled || false}
                        onChange={(value) => updateSetting('email_notifications_enabled', value)}
                        help={__('Send email notifications for bookings', 'nemtly-booking')}
                    />

                    {settings.email_notifications_enabled && (
                        <div className="nb-space-y-6">
                            {/* Email Configuration */}
                            <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-3 nb-gap-6">
                                <TextControl
                                    label={__('Admin Email', 'nemtly-booking')}
                                    value={settings.admin_email || ''}
                                    onChange={(value) => updateSetting('admin_email', value)}
                                    type="email"
                                    placeholder={__('admin@example.com', 'nemtly-booking')}
                                    help={settings.admin_email ?
                                        __('Admin email is set', 'nemtly-booking') :
                                        __('Email address to receive booking notifications', 'nemtly-booking')
                                    }
                                />

                                <TextControl
                                    label={__('From Name', 'nemtly-booking')}
                                    value={settings.from_name || ''}
                                    onChange={(value) => updateSetting('from_name', value)}
                                    placeholder={__('Your Company Name', 'nemtly-booking')}
                                    help={settings.from_name ?
                                        __('From name is set', 'nemtly-booking') :
                                        __('Name that appears in the "From" field', 'nemtly-booking')
                                    }
                                />

                                <TextControl
                                    label={__('From Email', 'nemtly-booking')}
                                    value={settings.from_email || ''}
                                    onChange={(value) => updateSetting('from_email', value)}
                                    type="email"
                                    placeholder={__('noreply@example.com', 'nemtly-booking')}
                                    help={__('Email address that appears in the "From" field', 'nemtly-booking')}
                                />
                            </div>

                            <Divider />

                            {/* Confirmation Email */}
                            <div className="nb-space-y-4">
                                <div className="nb-flex nb-items-center nb-gap-2 nb-mb-4">
                                    <div className="nb-w-2 nb-h-2 nb-bg-green-500 nb-rounded-full"></div>
                                    <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Confirmation Email', 'nemtly-booking')}</h4>
                                </div>

                                <TextControl
                                    label={__('Subject Line', 'nemtly-booking')}
                                    value={settings.confirmation_subject || defaultConfirmationSubject}
                                    onChange={(value) => updateSetting('confirmation_subject', value)}
                                    help={__('Available placeholders: {event_title}, {attendee_name}, {site_name}', 'nemtly-booking')}
                                />

                                <TextareaControl
                                    label={__('Message Template', 'nemtly-booking')}
                                    value={settings.confirmation_message || defaultConfirmationMessage}
                                    onChange={(value) => updateSetting('confirmation_message', value)}
                                    rows={8}
                                    help={__('Available placeholders: {attendee_name}, {event_title}, {event_date}, {event_time}, {event_location}, {booking_uuid}, {site_name}', 'nemtly-booking')}
                                />
                            </div>

                            <Divider />

                            {/* Reminder Email */}
                            <div className="nb-space-y-4">
                                <ToggleControl
                                    label={__('Enable Reminder Emails', 'nemtly-booking')}
                                    checked={settings.reminder_enabled || false}
                                    onChange={(value) => updateSetting('reminder_enabled', value)}
                                    help={__('Send reminder emails before events', 'nemtly-booking')}
                                />

                                {settings.reminder_enabled && (
                                    <div className="nb-space-y-4 nb-pl-6">
                                        <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-4">
                                            <TextControl
                                                label={__('Reminder Hours Before Event', 'nemtly-booking')}
                                                value={settings.reminder_hours || '24'}
                                                onChange={(value) => updateSetting('reminder_hours', parseInt(value) || 24)}
                                                type="number"
                                                min="1"
                                                max="168"
                                                help={__('How many hours before the event to send the reminder', 'nemtly-booking')}
                                            />
                                        </div>

                                        <TextControl
                                            label={__('Subject Line', 'nemtly-booking')}
                                            value={settings.reminder_subject || defaultReminderSubject}
                                            onChange={(value) => updateSetting('reminder_subject', value)}
                                            help={__('Available placeholders: {event_title}, {attendee_name}, {site_name}', 'nemtly-booking')}
                                        />

                                        <TextareaControl
                                            label={__('Message Template', 'nemtly-booking')}
                                            value={settings.reminder_message || defaultReminderMessage}
                                            onChange={(value) => updateSetting('reminder_message', value)}
                                            rows={8}
                                            help={__('Available placeholders: {attendee_name}, {event_title}, {event_date}, {event_time}, {event_location}, {booking_uuid}, {site_name}', 'nemtly-booking')}
                                        />
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </CardBody>
            </Card>
        </div>
    );
}

/**
 * Availability Settings Component
 */
function AvailabilitySettings({ settings, updateSetting }) {
    const dayOptions = [
        { label: __('Monday', 'nemtly-booking'), value: 'monday' },
        { label: __('Tuesday', 'nemtly-booking'), value: 'tuesday' },
        { label: __('Wednesday', 'nemtly-booking'), value: 'wednesday' },
        { label: __('Thursday', 'nemtly-booking'), value: 'thursday' },
        { label: __('Friday', 'nemtly-booking'), value: 'friday' },
        { label: __('Saturday', 'nemtly-booking'), value: 'saturday' },
        { label: __('Sunday', 'nemtly-booking'), value: 'sunday' },
    ];

    const handleDayChange = (day, checked) => {
        const currentDays = settings.available_days || [];
        const newDays = checked
            ? [...currentDays, day]
            : currentDays.filter(d => d !== day);
        updateSetting('available_days', newDays);
    };

    return (
        <div className="nb-space-y-6">
            {/* Availability Settings Card */}
            <Card className="nb-border nb-border-slate-200 nb-shadow-sm">
                <CardHeader className="nb-bg-slate-50">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Global Availability', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Set default availability that applies to all events', 'nemtly-booking')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardBody className="nb-space-y-6">
                    <ToggleControl
                        label={__('Enable Global Availability Settings', 'nemtly-booking')}
                        checked={settings.global_availability_enabled || false}
                        onChange={(value) => updateSetting('global_availability_enabled', value)}
                        help={__('Set default availability that applies to all events (events can override these settings)', 'nemtly-booking')}
                    />

                    {settings.global_availability_enabled && (
                        <div className="nb-space-y-6">
                            {/* Available Days */}
                            <div className="nb-space-y-4">
                                <label className="nb-block nb-text-sm nb-font-medium nb-text-slate-700 nb-mb-3">
                                    {__('Available Days', 'nemtly-booking')}
                                </label>
                                <div className="nb-grid nb-grid-cols-2 md:nb-grid-cols-4 lg:nb-grid-cols-7 nb-gap-3">
                                    {dayOptions.map(day => (
                                        <div key={day.value} className="nb-flex nb-items-center">
                                            <CheckboxControl
                                                label={day.label}
                                                checked={(settings.available_days || []).includes(day.value)}
                                                onChange={(checked) => handleDayChange(day.value, checked)}
                                            />
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <Divider />

                            {/* Time Settings */}
                            <div className="nb-space-y-4">
                                <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Time Settings', 'nemtly-booking')}</h4>
                                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                                    <TextControl
                                        label={__('Available Hours Start', 'nemtly-booking')}
                                        value={settings.available_hours_start || '09:00'}
                                        onChange={(value) => updateSetting('available_hours_start', value)}
                                        type="time"
                                    />
                                    <TextControl
                                        label={__('Available Hours End', 'nemtly-booking')}
                                        value={settings.available_hours_end || '17:00'}
                                        onChange={(value) => updateSetting('available_hours_end', value)}
                                        type="time"
                                    />
                                </div>
                            </div>

                            <Divider />

                            {/* Default Settings */}
                            <div className="nb-space-y-4">
                                <h4 className="nb-text-base nb-font-medium nb-text-slate-900">{__('Default Settings', 'nemtly-booking')}</h4>
                                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                                    <TextControl
                                        label={__('Default Slot Duration (minutes)', 'nemtly-booking')}
                                        value={settings.slot_duration_default || '30'}
                                        onChange={(value) => updateSetting('slot_duration_default', parseInt(value) || 30)}
                                        type="number"
                                        min="5"
                                        max="480"
                                        help={__('Default duration for booking slots', 'nemtly-booking')}
                                    />
                                    <TextControl
                                        label={__('Default Buffer Time (minutes)', 'nemtly-booking')}
                                        value={settings.buffer_time_default || '15'}
                                        onChange={(value) => updateSetting('buffer_time_default', parseInt(value) || 15)}
                                        type="number"
                                        min="0"
                                        max="120"
                                        help={__('Default buffer time between bookings', 'nemtly-booking')}
                                    />
                                </div>
                            </div>
                        </div>
                    )}
                </CardBody>
            </Card>
        </div>
    );
}

/**
 * Event Types Settings Component
 */
function EventTypesSettings({ eventTypes, onRefresh, addNotice }) {
    const [isCreatingTemplate, setIsCreatingTemplate] = useState(false);
    const [templateForm, setTemplateForm] = useState({
        label: '',
        description: '',
        icon: '⚙️',
        duration: 30,
        max_attendees: 1,
        buffer_time: 15,
        booking_cutoff: 2,
        allow_waitlist: false,
    });

    const createTemplate = async () => {
        setIsCreatingTemplate(true);
        try {
            const response = await apiFetch({
                path: '/nemtly-booking/v1/settings/templates',
                method: 'POST',
                data: templateForm,
            });

            if (response && response.success) {
                addNotice(__('Template created successfully', 'nemtly-booking'), 'success');
                setTemplateForm({
                    label: '',
                    description: '',
                    icon: '⚙️',
                    duration: 30,
                    max_attendees: 1,
                    buffer_time: 15,
                    booking_cutoff: 2,
                    allow_waitlist: false,
                });
                onRefresh();
            } else {
                addNotice(__('Failed to create template', 'nemtly-booking'), 'error');
            }
        } catch (error) {
            addNotice(__('Failed to create template', 'nemtly-booking'), 'error');
        } finally {
            setIsCreatingTemplate(false);
        }
    };

    const deleteTemplate = async (templateId) => {
        if (!confirm(__('Are you sure you want to delete this template?', 'nemtly-booking'))) {
            return;
        }

        try {
            const response = await apiFetch({
                path: `/nemtly-booking/v1/settings/templates/${templateId}`,
                method: 'DELETE',
            });

            if (response && response.success) {
                addNotice(__('Template deleted successfully', 'nemtly-booking'), 'success');
                onRefresh();
            } else {
                addNotice(__('Failed to delete template', 'nemtly-booking'), 'error');
            }
        } catch (error) {
            addNotice(__('Failed to delete template', 'nemtly-booking'), 'error');
        }
    };

    return (
        <div className="nb-space-y-6">
            {/* Default Event Types */}
            <Card className="nb-border nb-border-slate-200 nb-shadow-sm">
                <CardHeader className="nb-bg-slate-50">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Default Event Types', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Pre-configured event types for quick setup', 'nemtly-booking')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardBody>
                    <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 lg:nb-grid-cols-3 nb-gap-6">
                        {Object.entries(eventTypes).filter(([key]) => !key.startsWith('template_')).map(([key, type]) => (
                            <div key={key} className="nb-bg-white nb-border nb-border-slate-200 nb-rounded-lg nb-p-6 nb-shadow-sm hover:nb-shadow-md nb-transition-shadow">
                                <div className="nb-flex nb-items-center nb-mb-4">
                                    <span className="nb-text-2xl nb-mr-3">{type.icon}</span>
                                    <h4 className="nb-text-lg nb-font-semibold nb-text-slate-900">{type.label}</h4>
                                </div>
                                <p className="nb-text-slate-600 nb-mb-4">{type.description}</p>
                                <div className="nb-space-y-2 nb-text-sm nb-text-slate-500">
                                    <div className="nb-flex nb-justify-between">
                                        <span>{__('Duration:', 'nemtly-booking')}</span>
                                        <span className="nb-font-medium">{type.duration} {__('minutes', 'nemtly-booking')}</span>
                                    </div>
                                    <div className="nb-flex nb-justify-between">
                                        <span>{__('Max Attendees:', 'nemtly-booking')}</span>
                                        <span className="nb-font-medium">{type.max_attendees === 0 ? __('Unlimited', 'nemtly-booking') : type.max_attendees}</span>
                                    </div>
                                    <div className="nb-flex nb-justify-between">
                                        <span>{__('Buffer Time:', 'nemtly-booking')}</span>
                                        <span className="nb-font-medium">{type.buffer_time} {__('minutes', 'nemtly-booking')}</span>
                                    </div>
                                    <div className="nb-flex nb-justify-between">
                                        <span>{__('Booking Cutoff:', 'nemtly-booking')}</span>
                                        <span className="nb-font-medium">{type.booking_cutoff} {__('hours', 'nemtly-booking')}</span>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </CardBody>
            </Card>

            {/* Custom Templates */}
            <Card className="nb-border nb-border-slate-200 nb-shadow-sm">
                <CardHeader className="nb-bg-slate-50">
                    <div className="nb-flex nb-items-center nb-gap-3">
                        <div className="nb-w-8 nb-h-8 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                            <svg className="nb-w-4 nb-h-4 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div>
                            <h3 className="nb-text-lg nb-font-semibold nb-text-slate-900">{__('Custom Templates', 'nemtly-booking')}</h3>
                            <p className="nb-text-sm nb-text-slate-600">{__('Create and manage custom event type templates', 'nemtly-booking')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardBody className="nb-space-y-6">
                    {Object.entries(eventTypes).filter(([key]) => key.startsWith('template_')).length === 0 ? (
                        <div className="nb-text-center nb-py-12 nb-text-slate-500">
                            <svg className="nb-w-12 nb-h-12 nb-mx-auto nb-mb-4 nb-text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <p className="nb-text-lg nb-font-medium">{__('No custom templates created yet.', 'nemtly-booking')}</p>
                            <p className="nb-text-sm">{__('Create your first custom template below.', 'nemtly-booking')}</p>
                        </div>
                    ) : (
                        <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 lg:nb-grid-cols-3 nb-gap-6">
                            {Object.entries(eventTypes).filter(([key]) => key.startsWith('template_')).map(([key, template]) => (
                                <div key={key} className="nb-bg-white nb-border nb-border-slate-200 nb-rounded-lg nb-p-6 nb-shadow-sm hover:nb-shadow-md nb-transition-shadow">
                                    <div className="nb-flex nb-items-center nb-justify-between nb-mb-4">
                                        <div className="nb-flex nb-items-center">
                                            <span className="nb-text-2xl nb-mr-3">{template.icon}</span>
                                            <h4 className="nb-text-lg nb-font-semibold nb-text-slate-900">{template.label}</h4>
                                        </div>
                                        <Button
                                            isSmall
                                            onClick={() => deleteTemplate(template.template_id)}
                                            className="nb-settings-button-error nb-text-xs"
                                        >
                                            {__('Delete', 'nemtly-booking')}
                                        </Button>
                                    </div>
                                    <p className="nb-text-slate-600 nb-mb-4">{template.description}</p>
                                    <div className="nb-space-y-2 nb-text-sm nb-text-slate-500">
                                        <div className="nb-flex nb-justify-between">
                                            <span>{__('Duration:', 'nemtly-booking')}</span>
                                            <span className="nb-font-medium">{template.duration} {__('minutes', 'nemtly-booking')}</span>
                                        </div>
                                        <div className="nb-flex nb-justify-between">
                                            <span>{__('Max Attendees:', 'nemtly-booking')}</span>
                                            <span className="nb-font-medium">{template.max_attendees === 0 ? __('Unlimited', 'nemtly-booking') : template.max_attendees}</span>
                                        </div>
                                        <div className="nb-flex nb-justify-between">
                                            <span>{__('Buffer Time:', 'nemtly-booking')}</span>
                                            <span className="nb-font-medium">{template.buffer_time} {__('minutes', 'nemtly-booking')}</span>
                                        </div>
                                        <div className="nb-flex nb-justify-between">
                                            <span>{__('Booking Cutoff:', 'nemtly-booking')}</span>
                                            <span className="nb-font-medium">{template.booking_cutoff} {__('hours', 'nemtly-booking')}</span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    {/* Create Template Form */}
                    <Card className="nb-bg-slate-50 nb-border-slate-200">
                        <CardHeader>
                            <div className="nb-flex nb-items-center nb-gap-3">
                                <div className="nb-w-6 nb-h-6 nb-bg-slate-600 nb-rounded-lg nb-flex nb-items-center nb-justify-center">
                                    <svg className="nb-w-3 nb-h-3 nb-text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                </div>
                                <h4 className="nb-text-base nb-font-semibold nb-text-slate-900">{__('Create Custom Template', 'nemtly-booking')}</h4>
                            </div>
                        </CardHeader>
                        <CardBody>
                            <div className="nb-space-y-6">
                                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                                    <TextControl
                                        label={__('Template Name', 'nemtly-booking')}
                                        value={templateForm.label}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, label: value }))}
                                        required
                                    />
                                    <TextControl
                                        label={__('Icon', 'nemtly-booking')}
                                        value={templateForm.icon}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, icon: value }))}
                                        help={__('Emoji or icon for the template', 'nemtly-booking')}
                                    />
                                </div>

                                <TextareaControl
                                    label={__('Description', 'nemtly-booking')}
                                    value={templateForm.description}
                                    onChange={(value) => setTemplateForm(prev => ({ ...prev, description: value }))}
                                    rows={2}
                                />

                                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                                    <TextControl
                                        label={__('Duration (minutes)', 'nemtly-booking')}
                                        value={templateForm.duration}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, duration: parseInt(value) || 30 }))}
                                        type="number"
                                        min="5"
                                        max="480"
                                    />
                                    <TextControl
                                        label={__('Max Attendees', 'nemtly-booking')}
                                        value={templateForm.max_attendees}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, max_attendees: parseInt(value) || 1 }))}
                                        type="number"
                                        min="0"
                                        help={__('0 = unlimited', 'nemtly-booking')}
                                    />
                                </div>

                                <div className="nb-grid nb-grid-cols-1 md:nb-grid-cols-2 nb-gap-6">
                                    <TextControl
                                        label={__('Buffer Time (minutes)', 'nemtly-booking')}
                                        value={templateForm.buffer_time}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, buffer_time: parseInt(value) || 0 }))}
                                        type="number"
                                        min="0"
                                        max="120"
                                    />
                                    <TextControl
                                        label={__('Booking Cutoff (hours)', 'nemtly-booking')}
                                        value={templateForm.booking_cutoff}
                                        onChange={(value) => setTemplateForm(prev => ({ ...prev, booking_cutoff: parseInt(value) || 2 }))}
                                        type="number"
                                        min="0"
                                        max="168"
                                    />
                                </div>

                                <ToggleControl
                                    label={__('Allow Waitlist', 'nemtly-booking')}
                                    checked={templateForm.allow_waitlist}
                                    onChange={(value) => setTemplateForm(prev => ({ ...prev, allow_waitlist: value }))}
                                />

                                <div className="nb-flex nb-justify-end">
                                    <Button
                                        onClick={createTemplate}
                                        isBusy={isCreatingTemplate}
                                        disabled={!templateForm.label || isCreatingTemplate}
                                        className="nb-settings-button-primary nb-px-6 nb-py-2.5 nb-text-white"
                                    >
                                        {isCreatingTemplate ? __('Creating...', 'nemtly-booking') : __('Create Template', 'nemtly-booking')}
                                    </Button>
                                </div>
                            </div>
                        </CardBody>
                    </Card>
                </CardBody>
            </Card>
        </div>
    );
}

// Initialize the app
document.addEventListener('DOMContentLoaded', function () {
    const settingsContainer = document.getElementById('nemtly-booking-settings-app');
    if (settingsContainer) {
        wp.element.render(wp.element.createElement(SettingsApp), settingsContainer);
    }
});