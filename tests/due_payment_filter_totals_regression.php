<?php
/**
 * The numbers on a filtered page.
 *
 * When a page filters its rows, the number at the top has to be the number of
 * the rows below it, and the rows have to be found by the name of the service
 * they belong to.
 */
require_once __DIR__ . '/../include/due_payment_report.php';
require_once __DIR__ . '/../include/due_payment_view.php';

function totalCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE customer_details(customer_id INTEGER, company_name TEXT, is_delete TEXT);
    CREATE TABLE services(service_id INTEGER, customer_id INTEGER, service_type TEXT, is_delete TEXT,
        audit_date TEXT, consulting_firm TEXT, created_at TEXT, service_name TEXT);
    CREATE TABLE customer_service_flow(service_id INTEGER, customer_id INTEGER, service_name TEXT, active INTEGER);
    CREATE TABLE consulting_firm(consulting_firm_id INTEGER, firm_abbrevation TEXT, firm_name TEXT);
    CREATE TABLE consulting_abbrevation(bank_abbr TEXT, firm_ids TEXT);
    CREATE TABLE invoice_details(invoice_id INTEGER, customer_id INTEGER, service_id INTEGER, firm_id INTEGER, invoice_no TEXT,
        invoice_date TEXT, svc_desc TEXT, total_amount TEXT, is_deleted TEXT, net_price TEXT);
    CREATE TABLE consulting(consulting_id INTEGER, service_id INTEGER, invoice_id INTEGER, consulting_payment_received TEXT,
        consulting_deposit_date TEXT, consulting_fees TEXT, consulting_comment TEXT, consulting_chque_details TEXT,
        bank_ac TEXT, consulting_amount_decided TEXT, tds_deducted TEXT, short_settle TEXT, bad_debt TEXT, is_delete TEXT);");

// Two clients, two services, two different names.
$db->exec("INSERT INTO customer_details VALUES (1,'Client A','N'),(2,'Client B','N');
    INSERT INTO consulting_firm VALUES (1,'QC','Quality Certification');
    INSERT INTO consulting_abbrevation VALUES ('QC','1');
    INSERT INTO services VALUES
    (11,1,'CA','N','2024-01-01','Quality Certification','2024-01-01','ISO 9001'),
    (21,2,'SA','N','2024-01-01','Quality Certification','2024-01-01','SA-1');
    INSERT INTO customer_service_flow VALUES (11,1,'ISO 9001',1),(21,2,'SA-1',1);");

// Client A owes 1000 on its open invoice. Client B owes 2000.
$db->exec("INSERT INTO invoice_details VALUES
    (1,1,11,1,'7','2024-01-01','Audit','1000','no','1000'),
    (2,2,21,1,'8','2024-01-01','Audit','2000','no','2000');");

$r = loadDuePaymentReport($db, '2024-06-01');
totalCheck($r['total'] === 300000, 'The whole book is outstanding');

$labels = dueServiceLabels($db);
totalCheck(($labels[11] ?? '') !== '' && ($labels[21] ?? '') !== '', 'The services are named');

// The page filters the rows the way the two pages do.
$matches = function ($row) use (&$labels) {
    // The service is named by the service table, so a payment or an invoice
    // can be found by the name of its service.
    $service = $labels[(int)($row['service_id'] ?? 0)] ?? '';
    $haystack = implode(' ', [
        (string)($row['company_name'] ?? ''), (string)($row['customer_id'] ?? ''),
        $service, (string)($row['service_name'] ?? ''), (string)($row['service_type'] ?? ''),
        (string)($row['reference'] ?? ''),
        (string)($row['instrument'] ?? ''), (string)($row['reason'] ?? ''),
        (string)($row['description'] ?? ''),
    ]);
    return stripos($haystack, 'ISO 9001') !== false;
};
$filtered = $r;
foreach (['due', 'older', 'unmapped', 'unallocated', 'excess', 'conflicts'] as $key) {
    $filtered[$key] = array_values(array_filter($filtered[$key], $matches));
}
$filtered = paymentRecomputeTotals($filtered);

// Only client A's service is left, and the number at the top follows it.
totalCheck(count($filtered['due']) === 1, 'Only the matching service is left');
totalCheck($filtered['total'] === 100000, 'The total is the total of the rows that are shown');
totalCheck($filtered['total'] !== $r['total'], 'The filtered total is not the total of the whole book');

// The service total is rebuilt for the services that are shown.
totalCheck(array_sum($filtered['service_totals']) === $filtered['total'],
    'The service totals add up to the total');

// Nothing is lost: the parts that are shown are still whole.
totalCheck($filtered['excess_total'] === 0, 'There is nothing in hand in this book');
totalCheck($filtered['unallocated_total'] === 0, 'No payment is unattached in this book');

// The totals of the whole book are untouched by the helper.
$whole = paymentRecomputeTotals($r);
totalCheck($whole['total'] === 300000, 'The whole book still adds up');
totalCheck($whole['unmapped_total'] === $r['unmapped_total'], 'The unlinked total is unchanged');

echo "PASS: a filtered page shows the total of the rows it shows, the service name finds its rows, and the whole book is not disturbed\n";
