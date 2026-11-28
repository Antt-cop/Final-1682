// js/admin_orders.js
function formatVndJs(amount) {
    var num = Math.round(parseFloat(amount || 0));
    if (isNaN(num)) num = 0;
    return num.toLocaleString('vi-VN') + ' ₫';
}

function formatPaymentMethodLabel(method) {
    var map = {
        'cod': 'Cash on Delivery (COD)',
        'momo': 'MoMo E-Wallet',
        'vnpay': 'VNPAY QR / Banking',
        'b2b_credit': 'B2B Institutional Trade Credit',
        'bank_transfer': 'Corporate Bank Transfer',
        'e_wallet': 'E-Wallet'
    };
    return map[method] || (method ? method.toUpperCase() : 'N/A');
}

function viewOrder(id) {
    $('#modalOrderId').text('#' + id);
    $('#orderModalBody').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-3x text-muted"></i></div>');
    $('#orderModal').modal('show');

    $.ajax({
        url: '../app/handlers/admin_orders.php',
        type: 'GET',
        data: { action: 'get_details', id: id },
        success: function(response) {
            try {
                var res = typeof response === 'object' ? response : JSON.parse(response);
                if (res.status === 'success') {
                    renderOrderDetails(res.data);
                } else {
                    $('#orderModalBody').html('<div class="alert alert-danger">' + res.message + '</div>');
                }
            } catch(e) {
                console.error(e);
                $('#orderModalBody').html('<div class="alert alert-danger">Error parsing server response.</div>');
            }
        },
        error: function() {
            $('#orderModalBody').html('<div class="alert alert-danger">Error connecting to server.</div>');
        }
    });
}

