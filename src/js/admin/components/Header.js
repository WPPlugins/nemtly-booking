/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Event List Header component
 *
 * @return {JSX.Element} The EventListHeader component.
 */
const Header = ({ version = '', heading = '', subheading = '' }) => {
    return (
        <div className="nb-bg-slate-700 nb-text-white nb-p-6">
            <div className="nb-flex nb-justify-between nb-items-center nb-mx-auto">
                <div className="nb-flex nb-items-center nb-gap-8">
                    <div className="nb-flex nb-items-center nb-gap-2 nb-border-r nb-border-white/20 nb-pr-8">
                        <h1 className="!nb-text-2xl nb-font-semibold !nb-m-0 !nb-p-0 nb-text-white">
                            {__('Nemtly Booking', 'nemtly-booking')}
                        </h1>
                        {
                            version && (
                                <span className="nb-bg-white/20 nb-px-2 nb-py-1 nb-rounded nb-text-xs nb-font-medium">
                                    v{version}
                                </span>
                            )
                        }
                    </div>
                    <div>
                        <h2 className="nb-text-xl nb-font-medium nb-m-0 nb-mb-1 nb-text-white">
                            {heading}
                        </h2>
                        <p className="nb-m-0 nb-opacity-80 nb-text-sm">
                            {subheading}
                        </p>
                    </div>
                </div>
                <div>
                    <a href="https://nemtly-booking.canny.io/feature-requests" target="_blank" className="nb-bg-white/20 nb-px-2 nb-py-1 nb-rounded nb-text-xs nb-font-medium hover:nb-text-white nb-mr-4" rel="noopener noreferrer">
                        {__('Feature Requests', 'nemtly-booking')}
                    </a>
                    <a href="https://wordpress.org/support/plugin/nemtly-booking/" target="_blank" className="nb-bg-white/20 nb-px-2 nb-py-1 nb-rounded nb-text-xs nb-font-medium hover:nb-text-white" rel="noopener noreferrer">
                        {__('Support', 'nemtly-booking')}
                    </a>
                </div>
            </div>
        </div>
    );
};

export default Header;