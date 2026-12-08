<?php
// CLI only: php tools/migrate_telecall_to_google_ref.php [--apply]
//
// Migrates legacy "Tele Call" values in customer_details (client_of and
// client_reference) to "Google Ref". Preview mode runs by default.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../dbConnect.php';

$apply = in_array('--apply', $argv, true);

$clientOfCount = (int)$db->query("SELECT COUNT(*) FROM customer_details WHERE client_of = 'Tele Call'")->fetchColumn();
$clientRefCount = (int)$db->query("SELECT COUNT(*) FROM customer_details WHERE client_reference = 'Tele Call'")->fetchColumn();

echo "Rows with client_of = 'Tele Call': {$clientOfCount}\n";
echo "Rows with client_reference = 'Tele Call': {$clientRefCount}\n";

if (!$apply) {
    echo "Preview only. Re-run with --apply to update records.\n";
    exit(0);
}

$db->beginTransaction();
try {
    $u1 = $db->prepare("UPDATE customer_details SET client_of = 'Google Ref' WHERE client_of = 'Tele Call'");
    $u1->execute();
    $u2 = $db->prepare("UPDATE customer_details SET client_reference = 'Google Ref' WHERE client_reference = 'Tele Call'");
    $u2->execute();
    $db->commit();
    echo "Updated client_of rows: " . $u1->rowCount() . "\n";
    echo "Updated client_reference rows: " . $u2->rowCount() . "\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
