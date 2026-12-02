<?php
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
require_once __DIR__ . '/../payment_schema.php';
// Render the actual receipt table with isolated data; no database writes.
class Utitlity {
    public static function checkForUserAdmin() { return true; }
}
function checkBank($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function renderBankTable(array $consultingList, $fieldAccess = '') {
    $source = file_get_contents(__DIR__ . '/../customerAccountDetails.php');
    $start = strpos($source, '<table class="table compact-payment-receipt-table');
    checkBank($start !== false, 'Receipt table must exist');
    $end = strpos($source, '</table>', $start) + strlen('</table>');
    $serviceId = 42;
    $addClassToConsulting = 'consultingDepositDate';
    ob_start();
    eval('?>' . substr($source, $start, $end - $start));
    $html = ob_get_clean();
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    return new DOMXPath($document);
}
$banks = ['HDFC - Collection A/c', 'SBI "Main" & Branch <1>', ''];
$rows = [];
foreach ($banks as $i => $bank) {
    $rows[] = ['consulting_id' => $i + 1, 'bank_ac' => $bank,
        'consulting_fees' => ['Payment', 'Loss', 'Short Settle'][$i],
        'consulting_payment_received' => 100];
}
foreach (['', 'readonly'] as $access) {
    $xpath = renderBankTable($rows, $access);
    checkBank($xpath->query('//thead/tr/th')->length === 6, 'Receipt table needs a bank column');
    checkBank($xpath->query('//th[normalize-space(.)="BANK A/C"]')->length === 1, 'Bank header must be visible');
    $inputs = $xpath->query('//tbody/tr/td[5]//input[@name="consultingBankAcccountNo"]');
    checkBank($inputs->length === count($banks), 'Every payment, loss and adjustment row needs a bank cell');
    checkBank($xpath->query('//input[@name="consultingBankAcccountNo"]')->length === count($banks), 'Do not submit duplicate hidden bank fields');
    foreach ($inputs as $i => $input) {
        checkBank($input->getAttribute('type') === 'text', 'Bank details must be visible');
        checkBank($input->getAttribute('value') === $banks[$i], 'Saved bank details must render exactly, including special characters');
        checkBank($input->getAttribute('data-row-id') === '42', 'Bank must remain linked to its service');
        checkBank($input->hasAttribute('readonly') === ($access === 'readonly'), 'Bank field must respect access restrictions');
    }
}
$empty = renderBankTable([]);
checkBank($empty->query('//tbody/tr/td')->length === 6, 'First payment row must align with the bank header');
checkBank($empty->query('//td[5]//input[@name="consultingBankAcccountNo" and @type="text" and @value=""]')->length === 1, 'New payment must allow bank entry');
echo "PASS: saved bank values, escaping, receipt/loss/adjustment rows, empty row, readonly access and no duplicate bank inputs\n";
