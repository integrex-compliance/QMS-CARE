<?php
if (!isset($clientLedger)) return;
$ledgerEscape = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$ledgerMoney = function ($value) { return '&#8377;' . number_format($value / 100, 2); };
$ledgerDate = function ($value) {
    $date = DateTime::createFromFormat('!Y-m-d', substr((string) $value, 0, 10));
    return $date && $date->format('Y-m-d') === substr((string) $value, 0, 10) ? $date->format('d.m.Y') : '-';
};
$ledgerTotals = $clientLedger['totals'];
$ledgerConsulting = $clientLedger['consulting_totals'];
$ledgerExternal = $clientLedger['external_totals'];
$ledgerServices = $clientLedger['services'];
$ledgerServiceRows = array_values(array_filter($ledgerServices, function ($group) {
    return $group['amount'] != 0 || $group['received'] != 0 || $group['tds'] != 0 || $group['short'] != 0 || $group['loss'] != 0 || ($group['invoice_count'] ?? 0) > 0;
}));
usort($ledgerServiceRows, function ($a, $b) {
    return ((int) $b['invoice_total'] <=> (int) $a['invoice_total']) ?: strcmp((string) $a['label'], (string) $b['label']);
});
?>
<div id="client-ledger-content" class="client-ledger">
    <div class="ledger-heading">
        <div class="ledger-heading-title">
            <span class="ledger-heading-icon"><i class="fa fa-book" aria-hidden="true"></i></span>
            <div>
                <strong>Client Ledger</strong>
                <span class="ledger-heading-sub"><?php echo $ledgerEscape($customer['company_name'] ?? ''); ?></span>
            </div>
        </div>
        <span class="ledger-scope-pill"><i class="fa fa-th-large" aria-hidden="true"></i> All services</span>
    </div>

    <section class="ledger-invoices" aria-label="Client invoices">
        <div class="ledger-card">
            <?php
            $ledgerIssuedCount = count($clientLedger['invoices']);
            $ledgerUnlinkedCount = 0;
            foreach ($clientLedger['invoices'] as $ledgerInvRow) {
                if (empty($ledgerInvRow['service_id'])) $ledgerUnlinkedCount++;
            }
            $ledgerLinkedCount = $ledgerIssuedCount - $ledgerUnlinkedCount;
            ?>
            <h4 class="ledger-section-title">
                <span><i class="fa fa-file-text-o" aria-hidden="true"></i> Invoices</span>
                <span class="ledger-header-pills">
                    <small class="ledger-count-pill"><?php echo $ledgerIssuedCount; ?> issued</small>
                    <small class="ledger-count-pill is-linked-pill"><?php echo $ledgerLinkedCount; ?> linked</small>
                    <?php if ($ledgerUnlinkedCount > 0) { ?>
                        <small class="ledger-count-pill is-unlinked-pill"><?php echo $ledgerUnlinkedCount; ?> unlinked</small>
                    <?php } ?>
                </span>
            </h4>
            <div class="table-responsive">
                <table class="table table-hover ledger-invoice-table">
                    <thead><tr><th>Invoice No.</th><th>Date</th><th class="ledger-invoice-amount">Amount</th><th>Linked Service</th><th class="ledger-invoice-actions-col">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($clientLedger['invoices'] as $invoice) { ?>
                        <tr>
                            <td class="ledger-invoice-no-cell">
                                <span class="ledger-invoice-no"><?php echo $ledgerEscape(($invoice['firm_abbrevation'] ?? '') . '/' . $invoice['invoice_no']); ?></span>
                                <details class="ledger-invoice-description"><summary>Details</summary><div class="ledger-invoice-meta">
                                    <small><?= $ledgerEscape($invoice['firm_name'] ?? '') ?></small>
                                    <small><?= $ledgerEscape($invoice['svc_desc'] ?? '') ?></small>
                                </div></details>
                            </td>
                            <td class="ledger-invoice-date"><?php echo $ledgerEscape($ledgerDate($invoice['invoice_date'])); ?></td>
                            <td class="ledger-invoice-amount"><?php echo $ledgerMoney(clientLedgerMoney($invoice['total_amount'])); ?></td>
                            <td class="ledger-invoice-service">
                                <?php if (!empty($invoice['service_id'])) { ?>
                                    <div class="ledger-link-cell is-linked" title="<?= $ledgerEscape($invoice['service_label']) ?> #<?= (int) $invoice['service_id'] ?>">
                                        <span class="ledger-link-badge"><i class="fa fa-link" aria-hidden="true"></i> Linked</span>
                                        <span class="ledger-service-name"><?= $ledgerEscape($invoice['service_label']) ?> <small>#<?= (int) $invoice['service_id'] ?></small></span>
                                    </div>
                                <?php } else { ?>
                                    <div class="ledger-link-cell is-unlinked" title="Not linked to any service">
                                        <span class="ledger-link-badge"><i class="fa fa-unlink" aria-hidden="true"></i> Unlinked</span>
                                    </div>
                                <?php } ?>
                            </td>
                            <td class="ledger-invoice-actions">
                                <a class="viewInvoice ledger-action-btn" data-id="<?php echo (int) $invoice['invoice_id']; ?>" data-invoice="<?php echo $ledgerEscape($invoice['invoice_no']); ?>" data-customer="<?php echo (int) $invoice['customer_id']; ?>" title="View invoice PDF" aria-label="View invoice PDF" role="button" tabindex="0"><i class="fa fa-file-pdf-o" aria-hidden="true"></i></a>
                                <a class="editInvoice ledger-action-btn" data-id="<?php echo (int) $invoice['invoice_id']; ?>" data-firm="<?php echo (int) $invoice['firm_id']; ?>" data-customer="<?php echo (int) $invoice['customer_id']; ?>" title="Edit invoice" aria-label="Edit invoice" role="button" tabindex="0"><i class="fa fa-pencil-square-o" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    <?php } ?>
                    <?php if (!$clientLedger['invoices']) { ?><tr><td colspan="5" class="ledger-empty-row">No invoices issued for this client.</td></tr><?php } ?>
                    </tbody>
                    <tfoot><tr><th colspan="2">Total Invoiced</th><td class="ledger-invoice-amount"><?php echo $ledgerMoney($ledgerTotals['invoiced']); ?></td><td colspan="2"></td></tr></tfoot>
                </table>
            </div>
        </div>
    </section>

    <section class="ledger-summary" aria-label="Payment summary">
        <?php
        $consultDueClass = $ledgerTotals['pending'] > 0 ? 'is-red' : 'is-dark';
        $consultExceedClass = $ledgerTotals['advance'] > 0 ? 'is-green' : 'is-dark';
        $extDueClass = $ledgerExternal['pending'] > 0 ? 'is-red' : 'is-dark';
        $extExceedClass = $ledgerExternal['advance'] > 0 ? 'is-green' : 'is-dark';
        ?>

        <div class="ledger-consolidated-card is-consulting">
            <div class="ledger-bar-header">
                <span class="ledger-header-left">
                    <span class="ledger-header-icon"><i class="fa fa-briefcase" aria-hidden="true"></i></span>
                    <span class="ledger-header-title">SUMMARY - CONSULTANCY</span>
                </span>
                <span class="ledger-header-pill">Consultancy Summary</span>
            </div>
            <div class="ledger-strip-grid ledger-strip-7">
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-file-text-o is-blue" aria-hidden="true"></i> INVOICE TOTAL</div>
                    <div class="ledger-strip-value is-dark"><?php echo $ledgerMoney($ledgerTotals['invoiced']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-check-circle is-green" aria-hidden="true"></i> PAYMENT RECEIVED</div>
                    <div class="ledger-strip-value is-green"><?php echo $ledgerMoney($ledgerTotals['received']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-percent <?php echo $ledgerTotals['tds'] > 0 ? 'is-amber' : 'is-muted'; ?>" aria-hidden="true"></i> TDS DEDUCTED</div>
                    <div class="ledger-strip-value <?php echo $ledgerTotals['tds'] > 0 ? 'is-amber' : 'is-dark'; ?>"><?php echo $ledgerMoney($ledgerTotals['tds']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-minus-circle <?php echo $ledgerTotals['short'] > 0 ? 'is-purple' : 'is-muted'; ?>" aria-hidden="true"></i> SHORT SETTLE</div>
                    <div class="ledger-strip-value <?php echo $ledgerTotals['short'] > 0 ? 'is-purple' : 'is-dark'; ?>"><?php echo $ledgerMoney($ledgerTotals['short']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-ban <?php echo $ledgerTotals['loss'] > 0 ? 'is-red' : 'is-muted'; ?>" aria-hidden="true"></i> BAD DEBTS</div>
                    <div class="ledger-strip-value <?php echo $ledgerTotals['loss'] > 0 ? 'is-red' : 'is-dark'; ?>"><?php echo $ledgerMoney($ledgerTotals['loss']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-exclamation-circle <?php echo $ledgerTotals['pending'] > 0 ? 'is-red' : 'is-muted'; ?>" aria-hidden="true"></i> DUE AMOUNT</div>
                    <div class="ledger-strip-value <?php echo $consultDueClass; ?>"><?php echo $ledgerMoney($ledgerTotals['pending']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-plus-circle <?php echo $ledgerTotals['advance'] > 0 ? 'is-green' : 'is-muted'; ?>" aria-hidden="true"></i> EXCEED PAYMENT</div>
                    <div class="ledger-strip-value <?php echo $consultExceedClass; ?>"><?php echo $ledgerMoney($ledgerTotals['advance']); ?></div>
                </div>
            </div>
        </div>

        <div class="ledger-consolidated-card is-external">
            <div class="ledger-bar-header">
                <span class="ledger-header-left">
                    <span class="ledger-header-icon"><i class="fa fa-university" aria-hidden="true"></i></span>
                    <span class="ledger-header-title">SUMMARY - EXTERNAL PARTY</span>
                </span>
                <span class="ledger-header-pill">External Party Summary</span>
            </div>
            <div class="ledger-strip-grid ledger-strip-4">
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-university is-purple" aria-hidden="true"></i> TOTAL AMOUNT</div>
                    <div class="ledger-strip-value is-dark"><?php echo $ledgerMoney($ledgerExternal['amount']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-check-circle is-green" aria-hidden="true"></i> PAYMENT RECEIVED</div>
                    <div class="ledger-strip-value is-green"><?php echo $ledgerMoney($ledgerExternal['received']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-exclamation-circle <?php echo $ledgerExternal['pending'] > 0 ? 'is-red' : 'is-muted'; ?>" aria-hidden="true"></i> DUE AMOUNT</div>
                    <div class="ledger-strip-value <?php echo $extDueClass; ?>"><?php echo $ledgerMoney($ledgerExternal['pending']); ?></div>
                </div>
                <div class="ledger-strip-cell">
                    <div class="ledger-strip-label"><i class="fa fa-plus-circle <?php echo $ledgerExternal['advance'] > 0 ? 'is-green' : 'is-muted'; ?>" aria-hidden="true"></i> EXCEED PAYMENT</div>
                    <div class="ledger-strip-value <?php echo $extExceedClass; ?>"><?php echo $ledgerMoney($ledgerExternal['advance']); ?></div>
                </div>
            </div>
        </div>
    </section>
</div>