function renderOrderDetails(order) {
    var html = '<div class="row mb-4">';

    // Customer Info
    html += '<div class="col-md-6">';
    html += '<h6 class="font-weight-bold">Customer Details</h6>';
    html += '<p class="mb-1"><strong>Name:</strong> ' + (order.username || 'N/A') + '</p>';
    html += '<p class="mb-1"><strong>Email:</strong> ' + (order.email || 'N/A') + '</p>';
    html += '<p class="mb-1"><strong>Phone:</strong> ' + (order.contact_phone || 'N/A') + '</p>';
    html += '</div>';

    // Order Info
    html += '<div class="col-md-6">';
    html += '<h6 class="font-weight-bold">Order Summary</h6>';
    html += '<p class="mb-1"><strong>Date:</strong> ' + new Date(order.created_at).toLocaleString('en-GB') + '</p>';
    html += '<p class="mb-1"><strong>Total Amount:</strong> <span class="text-danger font-weight-bold">' + formatVndJs(order.total_amount) + '</span></p>';
    html += '<p class="mb-1"><strong>Payment Method:</strong> ' + formatPaymentMethodLabel(order.payment_method) + '</p>';
    html += '<p class="mb-1"><strong>Shipping Address:</strong><br>' + (order.shipping_address || 'N/A') + '</p>';
    html += '</div>';
    html += '</div>';

    // Status Controls
    html += '<div class="row border-top border-bottom py-3 mb-4 bg-light">';
    html += '<div class="col-md-6">';
    html += '<div class="form-group mb-0">';
    html += '<label class="font-weight-bold">Order Status</label>';
    html += '<select class="form-control" onchange="updateStatus(' + order.id + ', this.value)">';
    var statuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'returned'];
    statuses.forEach(function(s) {
        var sel = s === order.status ? 'selected' : '';
        html += '<option value="' + s + '" ' + sel + '>' + s.charAt(0).toUpperCase() + s.slice(1) + '</option>';
    });
    html += '</select>';
    html += '</div></div>';

    html += '<div class="col-md-6">';
    html += '<div class="form-group mb-0">';
    html += '<label class="font-weight-bold">Payment Status</label>';
    html += '<select class="form-control" onchange="updatePaymentStatus(' + order.id + ', this.value)">';
    var payStatuses = ['unpaid', 'paid', 'refunded'];
    payStatuses.forEach(function(s) {
        var sel = s === order.payment_status ? 'selected' : '';
        html += '<option value="' + s + '" ' + sel + '>' + s.charAt(0).toUpperCase() + s.slice(1) + '</option>';
    });
    html += '</select>';
    html += '</div></div>';
    html += '</div>';

    // Notification Email status
    html += '<div class="card bg-light border p-3 mb-3 shadow-sm">';
    html += '<div class="d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">';
    html += '<div>';
    html += '<span class="font-weight-bold"><i class="fas fa-envelope mr-1 text-primary"></i> Dispatch / Out-for-Delivery Email:</span> ';
    if (order.delivering_notified_at) {
        html += '<span class="badge badge-success px-2 py-1"><i class="fas fa-check-circle mr-1"></i> Sent at ' + new Date(order.delivering_notified_at).toLocaleString('en-GB') + '</span>';
    } else {
        html += '<span class="badge badge-secondary px-2 py-1"><i class="fas fa-clock mr-1"></i> Not Sent</span>';
    }
    html += '</div>';
    html += '<button type="button" class="btn btn-sm btn-outline-primary" onclick="resendDeliveryEmail(' + order.id + ', this)">';
    html += '<i class="fas fa-paper-plane mr-1"></i> ' + (order.delivering_notified_at ? 'Resend Dispatch Email' : 'Send Dispatch Email Now');
    html += '</button>';
    html += '</div>';
    html += '</div>';

    // Tracking code display (if already set)
    if (order.tracking_code) {
        html += '<div class="alert alert-info d-flex align-items-center mb-3">';
        html += '<i class="fas fa-truck mr-2"></i>';
        html += '<span><strong>GHN Tracking Code:</strong> ' + order.tracking_code + '</span>';
        html += '<a href="https://donhang.ghn.vn/?order_code=' + order.tracking_code + '" target="_blank" class="btn btn-sm btn-info ml-auto"><i class="fas fa-external-link-alt mr-1"></i>Track on GHN</a>';
        html += '</div>';
    }

    // Dispute / Ticket Section
    if (order.dispute) {
        var d = order.dispute;
        var dBadge = 'badge-secondary';
        var dText = 'Pending';
        if (d.status === 'pending') { dBadge = 'badge-warning text-dark'; dText = 'Pending Review'; }
        else if (d.status === 'resolved_redeliver') { dBadge = 'badge-info'; dText = 'Redelivery Approved'; }
        else if (d.status === 'resolved_credit') { dBadge = 'badge-success'; dText = 'Credit Deducted'; }
        else if (d.status === 'rejected') { dBadge = 'badge-danger'; dText = 'Claim Rejected'; }

        html += '<div class="card border-warning mb-3 shadow-sm" style="border-left: 5px solid #f59e0b !important;">';
        html += '<div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center py-2">';
        html += '<span><i class="fas fa-exclamation-triangle mr-1"></i> <strong>Delivery Dispute Ticket (#DISP-' + String(d.id).padStart(4, '0') + ')</strong></span>';
        html += '<span class="badge ' + dBadge + ' px-2 py-1">' + dText + '</span>';
        html += '</div>';
        html += '<div class="card-body p-3">';
        html += '<div class="row">';
        html += '<div class="col-md-8">';
        html += '<p class="mb-1 small"><strong>Issue Type:</strong> ' + (d.issue_type || 'N/A') + '</p>';
        html += '<div class="mb-2 small font-italic bg-light p-2 rounded border" style="white-space:pre-line;">' + (d.details || 'No description') + '</div>';
        if (d.status === 'pending') {
            html += '<a href="disputes.php?search=' + order.id + '" class="btn btn-sm btn-warning text-dark font-weight-bold shadow-sm">';
            html += '<i class="fas fa-gavel mr-1"></i> Review &amp; Resolve Ticket Now';
            html += '</a>';
        } else {
            html += '<div class="small text-muted border-top pt-2">';
            html += '<strong>Resolution:</strong> ' + (d.resolution_action || d.status);
            if (d.deduction_amount > 0) html += ' | <strong>Deducted:</strong> ' + formatVndJs(d.deduction_amount);
            if (d.redelivery_date) html += ' | <strong>Redelivery Date:</strong> ' + d.redelivery_date;
            if (d.resolution_note) html += '<br><strong>Note:</strong> ' + d.resolution_note;
            html += '</div>';
            html += '<a href="disputes.php?search=' + order.id + '" class="btn btn-sm btn-outline-secondary mt-2">';
            html += '<i class="fas fa-history mr-1"></i> View Resolution Record';
            html += '</a>';
        }
        html += '</div>';
        html += '<div class="col-md-4 text-center border-left">';
        if (d.evidence_image) {
            html += '<label class="small font-weight-bold d-block text-muted">Delivery Slip / Evidence:</label>';
            html += '<a href="../' + d.evidence_image + '" target="_blank">';
            html += '<img src="../' + d.evidence_image + '" class="img-thumbnail rounded" style="max-height:100px; cursor:zoom-in;" title="Click to view original image">';
            html += '</a>';
            html += '<small class="d-block text-muted mt-1" style="font-size:11px;">Click to enlarge</small>';
        } else {
            html += '<span class="text-muted small">No photo attached</span>';
        }
        html += '</div></div></div></div>';
    }

    // Items Table
    html += '<h6 class="font-weight-bold">Order Items</h6>';
    if (order.items && order.items.length > 0) {
        html += '<div class="table-responsive"><table class="table table-bordered table-sm">';
        html += '<thead class="bg-light"><tr><th>Product</th><th>Unit Price</th><th>Quantity</th><th>Subtotal</th></tr></thead><tbody>';
        order.items.forEach(function(item) {
            var unitLabel = item.unit_name ? (' ' + item.unit_name) : '';
            html += '<tr>';
            html += '<td>' + (item.product_name || 'Product #' + item.product_id) + '</td>';
            html += '<td>' + formatVndJs(item.price_per_unit) + '</td>';
            html += '<td>' + item.quantity + unitLabel + '</td>';
            html += '<td class="font-weight-bold">' + formatVndJs(item.total_price) + '</td>';
            html += '</tr>';
        });
        html += '</tbody></table></div>';
    } else {
        html += '<p class="text-muted mb-4">No items found for this order.</p>';
    }

    // Order Logs Table
    html += '<h6 class="font-weight-bold mt-4">Order Logs (Audit History)</h6>';
    if (order.logs && order.logs.length > 0) {
        html += '<div class="table-responsive"><table class="table table-bordered table-sm">';
        html += '<thead class="bg-light"><tr><th>Date</th><th>Updated By</th><th>Note</th></tr></thead><tbody>';
        order.logs.forEach(function(log) {
            html += '<tr>';
            html += '<td>' + new Date(log.created_at).toLocaleString('en-GB') + '</td>';
            html += '<td>' + (log.username || 'User #' + log.user_id) + '</td>';
            html += '<td>' + log.note + '</td>';
            html += '</tr>';
        });
        html += '</tbody></table></div>';
    } else {
        html += '<p class="text-muted">No history logs found for this order.</p>';
    }

    $('#orderModalBody').html(html);
}

