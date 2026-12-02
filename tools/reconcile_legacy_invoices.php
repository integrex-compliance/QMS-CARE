<?php
// CLI only: php tools/reconcile_legacy_invoices.php [--customer=139]
// Preview never writes to the database. Apply uses the exact preview snapshot.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
require_once __DIR__ . '/../dbConnect.php';

function reconciliationWrite($path, $content) {
    if (file_put_contents($path, $content, LOCK_EX) === false) throw new RuntimeException('Cannot write report: ' . $path);
}
function reconciliationEscape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function reconciliationHtml(array $report) {
    $html = '<!doctype html><meta charset="utf-8"><title>Old invoice service reconciliation</title><style>body{font:14px system-ui;margin:28px;color:#16304a}table{border-collapse:collapse;width:100%}th,td{padding:9px;border:1px solid #d5dce5;text-align:left;vertical-align:top}th{background:#edf3fa;position:sticky;top:0}.auto_link{background:#effcf3}.linked_review,.review{background:#fff9e9}small{color:#53657a}summary{cursor:pointer}button,select{padding:8px;margin:8px}li{margin:5px 0}</style><h1>Old invoice service reconciliation</h1><p>Preview only. Existing payments and invoice amounts stay unchanged. Scores rank evidence; they are not accuracy percentages.</p><p>';
    foreach ($report['plan']['summary'] as $status => $count) $html .= reconciliationEscape($status) . ': <b>' . $count . '</b> &nbsp; ';
    $html .= '</p><label>Show <select onchange="for(const r of document.querySelectorAll(\'table:first-of-type tbody tr\'))r.hidden=this.value!==\'all\'&&r.dataset.status!==this.value"><option value="all">All</option>';
    foreach ($report['plan']['summary'] as $status => $count) $html .= '<option>' . reconciliationEscape($status) . '</option>';
    $html .= '</select></label><table><thead><tr><th>Client / invoice</th><th>Date / gross</th><th>Proposed service</th><th>Decision and evidence</th></tr></thead><tbody>';
    foreach ($report['plan']['rows'] as $row) {
        $status = reconciliationEscape($row['status']);
        $html .= '<tr class="' . $status . '" data-status="' . $status . '"><td>Client #' . reconciliationEscape($row['customer_id']) . '<br><b>' . reconciliationEscape($row['invoice_no']) . '</b> (#' . $row['invoice_id'] . ')<br><small>' . reconciliationEscape($row['description']) . '</small></td><td>' . reconciliationEscape($row['invoice_date']) . '<br>INR ' . number_format(($row['gross_cents'] ?? 0) / 100, 2) . '</td><td>';
        $top = $row['candidates'][0] ?? null;
        if ($row['old_service_id']) $html .= 'Existing #' . $row['old_service_id'] . '<br>';
        if ($top) $html .= reconciliationEscape($top['service_name'] . ' / ' . $top['stage']) . ' #' . $top['service_id'];
        $html .= '</td><td><b>' . $status . '</b><ul>';
        foreach ($row['reasons'] as $reason) $html .= '<li>' . reconciliationEscape($reason) . '</li>';
        $html .= '</ul><details><summary>Compare candidates</summary><ul>';
        foreach ($row['candidates'] as $c) $html .= '<li>#' . $c['service_id'] . ' ' . reconciliationEscape($c['service_name'] . ' ' . $c['stage']) . ' — score ' . $c['score'] . ': ' . reconciliationEscape(implode('; ', $c['reasons'])) . '</li>';
        $html .= '</ul></details></td></tr>';
    }
    $html .= '</tbody></table><h2>Receipt assignments</h2><table><thead><tr><th>Receipt ID</th><th>Invoice ID</th></tr></thead><tbody>';
    foreach ($report['receipt_links'] as $rid => $id) $html .= '<tr><td>' . (int)$rid . '</td><td>' . (int)$id . '</td></tr>';
    $html .= '</tbody></table><h2>Receipts requiring review</h2><table><thead><tr><th>Client / receipt</th><th>Recorded service</th><th>Deposit date / bank</th><th>Cash / adjustments</th><th>Reason</th></tr></thead><tbody>';
    foreach ($report['receipt_review'] as $r) {
        $html .= '<tr><td>Client #' . reconciliationEscape($r['customer']) . ', receipt #' . $r['receipt'] . '</td><td>' . reconciliationEscape($r['service'])
            . '</td><td>' . reconciliationEscape($r['date'] . ' ' . $r['bank']) . '</td><td>INR ' . number_format($r['cash'] / 100, 2)
            . ' / ' . number_format($r['adjustments'] / 100, 2) . '</td><td>' . reconciliationEscape($r['reason']) . '</td></tr>';
    }
    return $html . '</tbody></table>';
}

