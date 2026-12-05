<?php
$db = new PDO('mysql:host=localhost;dbname=qmscare;charset=utf8mb4', 'root', '');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function q(PDO $db, $sql) { return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
$c = '1468';
echo "=== customer ===\n";
foreach (q($db, "SELECT customer_id, company_name FROM customer_details WHERE customer_id = '$c'") as $r) echo json_encode($r) . "\n";

echo "\n=== ALL invoices for client (any is_deleted) ===\n";
foreach (q($db, "SELECT invoice_id, invoice_no, invoice_date, total_amount, service_id, is_deleted, svc_desc FROM invoice_details WHERE customer_id = '$c' ORDER BY invoice_date") as $r) echo json_encode($r) . "\n";

echo "\n=== services ===\n";
foreach (q($db, "SELECT service_id, service_type, audit_date, is_delete, consulting_firm FROM services WHERE customer_id = '$c'") as $r) echo json_encode($r) . "\n";

echo "\n=== consulting rows ===\n";
foreach (q($db, "SELECT c.consulting_id, c.service_id, c.invoice_id, c.consulting_payment_received, c.consulting_amount_decided, c.consulting_deposit_date, c.tds_deducted, c.short_settle, c.bad_debt, c.is_delete, c.consulting_fees FROM consulting c JOIN services s ON s.service_id=c.service_id WHERE s.customer_id = '$c'") as $r) echo json_encode($r) . "\n";

echo "\n=== certification_body rows ===\n";
foreach (q($db, "SELECT c.* FROM certification_body c JOIN services s ON s.service_id=c.service_id WHERE s.customer_id = '$c'") as $r) echo json_encode($r) . "\n";
