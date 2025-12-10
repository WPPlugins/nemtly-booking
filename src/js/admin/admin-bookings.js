/**
 * Admin Bookings Page JavaScript
 *
 * @since PBUKING_SINCE
 * @package Nemtly_Booking
 */

jQuery(document).ready(function ($) {
    // Handle checkbox selection
    $('#cb-select-all').on('change', function () {
        $('.booking-checkbox').prop('checked', this.checked);
        toggleBulkActions();
    });

    $('.booking-checkbox').on('change', function () {
        const allChecked = $('.booking-checkbox:checked').length === $('.booking-checkbox').length;
        $('#cb-select-all').prop('checked', allChecked);
        toggleBulkActions();
    });

    function toggleBulkActions() {
        const hasSelected = $('.booking-checkbox:checked').length > 0;
        $('#bulk-action-selector, #bulk-action-apply').prop('disabled', !hasSelected);
    }

    // Individual booking actions
    $('.nb-action-confirm').on('click', function () {
        const bookingId = $(this).data('booking-id');
        updateBookingStatus(bookingId, 'confirmed');
    });

    $('.nb-action-cancel').on('click', function () {
        const bookingId = $(this).data('booking-id');
        updateBookingStatus(bookingId, 'cancelled');
    });

    $('.nb-action-delete').on('click', function () {
        const bookingId = $(this).data('booking-id');
        if (confirm(nemtlyBookingAdmin.confirm_delete)) {
            deleteBooking(bookingId);
        }
    });

    // Bulk actions
    $('#bulk-action-apply').on('click', function () {
        const action = $('#bulk-action-selector').val();
        const selectedIds = $('.booking-checkbox:checked').map(function () {
            return $(this).val();
        }).get();

        if (!action || selectedIds.length === 0) {
            return;
        }

        if (action === 'delete' && !confirm(nemtlyBookingAdmin.confirm_delete)) {
            return;
        }

        // Process bulk action
        processBulkAction(action, selectedIds);
    });

    function updateBookingStatus(bookingId, status) {
        showLoading();

        $.post(nemtlyBookingAdmin.ajax_url, {
            action: 'nemtly_booking_update_status',
            booking_id: bookingId,
            status: status,
            nonce: nemtlyBookingAdmin.nonce
        })
            .done(function (response) {
                if (response.success) {
                    // Reload page to show updated status
                    location.reload();
                } else {
                    alert(response.data || nemtlyBookingAdmin.strings.error);
                }
            })
            .fail(function () {
                alert(nemtlyBookingAdmin.strings.error);
            })
            .always(function () {
                hideLoading();
            });
    }

    function deleteBooking(bookingId) {
        showLoading();

        $.post(nemtlyBookingAdmin.ajax_url, {
            action: 'nemtly_booking_delete_booking',
            booking_id: bookingId,
            nonce: nemtlyBookingAdmin.nonce
        })
            .done(function (response) {
                if (response.success) {
                    // Remove row from table
                    $('tr[data-booking-id="' + bookingId + '"]').fadeOut(300, function () {
                        $(this).remove();
                        // Check if no bookings remain
                        if ($('.nb-bookings-table tbody tr').length === 0) {
                            location.reload();
                        }
                    });
                } else {
                    alert(response.data || nemtlyBookingAdmin.strings.error);
                }
            })
            .fail(function () {
                alert(nemtlyBookingAdmin.strings.error);
            })
            .always(function () {
                hideLoading();
            });
    }

    function processBulkAction(action, bookingIds) {
        showLoading();

        // Process each booking individually for now
        // TODO: Implement true bulk actions in backend
        let processed = 0;
        const total = bookingIds.length;

        bookingIds.forEach(function (bookingId) {
            if (action === 'delete') {
                $.post(nemtlyBookingAdmin.ajax_url, {
                    action: 'nemtly_booking_delete_booking',
                    booking_id: bookingId,
                    nonce: nemtlyBookingAdmin.nonce
                }).always(function () {
                    processed++;
                    if (processed === total) {
                        hideLoading();
                        location.reload();
                    }
                });
            } else {
                updateBookingStatus(bookingId, action);
            }
        });
    }

    function showLoading() {
        $('#nb-loading-overlay').show();
    }

    function hideLoading() {
        $('#nb-loading-overlay').hide();
    }
}); 