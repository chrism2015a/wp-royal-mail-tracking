/**
 * Royal Mail Tracking Admin Script
 */
jQuery(document).ready(function($) {
    $('#rmt-add-tracking').on('click', function() {
        var html = '<tr>' +
            '<td><input type="text" name="rmt_tracking_numbers[]" class="regular-text" placeholder="e.g., HT123456789GB" /></td>' +
            '<td><input type="text" name="rmt_service_types[]" class="regular-text" placeholder="e.g., Tracked 24" /></td>' +
            '<td>-</td>' +
            '<td><button type="button" class="button rmt-refresh-tracking">Check Status</button> <button type="button" class="button rmt-remove-tracking" style="color: #dc3545;">Remove</button></td>' +
            '</tr>';
        $('#rmt-tracking-list').append(html);
    });

    $(document).on('click', '.rmt-remove-tracking', function() {
        $(this).closest('tr').remove();
    });

    $(document).on('click', '.rmt-refresh-tracking', function() {
        var row = $(this).closest('tr');
        var trackingNumber = row.find('input[name="rmt_tracking_numbers[]"]').val();
        var nonce = $('#rmt_ajax_nonce').val();
        var orderId = $('#rmt_order_id').val();

        if (!trackingNumber) {
            alert('Please enter a tracking number.');
            return;
        }

        $(this).prop('disabled', true).text('Checking...');
        $(this).after('<span class="spinner is-active"></span>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'rmt_get_tracking',
                tracking_number: trackingNumber,
                nonce: nonce,
                order_id: orderId
            },
            success: function(response) {
                row.find('.rmt-refresh-tracking').prop('disabled', false).next('.rmt-remove-tracking').prop('disabled', false);
                if (response.success) {
                    row.find('td:nth-child(3)').text(response.data.status);
                    row.addClass('rmt-row-' + response.data.status_class);
                    $('.rmt-status-message').removeClass('rmt-error').addClass('rmt-success').html(response.data.message).show();
                } else {
                    $('.rmt-status-message').removeClass('rmt-success').addClass('rmt-error').html(response.data.message || 'Failed to fetch tracking.').show();
                }
            },
            error: function() {
                row.find('.rmt-refresh-tracking').prop('disabled', false).next('.rmt-remove-tracking').prop('disabled', false);
                $('.rmt-status-message').removeClass('rmt-success').addClass('rmt-error').html('Error fetching tracking data.').show();
            }
        });
    });
});
