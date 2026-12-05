<?php
/**
 * Service-wise payment mapping.
 *
 * The rule under test: an invoice belongs to the service whose audit date is
 * nearest to the invoice date, and a payment belongs to the invoice of that
 * service whose date is nearest to the received date.
 */
require_once __DIR__ . '/../service_payment_mapping.php';
require_once __DIR__ . '/../include/due_payment_report.php';

function mappingCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE customer_details(customer_id INTEGER, company_name TEXT, is_delete TEXT);
    CREATE TABLE services(service_id INTEGER, customer_id INTEGER, service_type TEXT, is_delete TEXT,
        audit_date TEXT, consulting_firm TEXT, created_at TEXT, service_name TEXT);
    CREATE TABLE consulting_firm(consulting_firm_id INTEGER, firm_abbrevation TEXT, firm_name TEXT);
    CREATE TABLE consulting_abbrevation(bank_abbr TEXT, firm_ids TEXT);
    CREATE TABLE invoice_details(invoice_id INTEGER, customer_id INTEGER, service_id INTEGER, firm_id INTEGER,
        invoice_no TEXT, invoice_date TEXT, svc_desc TEXT, total_amount TEXT, is_deleted TEXT, net_price TEXT);
    CREATE TABLE consulting(consulting_id INTEGER, service_id INTEGER, invoice_id INTEGER, consulting_payment_received TEXT,
        consulting_deposit_date TEXT, consulting_fees TEXT, consulting_comment TEXT, consulting_chque_details TEXT,
        bank_ac TEXT, consulting_amount_decided TEXT, tds_deducted TEXT, short_settle TEXT, bad_debt TEXT, is_delete TEXT);");

$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N'),(3,'Deleted client','Y');
    INSERT INTO consulting_firm VALUES (1,'QMC','Quality Management'),(2,'PMC','Pune Management');
    INSERT INTO consulting_abbrevation VALUES ('QMC','1'),('PMC','2'),('Other','');");

