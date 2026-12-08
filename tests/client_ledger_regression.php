<?php
require_once __DIR__ . '/../client_ledger.php';
function ledgerCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$services = [
    ['service_id' => 1, 'service_type' => 'CA', 'created_at' => '2025-01-01', 'is_delete' => 'N'],
    ['service_id' => 2, 'service_type' => 'SA-1', 'created_at' => '2026-01-01', 'is_delete' => 'N'],
    ['service_id' => 3, 'service_type' => 'RC', 'is_delete' => 'Y'],
];
$payments = [
    ['service_id' => 1, 'consulting_amount_decided' => '1000.10', 'consulting_payment_received' => '600.05', 'tds_deducted' => '100', 'consulting_deposit_date' => '2025-02-01'],
    ['service_id' => 1, 'consulting_fees' => 'TDS', 'consulting_amount_decided' => '50', 'consulting_payment_received' => '50'],
    ['service_id' => 1, 'consulting_fees' => 'Short settlement', 'consulting_amount_decided' => '20'],
    ['service_id' => 1, 'consulting_fees' => 'Loss', 'bad_debt' => '30'],
    ['service_id' => 2, 'consulting_amount_decided' => '200', 'consulting_payment_received' => '250', 'consulting_deposit_date' => '2026-02-01'],
    ['service_id' => 3, 'consulting_amount_decided' => '99999', 'consulting_payment_received' => '99999'],
    ['service_id' => 1, 'consulting_amount_decided' => '99999', 'is_delete' => 'Y'],
];
$cb = [['service_id' => 1, 'amount_decided' => '500', 'payment_received' => '400', 'deposit_date' => '2025-03-01']];
$invoices = [['total_amount' => '1500', 'is_deleted' => 'NO'], ['total_amount' => '9000', 'is_deleted' => 'Yes']];
$ledger = buildClientLedger($services, $payments, $cb, $invoices);
$t = $ledger['totals'];
ledgerCheck($t['amount'] === 120010, 'Amounts decided must exclude legacy adjustments and deleted records');
ledgerCheck($t['received'] === 85005, 'Cash receipts must exclude CB and exclude TDS-only records');
ledgerCheck($t['tds'] === 15000 && $t['short'] === 2000 && $t['loss'] === 3000, 'All adjustment types must remain separate');
ledgerCheck($t['invoiced'] === 150000, 'Only the live invoices count towards the invoice total');
ledgerCheck($t['pending'] === 150000 - 85005 - 15000 - 2000 - 3000, 'Pending must be what is invoiced and still unpaid');
ledgerCheck($t['balance'] === 15005 && $t['pending'] !== $t['balance'], 'The decided balance and the invoice balance are different figures');

// Consultancy money and external party money are kept apart.
$c = $ledger['consulting_totals'];
$x = $ledger['external_totals'];
ledgerCheck($c['amount'] === 120010 && $c['received'] === 85005, 'Consultancy totals must hold consultancy money only');
ledgerCheck($c['tds'] === 15000 && $c['short'] === 2000 && $c['loss'] === 3000, 'Consultancy adjustments stay with the consultancy');
ledgerCheck($x['amount'] === 50000 && $x['received'] === 40000, 'External party totals must hold external party money only');
ledgerCheck($x['pending'] === 10000, 'External party balance due is decided minus received');
ledgerCheck($c['received'] === $t['received'], 'Only consultancy contributes to the client total received');
ledgerCheck($c['amount'] === $t['amount'], 'Only consultancy contributes to the client total decided');

ledgerCheck($ledger['services'][2]['balance'] === -5000, 'Service advances must remain signed when consolidating');
ledgerCheck(end($ledger['entries'])['balance'] === $t['balance'], 'Running ledger must reconcile to summary');
ledgerCheck(end($ledger['entries'])['date'] === '', 'Undated entries must be last');
$empty = buildClientLedger([], [], [], []);
ledgerCheck($empty['totals']['pending'] === 0 && !$empty['entries'], 'Empty client must have a zero ledger');
$advance = buildClientLedger([$services[0]], [['service_id' => 1, 'consulting_payment_received' => '100.25']], [], []);
ledgerCheck($advance['totals']['advance'] === 10025 && $advance['totals']['pending'] === 0, 'Advance cannot become negative pending');
ledgerCheck($advance['missingAmounts'] === 1, 'Incomplete financial data must be visible');

