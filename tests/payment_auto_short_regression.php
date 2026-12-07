<?php
require_once __DIR__ . '/../include/due_payment_report.php';

function shortCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE customer_details(customer_id INTEGER, company_name TEXT, is_delete TEXT);
    CREATE TABLE services(service_id INTEGER, customer_id INTEGER, service_type TEXT, is_delete TEXT,
        audit_date TEXT, consulting_firm TEXT, created_at TEXT, service_name TEXT);
    CREATE TABLE consulting_firm(consulting_firm_id INTEGER, firm_abbrevation TEXT, firm_name TEXT);
    CREATE TABLE consulting_abbrevation(bank_abbr TEXT, firm_ids TEXT);
    CREATE TABLE invoice_details(invoice_id INTEGER, customer_id INTEGER, service_id INTEGER, firm_id INTEGER, invoice_no TEXT,
        invoice_date TEXT, svc_desc TEXT, total_amount TEXT, is_deleted TEXT, net_price TEXT);
    CREATE TABLE consulting(consulting_id INTEGER, service_id INTEGER, invoice_id INTEGER, consulting_payment_received TEXT,
        consulting_deposit_date TEXT, consulting_fees TEXT, consulting_comment TEXT, consulting_chque_details TEXT,
        bank_ac TEXT, consulting_amount_decided TEXT, tds_deducted TEXT, short_settle TEXT, bad_debt TEXT, is_delete TEXT);");

$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01','');");

$db->exec("INSERT INTO consulting VALUES
    (1,11,NULL,'10000','2024-02-01','Payment','','NEFT-1','','6000','0','0','0','N');");
$r = loadDuePaymentReport($db, '2024-06-01');
shortCheck($r['excess_total'] === 400000 && $r['total'] === 0, 'Without an invoice, payment above agreed fee is excess and nothing is due');

$db->exec("INSERT INTO invoice_details VALUES (1,1,11,1,'7','2024-02-02','Audit','6000','no','6000');
    UPDATE consulting SET invoice_id = 1 WHERE consulting_id = 1;
    UPDATE invoice_details SET total_amount = '10000' WHERE invoice_id = 1;");
$r = loadDuePaymentReport($db, '2024-06-01');
shortCheck($r['excess'] === [] && $r['total'] === 0, 'An invoice matching the received amount settles the service');

// The money is still the client's: it is on the invoice, not lost.
$ledger = paymentLedgerSnapshot($db);
$invoiceMap = paymentMapInvoiceServices($ledger);
$eff = paymentEffectiveServices($ledger, $invoiceMap);
$receiptMap = paymentMapReceiptInvoices($ledger, $eff);
$balances = paymentServiceBalances($ledger, $eff, $receiptMap['links'], '2024-06-01');
foreach ($balances as $balance) {
    foreach ($balance['receipts'] as $receipt) {
        shortCheck($receipt['applied'] + $receipt['leftover'] === $receipt['cleared'],
            'Every rupee of the payment is either settled or held');
    }
    $onInvoices = 0;
    foreach ($balance['invoices'] as $invoice) $onInvoices += $invoice['cash'] + $invoice['adjustments'];
    shortCheck($onInvoices === $balance['received'] + $balance['adjustments'] - $balance['credit'],
        'The money on the invoices is what was received less what is held');
}

echo "PASS: invoice allocation and the agreed service balance reconcile independently\n";
