<?php
require_once __DIR__ . '/../include/due_payment_report.php';

function dueCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE customer_details(customer_id INTEGER, company_name TEXT, is_delete TEXT);
    CREATE TABLE services(service_id INTEGER, customer_id INTEGER, service_type TEXT, is_delete TEXT, audit_date TEXT, consulting_firm TEXT);
    CREATE TABLE consulting_firm(consulting_firm_id INTEGER, firm_abbrevation TEXT, firm_name TEXT);
    CREATE TABLE consulting_abbrevation(bank_abbr TEXT, firm_ids TEXT);
    CREATE TABLE invoice_details(invoice_id INTEGER, customer_id INTEGER, service_id INTEGER, firm_id INTEGER, invoice_no TEXT,
        invoice_date TEXT, svc_desc TEXT, total_amount TEXT, is_deleted TEXT);
    CREATE TABLE consulting(consulting_id INTEGER, service_id INTEGER, invoice_id INTEGER, consulting_payment_received TEXT,
        consulting_deposit_date TEXT, consulting_fees TEXT, tds_deducted TEXT, short_settle TEXT, bad_debt TEXT, is_delete TEXT);
    INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N'),(3,'Deleted','Y');
    INSERT INTO services(service_id,customer_id,service_type,is_delete) VALUES (11,1,'CA','N'),(12,1,'SA-1','N'),(13,1,'RC','N'),(21,2,'CA','N'),(31,3,'CA','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');");
$insert = $db->prepare("INSERT INTO invoice_details VALUES (?,?,?,1,'7',?,'Audit',?,?)");
foreach ([[1,1,11,'2023-12-31','500','No'],[2,1,11,'2024-01-01','1000.25','No'],[3,1,11,'2024-02-01','200','No'],
    [4,1,12,'2024-03-01','400','No'],[5,1,null,'2025-01-01','300','No'],[6,2,21,'2026-12-02','75','No'],
    [7,1,11,'2026-12-03','90','No'],[8,1,11,'2026-01-01','120','Yes'],[9,3,31,'2026-01-01','600','No'],
    [10,1,11,'2024-02-01','100','No'],[11,1,13,'2025-02-01','120','No']] as $row) $insert->execute($row);
$insert = $db->prepare('INSERT INTO consulting VALUES (?,?,?,?,?,?,?,?,?,?)');
foreach ([[1,11,2,'200','2023-12-31','Advance','0','0','0','N'],[2,11,2,'100','2024-01-01','TDS','0','0','0','N'],
    [3,11,1,'500','2024-02-01','Payment','0','0','0','N'],[4,11,3,'175','2024-02-02','Payment','10','5','10','N'],
    [5,12,null,'400','2023-03-01','Payment','0','0','0','N'],[6,11,2,'100','2026-12-03','Payment','0','0','0','N'],
    [7,11,2,'20','2026-12-01','Payment','0','0','0','Y'],[8,13,null,'0','2023-01-01','Payment','0','0','0','N']] as $row) $insert->execute($row);
$r = loadDuePaymentReport($db,'2026-12-02');
$due = array_column($r['due'], null, 'invoice_id');
dueCheck(count($due) === 4 && $due[2]['due'] === 70025 && $due[6]['due'] === 7500 && $r['total'] === 99525, 'Only net positive, dated, active invoices with reliable links are due');
dueCheck($r['service_totals'][11] === 80025, 'Each service total includes its separate invoices');
dueCheck(array_column($r['review'], 'invoice_id') === [5,4], 'Unlinked service and receipts are visible for verification');
dueCheck(count($r['old_invoices']) === 1 && $r['old_invoices'][0]['due'] === 0, 'Later receipt settles a historical invoice without moving it into current dues');
dueCheck(array_column($r['old_payments'],'consulting_id') === [1,5] && $r['old_payments'][0]['invoice_id'] === 2, 'Archive uses receipt date, retains advances and unlinked payments, skips empty rows');
$db->exec("INSERT INTO consulting VALUES (9,21,11,'120','2025-01-01','Payment','0','0','0','N')");
$r = loadDuePaymentReport($db,'2026-12-02');
dueCheck(in_array(11,array_column($r['review'],'invoice_id'),true), 'A receipt under another customer cannot settle an invoice');
$db->exec("UPDATE invoice_details SET svc_desc='Surveillance audit SA-2' WHERE invoice_id=10");
$r = loadDuePaymentReport($db,'2026-12-02');
dueCheck(array_column($r['review'],'reason','invoice_id')[10] === 'Check service link', 'A disputed service assignment cannot contribute to collectible dues');
echo "PASS: invoice and receipt dates, cutoff, partial payments, adjustments, same-number invoices, service totals, archival advances, deleted records and disputed links\n";
