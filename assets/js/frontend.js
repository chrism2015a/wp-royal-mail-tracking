jQuery(document).ready(function($) {
    $('#rmt-tracking-form').on('submit', function(e) {
        e.preventDefault();

        var form = $(this);
        var orderNumber = $('#rmt-order-number').val().trim();
        var billingEmail = $('#rmt-order-email').val().trim();
        var resultDiv = $('#rmt-tracking-result');
        var submitBtn = form.find('.rmt-submit-button');
        var buttonText = submitBtn.find('.rmt-button-text');
        var buttonSpinner = submitBtn.find('.rmt-button-spinner');

        // Validate input.
        if (!orderNumber || !billingEmail) {
            resultDiv.show().removeClass('rmt-result-success').addClass('rmt-result-error')
                .html('<p>' + rmt_params.i18n.invalid_credentials + '</p>');
            return;
        }

        // Show loading state.
        submitBtn.prop('disabled', true);
        buttonText.hide();
        buttonSpinner.show();
        resultDiv.hide();

        // Make AJAX request.
        $.ajax({
            url: rmt_params.ajax_url,
            type: 'POST',
            data: {
                action: 'rmt_check_tracking',
                nonce: rmt_params.nonce,
                order_number: orderNumber,
                billing_email: billingEmail
            },
            success: function(response) {
                submitBtn.prop('disabled', false);
                buttonText.show();
                buttonSpinner.hide();

                if (response.success) {
                    renderTrackingResult(response.data);
                } else {
                    resultDiv.show().removeClass('rmt-result-success').addClass('rmt-result-error')
                        .html('<p>' + (response.data.message || rmt_params.i18n.error) + '</p>');
                }
            },
            error: function() {
                submitBtn.prop('disabled', false);
                buttonText.show();
                buttonSpinner.hide();
                resultDiv.show().removeClass('rmt-result-success').addClass('rmt-result-error')
                    .html('<p>' + rmt_params.i18n.error + '</p>');
            }
        });
    });

    function renderTrackingResult(data) {
        var resultDiv = $('#rmt-tracking-result');
        var html = '';

        // Check if we have tracking data.
        if (!data.tracking || Object.keys(data.tracking).length === 0) {
            resultDiv.show().removeClass('rmt-result-success').addClass('rmt-result-error')
                .html('<p>' + rmt_params.i18n.not_found + '</p>');
            return;
        }

        html += '<div class="rmt-result-success">';
        html += '<h3 style="margin-top: 0; font-size: 18px; margin-bottom: 15px;">' +
                '<span style="color: #065f46;">&#10003;</span> ' +
                rmt_params.i18n.not_found.replace('No tracking', 'Tracking') + '</h3>';
        html += '<div class="rmt-tracking-info">';
        html += '<div class="rmt-info-item"><label>' + 'Order' + '</label><span>#' + data.order_number + '</span></div>';
        html += '</div>';

        // Render each tracking number.
        $.each(data.tracking, function(trackingNumber, trackingData) {
            if (!trackingData.success) {
                html += '<div style="padding: 10px; margin-bottom: 10px; background: #fff5f5; border-radius: 4px; border-left: 3px solid #dc3545;">';
                html += '<strong>' + trackingNumber + '</strong> - ' + trackingData.error;
                html += '</div>';
                return;
            }

            var statusClass = 'rmt-status-pending';
            if (trackingData.is_delivered) {
                statusClass = 'rmt-status-delivered';
            } else if (trackingData.status === 'in_transit' || trackingData.status === 'out_for_delivery' || trackingData.status === 'collected') {
                statusClass = 'rmt-status-in-transit';
            }

            html += '<div style="margin-bottom: 25px; padding: 15px; background: #fff; border-radius: 6px; border: 1px solid #e9ecef;">';
            html += '<div class="rmt-tracking-header">';
            html += '<div><strong>' + trackingNumber + '</strong>';
            if (trackingData.service_type) {
                html += ' <span style="color: #888; font-size: 14px;">(' + trackingData.service_type + ')</span>';
            }
            html += '</div>';
            html += '<span class="rmt-tracking-status-badge ' + statusClass + '">' + trackingData.status_label + '</span>';
            html += '</div>';

            // Show ETA if available.
            if (trackingData.eta) {
                html += '<div style="margin: 10px 0; padding: 10px; background: #f8f9fa; border-radius: 4px;">';
                html += '<strong>' + 'Estimated Delivery' + ':</strong> ' + trackingData.eta;
                html += '</div>';
            }

            // Show tracking events.
            if (trackingData.events && trackingData.events.length > 0) {
                html += '<ul class="rmt-tracking-events">';
                $.each(trackingData.events, function(index, event) {
                    var isLatest = index === 0;
                    html += '<li class="rmt-tracking-event">';
                    html += '<div class="rmt-event-indicator' + (isLatest ? ' latest' : '') + '"></div>';
                    html += '<div class="rmt-event-details">';
                    if (event.status) {
                        html += '<div class="rmt-event-status">' + event.status + '</div>';
                    }
                    if (event.description) {
                        html += '<div class="rmt-event-description">' + event.description + '</div>';
                    }
                    html += '<div class="rmt-event-meta">';
                    if (event.timestamp) {
                        html += '<span>' + event.timestamp + '</span>';
                    }
                    if (event.location) {
                        html += '<span>' + event.location + '</span>';
                    }
                    html += '</div>';
                    html += '</div>';
                    html += '</li>';
                });
                html += '</ul>';
            }

            html += '</div>';
        });

        html += '</div>';

        resultDiv.html(html).show().removeClass('rmt-result-error').addClass('rmt-result-success');
    }
});
