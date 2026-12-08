/**
 * Bad Debt / Loss Payment Frontend Handler for QMS Care
 */
$(function () {
    var bdInFlight = false;

    window.showBdToast = function (message, type) {
        type = type || 'success';
        if (typeof Swal !== 'undefined' && Swal.fire) {
            if (type === 'error' || type === 'warning' || type === 'info') {
                Swal.fire({
                    icon: type,
                    title: type === 'error' ? 'Validation Notice' : 'Notice',
                    html: '<div style="font-size: 14.5px; font-weight: 600; color: #334155; line-height: 1.5; padding: 4px 0;">' + message + '</div>',
                    position: 'center',
                    confirmButtonColor: type === 'info' ? '#2563eb' : '#dc2626',
                    confirmButtonText: '<i class="fa fa-check" style="margin-right: 4px;"></i> OK',
                    timer: 3500,
                    timerProgressBar: true
                });
            } else {
                Swal.fire({
                    icon: 'success',
                    title: 'Success',
                    html: '<div style="font-size: 14.5px; font-weight: 600; color: #334155; line-height: 1.5; padding: 4px 0;">' + message + '</div>',
                    position: 'center',
                    showConfirmButton: false,
                    timer: 2200,
                    timerProgressBar: true
                });
            }
        } else if (typeof window.showToast === 'function') {
            window.showToast(message, type === 'warning' ? 'error' : type, type === 'success' ? 'Success' : 'Notice');
        } else {
            alert(message);
        }
    };

    function createSettlementKey() {
        if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
            var arr = new Uint8Array(12);
            window.crypto.getRandomValues(arr);
            var hex = '';
            for (var i = 0; i < arr.length; i++) {
                hex += ('0' + arr[i].toString(16)).slice(-2);
            }
            return 'bd_' + hex;
        }
        return 'bd_' + Date.now() + '_' + Math.floor(Math.random() * 1000000);
    }

    // Clear error highlights on input
    $(document).on('input', '#modalBadDebtAmount, #modalBadDebtNote', function () {
        $(this).css({ 'border-color': '#cbd5e1', 'box-shadow': 'none' });
    });

    // Open Bad Debt Modal
    $(document).on('click', '.openBadDebtModalBtn', function (event) {
        event.preventDefault();
        if (bdInFlight) return;

        var $btn = $(this);
        var serviceId = Number($btn.attr('data-service-id') || 0);
        var customerId = Number($btn.attr('data-customer-id') || $('.customer_id').first().val() || 0);
        var serviceLabel = $btn.attr('data-service-label') || '';

        if (!serviceId || !customerId) {
            showBdToast('Missing customer or service information.', 'error');
            return;
        }

        bdInFlight = true;
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

        $.ajax({
            url: 'bad_debt_action.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'getBadDebtSettlement',
                customer_id: customerId,
                service_id: serviceId
            }
        }).done(function (result) {
            if (!result || !result.success) {
                showBdToast((result && result.message) ? result.message : 'Could not load service balance.', 'error');
                return;
            }
            var remaining = Number(result.remaining);
            if (!Number.isFinite(remaining) || remaining <= 0) {
                showBdToast('No remaining due balance for this service to mark as bad debt.', 'info');
                return;
            }

            var $modal = $('#badDebtModal');
            $modal.data('bd-customer-id', customerId)
                  .data('bd-service-id', serviceId)
                  .data('bd-remaining', result.remaining)
                  .data('bd-settlement-key', createSettlementKey());

            $('#badDebtModalServiceLabel').text(serviceLabel || result.service_label || result.service_type || '-');

            var invoicesHtml = '-';
            if (result.invoices && result.invoices.length > 0) {
                var invStrings = [];
                $.each(result.invoices, function (idx, inv) {
                    invStrings.push(inv.number + ' (₹' + inv.amount + ')');
                });
                invoicesHtml = invStrings.join(', ');
            }
            $('#badDebtModalInvoicesList').text(invoicesHtml);
            $('#badDebtInvoiceId').val(result.default_invoice_id || '');
            $('#badDebtInvoiceNo').val(result.default_invoice_no || '');

            $('#badDebtModalDueDisplay').text('₹' + remaining.toFixed(2));
            $('#modalBadDebtAmount').val(remaining.toFixed(2)).attr('max', remaining.toFixed(2)).css({ 'border-color': '#cbd5e1', 'box-shadow': 'none' });
            $('#modalBadDebtNote').val('').css({ 'border-color': '#cbd5e1', 'box-shadow': 'none' });
            $('#btnSaveBadDebt').prop('disabled', false).html('<i class="fa fa-check-circle" style="margin-right: 4px;"></i> Mark as Bad Debt');

            $modal.modal('show');
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not load service balance. Please retry.';
            showBdToast(msg, 'error');
        }).always(function () {
            bdInFlight = false;
            $btn.prop('disabled', false).html(origHtml);
        });
    });

    // Form submit prevention
    $(document).on('submit', '#badDebtForm', function (event) {
        event.preventDefault();
        $('#btnSaveBadDebt').trigger('click');
    });

    // Save Bad Debt
    $(document).on('click', '#btnSaveBadDebt', function () {
        if (bdInFlight) return;

        var $modal = $('#badDebtModal');
        var customerId = Number($modal.data('bd-customer-id') || 0);
        var serviceId = Number($modal.data('bd-service-id') || 0);
        var remaining = Number($modal.data('bd-remaining') || 0);
        var amount = Number($('#modalBadDebtAmount').val());
        var note = $.trim($('#modalBadDebtNote').val());

        if (!customerId || !serviceId || !Number.isFinite(amount) || amount <= 0 || Math.round(amount * 100) > Math.round(Math.abs(remaining) * 100)) {
            showBdToast('Enter an amount greater than zero, up to the remaining due balance (₹' + Math.abs(remaining).toFixed(2) + ').', 'error');
            $('#modalBadDebtAmount').focus().css({ 'border-color': '#ef4444', 'box-shadow': '0 0 0 3px rgba(239, 68, 68, 0.2)' });
            return;
        }

        if (note === '') {
            showBdToast('Please enter a note / reason for marking as Bad Debt.', 'error');
            $('#modalBadDebtNote').focus().css({ 'border-color': '#ef4444', 'box-shadow': '0 0 0 3px rgba(239, 68, 68, 0.2)' });
            return;
        }

        var key = $modal.data('bd-settlement-key') || createSettlementKey();
        $modal.data('bd-settlement-key', key);

        var $button = $(this);
        bdInFlight = true;
        $button.prop('disabled', true).html('<i class="fa fa-spinner fa-spin" style="margin-right: 4px;"></i> Saving...');

        $.ajax({
            url: 'bad_debt_action.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'markBadDebt',
                customer_id: customerId,
                service_id: serviceId,
                bad_debt_amount: amount,
                expected_remaining: remaining,
                settlement_key: key,
                note: note,
                invoice_id: $('#badDebtInvoiceId').val(),
                invoice_no: $('#badDebtInvoiceNo').val()
            }
        }).done(function (result) {
            if (!result || !result.success) {
                showBdToast((result && result.message) ? result.message : 'Bad Debt could not be saved.', 'error');
                return;
            }
            $modal.modal('hide');
            showBdToast('Loss payment of ₹' + amount.toFixed(2) + ' marked as Bad Debt successfully!', 'success');
            setTimeout(function () {
                window.location.reload();
            }, 850);
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Bad Debt could not be saved. Please retry.';
            showBdToast(msg, 'error');
        }).always(function () {
            bdInFlight = false;
            $button.prop('disabled', false).html('<i class="fa fa-check-circle" style="margin-right: 4px;"></i> Mark as Bad Debt');
        });
    });
});
