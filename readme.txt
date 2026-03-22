=== Nemtly Booking ===
Contributors: sapayth
Tags: events, booking, appointments, scheduling, event calendar
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern, fast event and appointment booking plugin. Create events, manage bookings, and provide seamless scheduling experiences.

== Description ==

**Nemtly Booking** transforms your WordPress site into a powerful event and appointment booking platform. Built with performance and usability in mind, this plugin provides an intuitive interface for creating events, managing bookings, and handling availability.

### Key Features

**Event Management**

* Create and manage events with detailed information
* Set event dates, times, and capacity limits
* Customize event descriptions and settings
* Create recurring events

**Booking System**

* Seamless booking forms for users
* Real-time availability checking
* Booking confirmation and notifications

**Admin Interface**

* Intuitive event and booking management
* Basic booking statistics
* User-friendly interface for non-technical users

**Frontend Integration**

* Shortcode support for easy embedding

* Seamless theme integration

### Perfect For

* **Event Organizers** - Manage workshops, conferences, and meetups
* **Service Providers** - Handle appointment bookings for consultations
* **Fitness Studios** - Schedule classes and personal training sessions
* **Educational Institutions** - Organize courses and training programs
* **Small Businesses** - Manage customer appointments and consultations

### Why Choose Nemtly Booking

* **Performance Optimized** - Fast loading and efficient resource usage
* **SEO Friendly** - Clean URLs and proper meta tags
* **Accessibility** - WCAG compliant for inclusive user experience

### Easy Setup

1. **Install & Activate** - Upload and activate the plugin
2. **Create Events** - Add your first event through the admin panel
3. **Embed Forms** - Use shortcodes to display booking forms
4. **Start Booking** - Your users can now book appointments

### Customizable


* Adjust colors and styling to match your brand
* Configure email notifications
* Set up custom booking rules and availability

### Secure & Reliable

* Built with WordPress security best practices
* Regular updates and maintenance
* Data validation and sanitization
* Secure booking process

== Installation ==

### Automatic Installation (Recommended)

1. Go to **Plugins > Add New** in your WordPress admin
2. Search for "Nemtly Booking"
3. Click **Install Now** and then **Activate**

### Manual Installation

1. Download the plugin ZIP file
2. Go to **Plugins > Add New > Upload Plugin**
3. Choose the ZIP file and click **Install Now**
4. Activate the plugin

### Configuration & Setup Guide

1. **General Setup**
   * Navigate to **Nemtly Booking** in your admin menu
   * Create your first Event and define dates/availability

2. **Payment Gateway Setup (Stripe)**
   * Go to **Nemtly Booking > Settings > Payments**
   * Enable "Stripe" as your payment gateway
   * Enter your **Publishable Key**, **Secret Key**, and **Webhook Secret** from your Stripe Dashboard
   * Save changes to start accepting payments

3. **Customer Dashboard Setup**
   * Create a new WordPress Page (e.g., "My Bookings")
   * Add the shortcode: `[nemtly_booking_dashboard]`
   * Publish the page
   * This page will allow your customers to view their booking history via a magic link login

4. **Email Reminders Setup**
   * Go to **Nemtly Booking > Settings > Emails**
   * Enable "Automated Reminders"
   * Configure the reminder timing (e.g., send 24 hours before event)
   * Customize the reminder email template


5. **Shortcodes Guide**

   * **Event List**: `[nemtly_event_list]`
     * Displays a list of upcoming events.
     * Parameters:
       * `limit`: Number of events to show (default: 12)
       * `order`: Sort order "ASC" or "DESC" (default: ASC)
       * `orderby`: Sort by "event_date", "title", or "created" (default: event_date)
       * `show_filters`: Show/hide category filters (default: true)
       * `show_pagination`: Show/hide pagination (default: true)

   * **Booking Form**: `[nemtly_booking_form event_id="123"]`
     * Displays the booking form for a specific event.
     * Parameters:
       * `event_id`: (Required) The ID of the event to book.

   * **Customer Dashboard**: `[nemtly_booking_dashboard]`
     * Displays the customer dashboard for viewing booking history.
     * No parameters required.

== Frequently Asked Questions ==

= What are the minimum requirements? =

WordPress 5.8 or higher and PHP 7.4 or higher. The plugin works with any properly coded WordPress theme.


= Does it work with my theme? =

Absolutely. Nemtly Booking is designed to work with any properly coded WordPress theme and follows WordPress standards.

= Can I set up recurring events? =

Yes, you can create recurring events with flexible scheduling options.


= Can I use it for free events? =

Yes, the plugin works for both free and paid events.

== Screenshots ==

1. **Event Management** - Create and manage events with detailed information
2. **Booking Management** - Comprehensive view of all bookings and availability

== Changelog ==

= 1.2.0 =
* **New:** Stripe payment gateway (cha-ching! take payments without the hassle)
* **New:** Gutenberg block for Events List (drag, drop, events anywhere)
* **New:** Dedicated payment page in admin (all your money in one happy place)

= 1.1.0 =
* **New:** Magic Link Login (abracadabra, you're logged in)
* **New:** Automated Email Reminders (so people actually show up)
* **New:** Customer Dashboard (where the magic happens)
* **New:** Shortcodes `[nemtly_event_list]`, `[nemtly_booking_form]` & `[nemtly_booking_dashboard]` (embed all the things!)
* **Improved:** Event creation flow is now smoother than butter
* **Fixed:** Various bugs that were squashed with a tiny digital hammer

= 1.0.0 =
* Initial release (the beginning of something beautiful)
* Event creation and management system
* Booking system
* Admin interface


== Support ==

* **Support Forum**: [WordPress.org Support](https://wordpress.org/support/plugin/nemtly-booking/)

== License ==

This plugin is licensed under the GPL v2 or later.
