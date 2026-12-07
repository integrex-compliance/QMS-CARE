<?php
require_once __DIR__ . '/../include/due_payment_report.php';

function heldCheck($condition, $message) {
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

$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N'),(3,'Client C','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES
    (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (21,2,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (31,3,'CA','N','2024-01-01','Quality Certification','2024-01-01','');");

// The invoice and its link can change independently of the service agreement.
$db->exec("INSERT INTO invoice_details VALUES (1,1,11,1,'7','2024-01-01','Audit','6000','no','6000');
    INSERT INTO services VALUES (12,1,'SA','N','2024-01-01','Quality Certification','2024-01-01','');
    INSERT INTO consulting VALUES
    (1,11,NULL,'0','','Fee','','','','10000','0','0','0','N'),
    (2,11,1,'7500','2024-02-01','Payment','','NEFT-1','','','0','0','0','N'),
    (3,11,NULL,'3000.25','2024-02-02','Payment','','NEFT-2','','','0','0','0','N'),
    (4,12,NULL,'100','2024-02-02','Payment','','','','900','50','10','5','N'),
    (5,21,NULL,'500','2024-02-02','Payment','','','','500','0','0','0','N'),
    (6,31,NULL,'400','2024-02-02','Payment','','','','','0','0','0','N'),
    (7,11,NULL,'100','2024-02-02','Payment','','','','','0','0','0','Y'),
    (8,11,NULL,'100','2025-02-02','Payment','','','','','0','0','0','N');");
$r = loadDuePaymentReport($db, '2024-06-01');
$excess = array_column($r['excess'], null, 'service_id');
heldCheck(isset($excess[11]) && isset($excess[31]) && !isset($excess[21]) && !isset($excess[12]),
    'Only services overpaid beyond invoice or un-invoiced fee appear in excess');
$row = $excess[11];
heldCheck($row['service_id'] === 11 && $row['received'] === 1050025 && $row['excess'] === 450025,
    'Overpayment above invoice gross is excess');
heldCheck($excess[31]['excess'] === 40000 && $r['due'] === [] && $r['total'] === 0,
    'A service with no invoice never shows as due and un-invoiced cash above fee is excess');
echo "PASS: invoice-first balances exclude non-invoiced rows from due and match account cards\n";