try {
    $options = getopt('', ['customer:', 'apply:', 'rollback:', 'help']);
    if (isset($options['help'])) {
        echo "Preview: php tools/reconcile_legacy_invoices.php [--customer=139]\nApply preview: php tools/reconcile_legacy_invoices.php --apply=path/to/report.json\nUndo batch: php tools/reconcile_legacy_invoices.php --rollback=batch_id\nApply saves verified invoice-to-service and receipt-to-invoice links.\n";
        exit;
    }
    if (isset($options['apply']) && isset($options['rollback'])) throw new RuntimeException('Choose apply OR rollback.');
    $dir = __DIR__ . '/../tmp/invoice-reconciliation';
    if (!is_dir($dir) && !mkdir($dir, 0770, true)) throw new RuntimeException('Cannot create report directory.');
    reconciliationWrite($dir . '/.htaccess', "Require all denied\n");
    if (isset($options['apply']) || isset($options['rollback'])) {
        require_once __DIR__ . '/../payment_schema.php';
        ensurePaymentSchema($db);
        ensureLegacyLinkAudit($db);
    }
    if (isset($options['rollback'])) {
        $count = rollbackLegacyInvoiceBatch($db, $options['rollback'], true);
        echo 'Reverted ' . $count . ' service and receipt links.' . PHP_EOL; exit;
    }
    if (isset($options['apply'])) {
        $report = json_decode(file_get_contents($options['apply']), true, 512, JSON_THROW_ON_ERROR);
        echo json_encode(applyLegacyInvoiceReport($db, $report), JSON_PRETTY_PRINT) . PHP_EOL; exit;
    }
    $customer = isset($options['customer']) ? (string)$options['customer'] : null;
    $db->beginTransaction();
    $data = loadLegacyInvoiceData($db, $customer);
    $db->commit();
    $report = legacyLinkReport($data, $customer);
    $services = array_column($data['services'], null, 'service_id');
    $clientInvoices = []; $serviceInvoices = [];
    foreach ($report['plan']['rows'] as $invoice) {
        $clientInvoices[$invoice['customer_id']] = true;
        $sid = $invoice['old_service_id'] ?: ($invoice['status'] === 'auto_link' ? $invoice['service_id'] : null);
        if ($sid) $serviceInvoices[$sid] = true;
    }
    $report['receipt_review'] = [];
    foreach ($data['payments'] as $row) {
        $p = legacyInvoicePayment($row);
        if (strtoupper($row['is_delete'] ?? 'N') === 'Y' || !empty($row['invoice_id']) || isset($report['receipt_links'][$p['id']]) || $p['cleared'] <= 0) continue;
        $s = $services[$row['service_id']];
        $reason = 'Invoice reference needs confirmation from the payment advice or books';
        if (!isset($clientInvoices[$s['customer_id']])) $reason = 'No active invoice recorded for this customer';
        elseif (!isset($serviceInvoices[$s['service_id']])) $reason = 'No invoice linked to this service';
        $report['receipt_review'][] = ['receipt' => $p['id'], 'customer' => $s['customer_id'], 'service' => trim(($s['service_name'] ?? '') . ' ' . $s['service_type']) . ' #' . $s['service_id'],
            'date' => $row['consulting_deposit_date'], 'bank' => $row['bank_ac'], 'cash' => $p['cash'], 'adjustments' => $p['cleared'] - $p['cash'], 'reason' => $reason];
    }
    $path = $dir . '/preview_' . ($customer === null ? 'all' : preg_replace('/[^a-zA-Z0-9_-]/', '_', $customer)) . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
    reconciliationWrite($path . '.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    reconciliationWrite($path . '.html', reconciliationHtml($report));
    echo json_encode(['summary' => $report['plan']['summary'], 'receipt_links' => count($report['receipt_links']), 'json_report' => realpath($path . '.json'), 'html_report' => realpath($path . '.html')], JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1);
}
