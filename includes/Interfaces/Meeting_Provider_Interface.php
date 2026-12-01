<?php
/**
 * DESCRIPTION: Contract for services that create online meeting links for booked sessions
 * (Google Meet today; Zoom or Teams can plug in through nemtly_booking_meeting_providers).
 *
 * @package NemtlyBooking\Interfaces
 */

namespace NemtlyBooking\Interfaces;

use NemtlyBooking\Models\Booking;
use NemtlyBooking\Models\Event;

/**
 * Meeting provider.
 *
 * A meeting is an array: `{ provider, url, external_id, ... }`. Providers may
 * add their own keys (Google adds the account and calendar it lives in);
 * Meeting_Service adds `session_key` and `created_at`.
 *
 * @since PBOOKING_SINCE
 */
interface Meeting_Provider_Interface {

    /**
     * Provider ID stored on events, e.g. `google_meet`.
     *
     * @return string
     */
    public function get_id(): string;

    /**
     * Name shown in the event wizard.
     *
     * @return string
     */
    public function get_label(): string;

    /**
     * Whether the provider can create meetings now (for example, Google is connected).
     *
     * @return bool
     */
    public function is_available(): bool;

    /**
     * Create a meeting for the booking's session.
     *
     * @param Event   $event   The event.
     * @param Booking $booking The first confirmed booking in the session.
     *
     * @return array Meeting.
     * @throws \Exception When the meeting can't be created.
     */
    public function create( Event $event, Booking $booking ): array;

    /**
     * Move a meeting to the booking's new time.
     *
     * @param array   $meeting Existing meeting.
     * @param Event   $event   The event.
     * @param Booking $booking The rescheduled booking.
     *
     * @return array Meeting (a new one if the old one was gone).
     * @throws \Exception When the meeting can't be updated or replaced.
     */
    public function update( array $meeting, Event $event, Booking $booking ): array;

    /**
     * Delete a meeting nobody is booked into any more.
     *
     * @param array $meeting Meeting.
     *
     * @return void
     */
    public function delete( array $meeting ): void;
}
