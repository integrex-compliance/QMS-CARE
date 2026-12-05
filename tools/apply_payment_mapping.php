<?php
// CLI only: php tools/apply_payment_mapping.php [--apply] [--customer=139] [--rollback=batch_id]
//
// Preview never writes to the database. Apply writes the links the mapping
// engine proposed: invoice to service, and receipt to invoice. Both are
// recorded in the audit tables so they can be undone.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../service_payment_mapping.php';
require_once __DIR__ . '/../dbConnect.php';

function mappingWrite($path, $content) {
    if (file_put_contents($path, $content, LOCK_EX) === false) throw new RuntimeException('Cannot write report: ' . $path);
}
function mappingEscape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

function mappingSummary(array $invoiceMap, array $receiptMap) {
    return ['invoice_service' => $invoiceMap['summary'], 'receipt_invoice' => $receiptMap['summary'],
        'invoice_links' => count($invoiceMap['links']), 'receipt_links' => count($receiptMap['links'])];
}

/**
 * Write the proposed links.
 *
 * Only rows that are still unlinked are touched, so nothing that a person
 * linked by hand is moved or overwritten.
 */
function mappingApply(PDO $db, array $invoiceMap, array $receiptMap, array $invoiceServices) {
    return applyPaymentMapping($db, $invoiceMap, $receiptMap, $invoiceServices);
}

function mappingHtml(array $ledger, array $invoiceMap, array $receiptMap) {
    $html = '<!doctype html><meta charset="utf-8"><title>Service-wise payment mapping</title><style>body{font:14px system-ui;margin:28px;color:#16304a}table{border-collapse:collapse;width:100%}th,td{padding:8px;border:1px solid #d5dce5;text-align:left;vertical-align:top}th{background:#edf3fa;position:sticky;top:0}small{color:#53657a}h2{margin-top:28px}.new{background:#effcf3}.review{background:#fff9e9}</style><h1>Service-wise payment mapping</h1><p>Preview only. Nothing is written until the apply step.</p>';
    $html .= '<p><b>Invoice to service</b>: ';
    foreach ($invoiceMap['summary'] as $status => $count) $html .= mappingEscape($status) . ': <b>' . $count . '</b> &nbsp; ';
    $html .= '</p><p><b>Receipt to invoice</b>: ';
    foreach ($receiptMap['summary'] as $status => $count) $html .= mappingEscape($status) . ': <b>' . $count . '</b> &nbsp; ';
    $html .= '</p><h2>New invoice to service links</h2><table><thead><tr><th>Invoice</th><th>Date</th><th>Amount</th><th>Service</th><th>Evidence</th></tr></thead><tbody>';
    foreach ($invoiceMap['links'] as $invoiceId => $serviceId) {
        $row = $invoiceMap['rows'][$invoiceId];
        $html .= '<tr class="new"><td>#' . $invoiceId . ' · Client ' . mappingEscape($row['customer_id']) . '</td><td>' . mappingEscape($row['invoice_date']) . '</td><td>INR ' . number_format(($row['gross_cents'] ?? 0) / 100, 2) . '</td><td>Service #' . $serviceId . '</td><td>' . mappingEscape(implode('; ', $row['reasons'])) . '</td></tr>';
    }
    $html .= '</tbody></table><h2>New receipt to invoice links</h2><table><thead><tr><th>Receipt</th><th>Service</th><th>Invoice</th><th>Evidence</th></tr></thead><tbody>';
    foreach ($receiptMap['links'] as $receiptId => $invoiceId) {
        $row = $receiptMap['rows'][$receiptId];
        $html .= '<tr class="new"><td>#' . $receiptId . '</td><td>Service #' . (int)$row['service_id'] . '</td><td>Invoice #' . $invoiceId . '</td><td>' . mappingEscape(implode('; ', $row['reasons'])) . '</td></tr>';
    }
    return $html . '</tbody></table>';
}

try {
    $options = getopt('', ['customer:', 'apply', 'rollback:', 'help']);
    if (isset($options['help'])) {
        echo "Preview:  php tools/apply_payment_mapping.php [--customer=139]\nApply:    php tools/apply_payment_mapping.php --apply\nUndo:     php tools/apply_payment_mapping.php --rollback=batch_id\n";
        exit;
    }
    if (isset($options['rollback'])) {
        require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
        ensureLegacyLinkAudit($db);
        $count = rollbackLegacyInvoiceBatch($db, $options['rollback'], true);
        echo 'Reverted ' . $count . ' service and receipt links.' . PHP_EOL;
        exit;
    }
    $ledger = paymentLedgerSnapshot($db);
    $invoiceMap = paymentMapInvoiceServices($ledger);
    $invoiceServices = paymentEffectiveServices($ledger, $invoiceMap);
    $receiptMap = paymentMapReceiptInvoices($ledger, $invoiceServices);
    $summary = mappingSummary($invoiceMap, $receiptMap);

    if (isset($options['apply'])) {
        require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
        ensureLegacyLinkAudit($db);
        $result = mappingApply($db, $invoiceMap, $receiptMap, $invoiceServices);
        echo json_encode($result + ['summary' => $summary], JSON_PRETTY_PRINT) . PHP_EOL;
        exit;
    }

    $dir = __DIR__ . '/../tmp/payment-mapping';
    if (!is_dir($dir) && !mkdir($dir, 0770, true)) throw new RuntimeException('Cannot create report directory.');
    mappingWrite($dir . '/.htaccess', "Require all denied\n");
    $stamp = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
    mappingWrite($dir . '/preview_' . $stamp . '.json', json_encode(['summary' => $summary,
        'invoice_links' => $invoiceMap['links'], 'receipt_links' => $receiptMap['links']], JSON_PRETTY_PRINT));
    mappingWrite($dir . '/preview_' . $stamp . '.html', mappingHtml($ledger, $invoiceMap, $receiptMap));
    echo json_encode(['summary' => $summary, 'preview' => realpath($dir . '/preview_' . $stamp . '.html')], JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
