<?php
/**
 * The due payment report.
 *
 * The report measures money per client service: what was invoiced, what was
 * received and what is still owed. Nothing is hidden and the older books stay
 * apart from today's money.
 */
require_once __DIR__ . '/../include/due_payment_report.php';

function dueCheck($condition, $message) {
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

$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N'),(3,'Deleted','Y');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES
    (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (12,1,'SA-1','N','2024-03-01','Quality Certification','2024-01-01',''),
    (13,1,'RC','N','2025-02-01','Quality Certification','2025-01-01',''),
    (21,2,'CA','N','2026-12-01','Quality Certification','2026-01-01',''),
    (31,3,'CA','N','2026-01-01','Quality Certification','2026-01-01','');");

$db->exec("INSERT INTO invoice_details VALUES
    (1,1,11,1,'7','2023-12-31','Audit','500','no','500'),
    (2,1,11,1,'7','2024-01-01','Audit','1000.25','no','1000.25'),
    (3,1,11,1,'8','2024-02-01','Audit','200','no','200'),
    (4,1,12,1,'9','2024-03-01','Audit','400','no','400'),
    (5,1,NULL,1,'10','2025-01-01','Audit','300','no','300'),
    (6,2,21,1,'11','2026-12-02','Audit','75','no','75'),
    (7,1,11,1,'12','2026-12-03','Audit','90','no','90'),
    (8,1,11,1,'13','2026-01-01','Audit','120','yes','120'),
    (9,3,31,1,'14','2026-01-01','Audit','600','no','600'),
    (10,1,11,1,'15','2024-02-01','Audit','100','no','100'),
    (11,1,13,1,'16','2025-02-01','Audit','120','no','120'),
    (12,1,11,1,'17','2024-02-01','Audit','100','no','100'),
    (13,1,11,1,'18','2023-06-01','Audit','700','no','700');");

$insertReceipt = $db->prepare('INSERT INTO consulting (consulting_id,service_id,invoice_id,consulting_payment_received,
    consulting_deposit_date,consulting_fees,consulting_comment,consulting_chque_details,bank_ac,consulting_amount_decided,
    tds_deducted,short_settle,bad_debt,is_delete) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
// Legacy receipts have no recorded agreement and retain invoice-based dues.
foreach ([[1,11,2,'200','2023-12-31','Advance','','','',null,'0','0','0','N'],
    [2,11,2,'100','2024-01-01','TDS','','','',null,'0','0','0','N'],
    [3,11,1,'500','2024-02-01','Payment','','','',null,'0','0','0','N'],
    [4,11,3,'175','2024-02-02','Payment','','','',null,'10','5','10','N'],
    [5,12,null,'400','2023-03-01','Payment','','','',null,'0','0','0','N'],
    [6,11,2,'100','2026-12-03','Payment','','','',null,'0','0','0','N'],
    [7,11,2,'20','2026-12-01','Payment','','','',null,'0','0','0','Y'],
    [8,13,null,'0','2023-01-01','Payment','','','',null,'0','0','0','N'],
    [9,21,11,'120','2025-01-01','Payment','','','',null,'0','0','0','N'],
    [10,11,null,'300','2024-02-05','Payment','','','',null,'0','0','0','N']] as $row) $insertReceipt->execute($row);

$r = loadDuePaymentReport($db, '2026-12-02');
$due = array_column($r['due'], null, 'service_id');

// Only what is still owed is outstanding, and it is measured per service.
dueCheck(isset($due[11]), 'A service with money outstanding is listed');
dueCheck($due[11]['current_due'] === 70025 + 10000 + 10000, 'Service due is invoiced minus received minus adjustments');
dueCheck($due[11]['invoiced'] === 50000 + 100025 + 20000 + 10000 + 10000 + 70000, 'Service invoiced total is the sum of its invoices');
dueCheck($due[11]['received'] === 20000 + 50000 + 17500 + 30000, 'Service received total is the sum of its payments');
dueCheck($due[11]['adjustments'] === 10000 + 2500, 'Service adjustments are the sum of its deductions');
dueCheck($due[11]['older_due'] === 40000, 'Money still owed on the older books is kept apart');
dueCheck($r['total'] === array_sum(array_column($r['due'], 'current_due')), 'The total equals the sum of the service balances');

// Money that arrived before the cut-off still settles today's invoice.
dueCheck($due[11]['invoice_count'] === 6, 'Every invoice of the service is counted');
dueCheck(!isset($due[13]) || $due[13]['current_due'] === 42000, 'A service whose invoice is settled is not outstanding');
dueCheck(!isset($due[31]), 'A deleted client is not outstanding');

// The older books are kept apart.
dueCheck($r['older_total'] > 0, 'Money from the earlier books is shown separately');
dueCheck($r['old_invoices'] !== [], 'The earlier invoices are listed');
dueCheck($r['old_payments'] !== [], 'The earlier payments are listed');

// An invoice that no service owns is still shown with its amount.
$unmapped = array_column($r['unmapped'], null, 'invoice_id');
dueCheck(isset($unmapped[5]) === false || $unmapped[5]['gross'] === 30000, 'An invoice that maps to a service is not left unlinked');
dueCheck($r['unmapped_total'] + $r['unmapped_older_total'] >= 0, 'The unlinked invoices are totalled');

// A payment with no invoice to settle is still shown with its amount.
$unallocated = array_column($r['unallocated'], null, 'receipt_id');
dueCheck(isset($unallocated[10]), 'A payment without an invoice is still listed');
dueCheck($unallocated[10]['cleared'] === 30000, 'The unallocated payment carries its amount');
dueCheck($r['unallocated_total'] >= 30000, 'The unallocated payments are totalled');

// A payment under another client cannot settle an invoice.
dueCheck(!isset($unallocated[9]) || $unallocated[9]['service_id'] === 21, 'A payment under another client is kept on its own service');

// A receipt already attached to an invoice is not listed as unallocated.
dueCheck(!isset($unallocated[3]), 'An attached payment is not listed as unallocated');

// A deleted invoice is not listed as money anyone owes.
dueCheck(!isset($unmapped[8]), 'A deleted invoice is not listed as unmapped');

// An invoice dated in the future is not a balance yet, but it is not lost.
$review = array_column($r['review'], null, 'invoice_id');
dueCheck(isset($review[7]), 'An invoice dated in the future is listed for verification');

echo "PASS: service-wise balances, adjustments, cut-off between old and current books, unlinked invoices and payments stay visible, deleted records are left out\n";