// Called when admin changes the status dropdown (in table or modal)
function updateStatus(id, status) {
    if (status === 'shipped') {
        $('#trackingOrderId').val(id);
        $('#trackingCodeInput').val('').removeClass('is-invalid');
        $('#trackingModal').modal('show');
        return;
    }
    _doUpdateStatus(id, status, '');
}

// Internal: send update to server
function _doUpdateStatus(id, status, tracking_code) {
    $.post('../app/handlers/admin_orders.php', {
        action: 'update_status',
        id: id,
        status: status,
        tracking_code: tracking_code
    }, function(response) {
        try {
            var res = typeof response === 'object' ? response : JSON.parse(response);
            if (res.status === 'success') {
                location.reload();
            } else {
                alert('Error updating status: ' + res.message);
            }
        } catch(e) {
            alert('Error connecting to server.');
        }
    });
}

// Confirm button in tracking modal
function submitTrackingCode() {
    var orderId = $('#trackingOrderId').val();
    var code = $('#trackingCodeInput').val().trim();
    if (!code) {
        $('#trackingCodeInput').addClass('is-invalid');
        return;
    }
    $('#trackingModal').modal('hide');
    _doUpdateStatus(orderId, 'shipped', code);
}

// Reset invalid state if modal is dismissed
$(document).on('hidden.bs.modal', '#trackingModal', function () {
    $('#trackingCodeInput').removeClass('is-invalid');
});

function updatePaymentStatus(id, payment_status) {
    $.post('../app/handlers/admin_orders.php', {action: 'update_payment', id: id, payment_status: payment_status}, function(response) {
        try {
            var res = typeof response === 'object' ? response : JSON.parse(response);
            if (res.status === 'success') {
                location.reload();
            } else {
                alert('Error updating payment status: ' + res.message);
            }
        } catch(e) {
            alert('Error connecting to server.');
        }
    });
}

function resendDeliveryEmail(id, btnElem) {
    var $btn = $(btnElem);
    var oldText = $btn.html();
    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Sending...');
    $.post('../app/handlers/admin_orders.php', {
        action: 'resend_delivery_email',
        id: id
    }, function(response) {
        try {
            var res = typeof response === 'object' ? response : JSON.parse(response);
            if (res.status === 'success') {
                alert(res.message || 'Dispatch email sent successfully!');
                viewOrder(id);
            } else {
                alert('Error: ' + (res.message || 'Could not send email.'));
                $btn.prop('disabled', false).html(oldText);
            }
        } catch(e) {
            alert('Server connection error.');
            $btn.prop('disabled', false).html(oldText);
        }
    });
}
