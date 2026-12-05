<?php
session_start();
$_SESSION['username'] = 'tester';
$_SESSION['role'] = 'Admin';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_GET = ['customerid' => $argv[1] ?? '1468'];
ob_start();
$errors = [];
set_error_handler(function ($no, $str, $file, $line) use (&$errors) {
    $errors[] = "$str in " . basename($file) . ":$line";
    return true;
});
try {
    include __DIR__ . '/../customerAccountDetails.php';
} catch (Throwable $e) {
    $errors[] = 'FATAL: ' . $e->getMessage();
}
restore_error_handler();
$html = ob_get_clean();
echo "bytes: " . strlen($html) . "\n";
echo "errors: " . count($errors) . "\n";
foreach (array_slice($errors, 0, 8) as $e) echo "  $e\n";
// Extract just the client ledger block
$start = strpos($html, 'client-ledger-content');
$end = strpos($html, '</div>', strpos($html, 'ledger-columns'));
if ($start !== false) {
    $block = substr($html, $start, min(40000, strlen($html) - $start));
    $text = preg_replace('/\s+/', ' ', strip_tags($block));
    $text = str_replace('&#8377;', 'Rs ', $text);
    echo "\n--- ledger text ---\n" . substr($text, strpos($text, "Payment Summary") > 0 ? strpos($text, "Payment Summary") : 0, 1800) . "\n";
}
