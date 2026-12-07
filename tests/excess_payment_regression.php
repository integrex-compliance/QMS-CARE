<?php
require_once __DIR__ . '/../include/due_payment_report.php';

function excessCheck($condition, $message) {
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

// Client 1 has a service with an invoice. Client 2 has a service with no
// invoice at all. Client 3 has an invoice that is already fully paid.
$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N'),(3,'Client C','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES
    (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (21,2,'CA','N','2024-01-01','Quality Certification','2024-01-01',''),
    (31,3,'CA','N','2024-01-01','Quality Certification','2024-01-01','');");

// Invoice 1 is open for 1000. Invoice 2 is settled already by receipt 3.
// Invoice 3 is open for 1000 and is settled by receipt 4.
$db->exec("INSERT INTO invoice_details VALUES
    (1,1,11,1,'7','2024-01-01','Audit','1000','no','1000'),
    (2,3,31,1,'8','2024-01-01','Audit','500','no','500'),
    (3,1,11,1,'9','2024-01-02','Audit','1000','no','1000');");

$insertReceipt = $db->prepare('INSERT INTO consulting (consulting_id,service_id,invoice_id,consulting_payment_received,
    consulting_deposit_date,consulting_fees,consulting_comment,consulting_chque_details,bank_ac,consulting_amount_decided,
    tds_deducted,short_settle,bad_debt,is_delete) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
// Receipt 1 pays the open invoice of client 1 and 400 more than it can take.
foreach ([[1,11,1,'1400','2024-02-01','Payment','','','','2000','0','0','0','N'],
    // Receipt 2 is for a service that has no invoice at all.
    [2,21,null,'10000','2024-02-01','Payment','','','','0','0','0','0','N'],
    // Receipt 3 settles the invoice of client 3 exactly.
    [3,31,2,'500','2024-01-15','Payment','','','','500','0','0','0','N'],
    // Receipt 4 pays the second invoice of client 1 exactly.
    [4,11,3,'1000','2024-02-02','Payment','','','','0','0','0','0','N'],
    // Receipt 5 carries no money at all.
    [5,11,null,'0','2024-02-03','Payment','','','','0','0','0','0','N']] as $row) $insertReceipt->execute($row);

$r = loadDuePaymentReport($db, '2024-06-01');

$excess = array_column($r['excess'], null, 'service_id');
excessCheck(count($excess) === 2, 'Only services with a surplus are shown');
excessCheck($excess[11]['received'] === 240000 && $excess[11]['excess'] === 40000,
    'Two receipts on a service produce one excess balance');
excessCheck($excess[21]['excess'] === 1000000, 'Cash above an explicit zero agreement is advance');

// The total is the sum of the rows.
$sum = 0;
foreach ($r['excess'] as $row) $sum += $row['excess'];
excessCheck($sum === $r['excess_total'], 'The excess rows add up to the total');
excessCheck($r['excess_total'] === 40000 + 1000000, 'The total held is the sum of every excess');

// A payment that is attached is never listed as excess or as unattached.
$unallocated = array_column($r['unallocated'], null, 'receipt_id');
excessCheck(!isset($unallocated[1]), 'An attached payment is not listed as unattached');
excessCheck(!isset($unallocated[3]), 'An attached payment is not listed as unattached');
excessCheck(!isset($unallocated[4]), 'An attached payment is not listed as unattached');

// A payment with no money is not money anyone owes.
excessCheck(!isset($unallocated[5]), 'A payment with no money is not listed');

// The due of client 1 is zero: both of its invoices are settled.
$due = array_column($r['due'], null, 'service_id');
excessCheck(!isset($due[11]), 'A service whose invoices are all settled is not outstanding');
excessCheck($r['total'] === 0, 'Nothing is outstanding in this book');

// Every rupee is accounted for: applied plus excess equals the payment.
$ledger = paymentLedgerSnapshot($db);
$invoiceMap = paymentMapInvoiceServices($ledger);
$eff = paymentEffectiveServices($ledger, $invoiceMap);
$receiptMap = paymentMapReceiptInvoices($ledger, $eff);
$balances = paymentServiceBalances($ledger, $eff, $receiptMap['links'], '2024-06-01');
foreach ($balances as $balance) {
    foreach ($balance['receipts'] as $receipt) {
        excessCheck($receipt['applied'] + $receipt['leftover'] === $receipt['cleared'],
            'Every rupee of a payment is either settled or held');
        excessCheck($receipt['leftover'] === max(0, $receipt['cleared'] - $receipt['applied']),
            'The held money is what no invoice took');
    }
}

// An invoice that is linked is never listed as unlinked, and one that is
// linked but in doubt is listed apart.
$unmapped = array_column($r['unmapped'], null, 'invoice_id');
excessCheck(!isset($unmapped[1]), 'A linked invoice is not listed as unlinked');
excessCheck(!isset($unmapped[2]), 'A linked invoice is not listed as unlinked');
excessCheck(!isset($r['conflicts'][0]) || $r['conflicts'][0]['invoice_id'] !== 1,
    'A sound link is not listed as a conflict');

echo "PASS: service advances use the agreed amount, linked receipts stay attached, and every rupee of a payment is settled or held\n";