// Client A runs a certification, a surveillance and a re-certification cycle,
// each one about a year after the previous one.
$db->exec("INSERT INTO services VALUES
    (11,1,'CA','N','2024-03-10','Quality Management','2024-01-01',''),
    (12,1,'SA-1','N','2025-03-12','Quality Management','2025-01-01',''),
    (13,1,'RC','N','2026-03-15','Quality Management','2026-01-01',''),
    (14,1,'MPCB','N','','Quality Management','2024-01-01',''),
    (21,2,'CA','N','2024-06-01','Pune Management','2024-01-01',''),
    (31,3,'CA','N','2024-01-01','Quality Management','2024-01-01','');");

$db->exec("INSERT INTO invoice_details VALUES
    (1,1,NULL,1,'101','2024-03-10','Consultancy fees for certification audit.','10000','no','10000'),
    (2,1,NULL,1,'102','2025-03-14','Consultancy fees for surveillance audit.','20000','no','20000'),
    (3,1,NULL,1,'103','2026-03-15','Consultancy fees for re-certification audit.','30000','no','30000'),
    (4,1,NULL,1,'104','2021-06-01','Consultancy fees for certification audit.','5000','no','5000'),
    (5,1,11,1,'105','2024-03-01','Consultancy fees for certification audit.','5000','no','5000'),
    (12,1,NULL,1,'110','2025-03-24','Consultancy fees for surveillance audit.','8000','no','8000'),
    (13,1,NULL,1,'111','2024-03-20','Consultancy fees for MPCB work.','4000','no','4000'),
    (6,2,NULL,2,'201','2024-06-01','Consultancy fees for certification audit.','9000','no','9000'),
    (7,2,21,2,'202','2024-06-01','Consultancy fees for certification audit.','4000','no','4000'),
    (8,1,NULL,1,'106','2024-03-10','cancelled invoice','5000','no','5000'),
    (9,1,NULL,1,'107','2024-03-10','Consultancy fees for certification audit.','0','no','0'),
    (10,3,31,1,'108','2024-02-01','Consultancy fees for certification audit.','6000','no','6000'),
    (11,1,NULL,1,'109','2024-03-10','Consultancy fees for certification audit.','8000','yes','8000');");

$db->exec("INSERT INTO consulting VALUES
    (1,11,NULL,'2000','2024-03-20','Payment','','','','0','0','0','0','N'),
    (2,12,NULL,'20000','2025-03-25','Payment','','','','0','0','0','0','N'),
    (3,13,NULL,'30000','2026-03-20','Payment','','','','0','0','0','0','N'),
    (4,11,NULL,'5000','2024-03-15','Payment','','','','0','0','0','0','N'),
    (5,21,NULL,'9000','2024-06-10','Payment','','','','0','0','0','0','N'),
    (6,12,NULL,'2000','2025-03-26','Payment for invoice QMC/102','','','','0','0','0','0','N'),
    (7,11,5,'5000','2024-03-02','Payment','','','','0','0','0','0','N'),
    (9,11,NULL,'1000','1970-01-01','Payment','','','','0','0','0','0','N'),
    (10,14,NULL,'4000','2024-03-25','Payment','','','','0','0','0','0','N'),
    (11,31,NULL,'6000','2024-02-10','Payment','','','','0','0','0','0','N'),
    (12,11,NULL,'0','','Payment','','','','0','0','0','0','N');");

$ledger = paymentLedgerSnapshot($db);
$map = paymentMapInvoiceServices($ledger);
$services = paymentEffectiveServices($ledger, $map);
$receipts = paymentMapReceiptInvoices($ledger, $services);

// An invoice raised on the audit date belongs to that service.
mappingCheck($services[1] === 11, 'An invoice dated on the audit date belongs to that service');
mappingCheck($services[2] === 12, 'The nearest service audit date wins');
mappingCheck($services[3] === 13, 'A re-certification invoice maps to the RC service');
mappingCheck($services[6] === 21, 'A second client is mapped on its own audit date');
mappingCheck($services[12] === 12, 'An invoice inside the surveillance cycle maps to that service');

// The wording of an invoice never blocks a mapping on its own.
mappingCheck($services[13] === 14, 'A service without an audit date still receives its own invoice');

// An existing link is kept and never moved.
mappingCheck($services[5] === 11, 'An existing link is retained');
mappingCheck(($map['rows'][5]['status'] ?? '') === 'already_linked', 'An existing link is reported as retained');

// Void, empty, deleted and out-of-scope invoices are not mapped.
mappingCheck(!isset($services[8]), 'A cancelled invoice is not mapped');
mappingCheck(!isset($services[9]), 'An invoice without an amount is not mapped');
mappingCheck(!isset($services[10]), 'An invoice of a deleted client is not mapped');
mappingCheck(!isset($services[11]), 'A deleted invoice is not mapped');
mappingCheck(!isset($services[4]), 'An invoice outside the audit window stays unmapped');

// A payment settles the invoice of its own service nearest in date.
mappingCheck(($receipts['links'][1] ?? 0) === 1, 'A payment settles the nearest invoice of its service');
mappingCheck(($receipts['links'][2] ?? 0) === 2, 'A payment of a surveillance service settles its own invoice');
mappingCheck(($receipts['links'][4] ?? 0) === 1, 'A payment is matched on the nearest invoice date');

// An amount that equals the invoice wins over a closer date.
mappingCheck(($receipts['links'][2] ?? 0) === 2, 'A payment of the exact amount settles that invoice');

// A written invoice reference wins.
mappingCheck(($receipts['links'][6] ?? 0) === 2, 'A written invoice reference settles that invoice');

// A payment never settles an invoice of another service.
mappingCheck(!isset($receipts['links'][11]), 'A payment of a deleted client settles nothing');
mappingCheck(($receipts['links'][10] ?? 0) === 13, 'A payment of a service without an audit date settles its own invoice');

// A payment with a placeholder date is not matched.
mappingCheck(!isset($receipts['links'][9]), 'A payment with a placeholder date settles nothing');

// An existing receipt link is kept.
mappingCheck(!isset($receipts['links'][7]), 'An existing receipt link is not re-assigned');

// The due report shows the money per service and never hides an invoice.
$report = buildDuePaymentReport($ledger, $map, $receipts, '2026-12-31');
$due = array_column($report['due'], null, 'service_id');
mappingCheck(isset($due[11]), 'A service with an unpaid invoice appears in the due list');
mappingCheck($due[11]['current_due'] === 200000, 'Service due is invoiced minus received minus adjustments');
mappingCheck($due[11]['invoiced'] === 1500000, 'Service invoiced total is the sum of its invoices');
mappingCheck($due[11]['received'] === 1300000, 'Service received total is the sum of its payments');
mappingCheck($report['total'] === array_sum(array_column($report['due'], 'current_due')), 'The total equals the sum of the service balances');
mappingCheck(in_array(4, array_column($report['unmapped'], 'invoice_id'), true), 'An invoice without a service is still listed');
mappingCheck($report['unmapped_total'] + $report['unmapped_older_total'] === 500000, 'The unmapped invoices carry their amount');
mappingCheck($report['unmapped_older_total'] === 500000, 'An unmapped invoice from before the cut-off is kept in the earlier books');
mappingCheck(!in_array(8, array_column($report['unmapped'], 'invoice_id'), true), 'A cancelled invoice is not listed as unmapped');
mappingCheck(!in_array(5, array_column($report['unmapped'], 'invoice_id'), true), 'An invoice that has a service is not listed as unmapped');

// Money paid beyond one invoice reduces the next invoice of the same service.
mappingCheck($due[12]['current_due'] === 600000, 'A payment above the invoice total carries to the next invoice of the service');
mappingCheck($due[12]['invoiced'] === 2800000, 'The service total covers every invoice of the cycle');

// A service with a payment but no invoice of its own still shows the money.
mappingCheck(isset($due[21]), 'A second client service is measured on its own');
mappingCheck($due[21]['current_due'] === 400000, 'A partly paid service is outstanding');

echo "PASS: nearest audit date maps invoices, nearest received date maps payments, wording never blocks a link, existing links are kept, due is measured per service and nothing is hidden\n";
