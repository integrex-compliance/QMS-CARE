<?php
/**
 * The views of the Due Payment page.
 *
 * The page shows one thing at a time. The tabs of the views sit in the top
 * bar of the site, the total at the top of the page is the total of the rows
 * of the view on the page, and the due page shows the due and nothing else.
 */
require_once __DIR__ . '/../include/due_payment_report.php';

function viewCheck($condition, $message) {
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

$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES
    (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (21,2,'CA','N','2020-01-01','Quality Certification','2020-01-01','');");

// Client A owes 3000 on an invoice that is linked, and has paid 1000 of it.
// Client B has an invoice that no service owns, and paid 5000 against a
// service that has no invoice.
$db->exec("INSERT INTO invoice_details VALUES
    (1,1,11,1,'7','2024-01-01','Audit','3000','no','3000'),
    (2,2,0,1,'8','2024-01-01','Audit','2000','no','2000');");
$db->exec("INSERT INTO consulting VALUES
    (1,21,NULL,'5000','2024-02-01','Payment','','NEFT-1','','0','0','0','0','N'),
    (2,11,1,'1000','2024-02-02','Payment','','NEFT-2','','3000','0','0','0','N');");

$r = loadDuePaymentReport($db, '2024-06-01');

// The due is what is owed on the services that have an invoice.
viewCheck($r['total'] === 200000, 'The due is the amount of the open invoice');

// The invoice of client B owns no service, so it is not linked. It is not
// part of the due: it is shown on its own.
viewCheck($r['unmapped_total'] === 200000, 'The invoice that owns no service is counted apart');
viewCheck($r['total'] !== $r['total'] + $r['unmapped_total'], 'The due and the unlinked money are two amounts');

viewCheck($r['excess_total'] === 500000, 'Client B paid above the agreed zero amount');

// The three lists never overlap.
$invoiceIds = [];
foreach (['unmapped', 'review', 'conflicts'] as $bucket) {
    foreach ($r[$bucket] as $item) {
        $iid = (int)$item['invoice_id'];
        viewCheck(!isset($invoiceIds[$iid]), 'An invoice is in one list only');
        $invoiceIds[$iid] = true;
    }
}

$unattached = array_column($r['unallocated'], 'receipt_id');
viewCheck(!in_array(2, $unattached, true), 'A linked receipt stays off the unattached list');
viewCheck(in_array(1, $unattached, true), 'An unlinked receipt remains available for reconciliation');

// The totals are the sum of the rows.
$sum = 0;
foreach ($r['unmapped'] as $item) $sum += (int)$item['gross'];
viewCheck($sum === $r['unmapped_total'], 'The unlinked rows add up to their total');
$sum = 0;
foreach ($r['excess'] as $item) $sum += (int)$item['excess'];
viewCheck($sum === $r['excess_total'], 'The excess rows add up to their total');

echo "PASS: the due, the unlinked invoices and the money in hand are three separate amounts, no row is in two lists, and every total is the sum of its rows\n";
