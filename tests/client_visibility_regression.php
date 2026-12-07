<?php
// Read-only role checks against the configured QMS Care database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../dbConnect.php';

foreach (['Main Admin', 'Admin', 'Finance', 'Consultant', 'Office Staff', 'Office BDM',
          'Marketing', 'Working Project', 'task manager', ''] as $role) {
    $_SESSION = $role === '' ? [] : ['username' => 'fixture', 'role' => $role];
    $expected = in_array($role, ['Main Admin', 'Admin', 'Finance'], true);
    $search = $db->prepare('SELECT customer_id FROM customer_details WHERE company_name LIKE ?');
    $search->execute(['Quality Council of India%']);
    $matches = array_map('intval', $search->fetchAll(PDO::FETCH_COLUMN));
    if (in_array(QCI_CUSTOMER_ID, $matches, true) !== $expected) {
        throw new RuntimeException("Unexpected search visibility for $role");
    }
    $invoiceCount = $db->prepare('SELECT COUNT(*) FROM invoice_details i
        LEFT JOIN customer_details c ON c.customer_id = i.customer_id WHERE i.customer_id = ?');
    $invoiceCount->execute([QCI_CUSTOMER_ID]);
    if (((int)$invoiceCount->fetchColumn() > 0) !== $expected) {
        throw new RuntimeException("Unexpected invoice visibility for $role");
    }
    if (!$db->query('SELECT customer_id FROM customer_details WHERE customer_id <> 1456 LIMIT 1')->fetchColumn()) {
        throw new RuntimeException("Other clients missing for $role");
    }
}
echo "PASS: client search and invoice lists respect each role and retain other clients\n";