// Every invoice must be able to name the service it belongs to.
$linked = buildClientLedger($services, $payments, $cb,
    [['invoice_id' => 7, 'total_amount' => '1500', 'is_deleted' => 'No'], ['invoice_id' => 8, 'total_amount' => '9000', 'is_deleted' => 'Yes']],
    [7 => ['service_id' => 1, 'label' => 'ISO 9001 · CA', 'suggested' => false]]);
ledgerCheck(count($linked['invoices']) === 1, 'A deleted invoice is left out of the ledger');
ledgerCheck($linked['invoices'][0]['service_id'] === 1 && $linked['invoices'][0]['service_label'] === 'ISO 9001 · CA', 'An invoice shows the service it belongs to');
ledgerCheck($linked['services'][1]['invoice_count'] === 1 && $linked['services'][1]['invoice_total'] === 150000, 'The service carries the invoices raised on it');
ledgerCheck($linked['services'][1]['due'] === 150000 - 60005 - 15000 - 2000 - 3000, 'The service balance due is invoiced against consultancy receipts and adjustments');
$unlinked = buildClientLedger($services, $payments, $cb, [['invoice_id' => 9, 'total_amount' => '1500', 'is_deleted' => 'No']]);
ledgerCheck($unlinked['invoices'][0]['service_id'] === null && $unlinked['invoices'][0]['service_label'] === '', 'An invoice without a service says so');

$suggested = buildClientLedger($services, [], $cb, [['invoice_id' => 10, 'total_amount' => 500]],
    [10 => ['service_id' => 1, 'label' => 'CA', 'suggested' => true]]);
ledgerCheck($suggested['services'][1]['invoice_count'] === 1 && $suggested['services'][1]['invoice_total'] === 50000, 'System matches count towards their service');
ledgerCheck($suggested['unallocated']['count'] === 0 && $suggested['totals']['pending'] === 50000, 'A matched invoice counts once and stays pending until settled');

// Check customer scoping and soft-deletion against a real SQL engine, without production writes.
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE services (service_id INTEGER, customer_id INTEGER, service_type TEXT, created_at TEXT, is_delete TEXT)');
$db->exec('CREATE TABLE consulting (service_id, consulting_amount_decided, consulting_payment_received, is_delete)');
$db->exec('CREATE TABLE certification_body (service_id, amount_decided, payment_received, is_delete)');
$db->exec("INSERT INTO services VALUES (1, 60, 'CA', '2025-01-01', 'N'), (2, 61, 'CA', '2025-01-01', 'N'), (3, 60, 'RC', '2025-01-01', 'Y')");
$db->exec("INSERT INTO consulting VALUES (1, 100, 20, 'N'), (2, 9999, 9999, 'N'), (1, 9999, 9999, 'Y'), (3, 9999, 9999, 'N')");
$db->exec("INSERT INTO certification_body VALUES (1, 50, 10, 'N')");
$scoped = loadClientLedger($db, 60, []);
ledgerCheck($scoped['totals']['amount'] === 10000 && $scoped['totals']['received'] === 2000 && $scoped['external_totals']['received'] === 1000, 'Queries must isolate the client and exclude deleted rows/services');

// Verify rendered summary view shows overall client totals across all services for TDS, Short Settle, and Bad Debts.
$clientLedger = $ledger;
$customer = ['company_name' => 'Multi Service Client'];
ob_start();
include __DIR__ . '/../include/client_ledger_view.php';
$ledgerHtml = ob_get_clean();
ledgerCheck(strpos($ledgerHtml, 'TDS DEDUCTED') !== false && strpos($ledgerHtml, '150.00') !== false, 'Consultancy summary must display total TDS deducted across all services');
ledgerCheck(strpos($ledgerHtml, 'SHORT SETTLE') !== false && strpos($ledgerHtml, '20.00') !== false, 'Consultancy summary must display total Short Settle across all services');
ledgerCheck(strpos($ledgerHtml, 'BAD DEBTS') !== false && strpos($ledgerHtml, '30.00') !== false, 'Consultancy summary must display total Bad Debts across all services');

echo "PASS: ledger totals, receipt types, adjustments, invoice deduplication, advances, running balances, empty/incomplete data and SQL scoping\n";
