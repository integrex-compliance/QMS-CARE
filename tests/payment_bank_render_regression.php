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
function renderBankTable(array $consultingList, $fieldAccess = '', array $serviceFirmBankOptions = []) {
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

$firms = [
    ['consulting_firm_id' => 34, 'firm_name' => 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'bank_name' => 'HDFC Bank', 'bank_account_no' => '50200112371211'],
    ['consulting_firm_id' => 99, 'firm_name' => 'Fallback Firm', 'bank_name' => 'Axis Bank', 'bank_account_no' => '9988776655'],
];
$abbrs = [
    ['firm_ids' => '34', 'bank_abbr' => 'HDFC'],
];
$firmBankMap = consultingFirmBankOptions($firms, $abbrs);
$integrexOptions = resolveFirmBankOptions($firmBankMap, 'integrex compliance tech private limited');
checkBank(count($integrexOptions) === 1 && $integrexOptions[0]['value'] === 'HDFC', 'Relevant firm must expose Master Creator bank abbreviation');
checkBank(strpos($integrexOptions[0]['label'], '50200112371211') !== false, 'Single bank firm option should display account number context');
$fallbackOptions = resolveFirmBankOptions($firmBankMap, 'Fallback Firm');
checkBank(count($fallbackOptions) === 1 && $fallbackOptions[0]['value'] === 'Axis Bank - 9988776655', 'Firm without abbreviation must fall back to Master Creator bank name/account');

$banks = ['HDFC', 'SBI "Main" & Branch <1>', ''];
$rows = [];
foreach ($banks as $i => $bank) {
    $rows[] = ['consulting_id' => $i + 1, 'bank_ac' => $bank,
        'consulting_fees' => ['Payment', 'Loss', 'Short Settle'][$i],
        'consulting_payment_received' => 100];
}
foreach (['', 'readonly'] as $access) {
    $xpath = renderBankTable($rows, $access, $integrexOptions);
    checkBank($xpath->query('//thead/tr/th')->length === 6, 'Receipt table needs a bank column');
    checkBank($xpath->query('//th[normalize-space(.)="BANK A/C"]')->length === 1, 'Bank header must be visible');
    $selects = $xpath->query('//tbody/tr/td[5]//select[@name="consultingBankAcccountNo"]');
    checkBank($selects->length === count($banks), 'Every payment, loss and adjustment row needs a bank select');
    checkBank($xpath->query('//*[@name="consultingBankAcccountNo"]')->length === count($banks), 'Do not submit duplicate hidden bank fields');
    foreach ($selects as $i => $select) {
        checkBank($select->getAttribute('data-row-id') === '42', 'Bank must remain linked to its service');
        checkBank($select->hasAttribute('disabled') === ($access === 'readonly'), 'Bank select must respect access restrictions');
        $selectedOpts = $xpath->query('.//option[@selected]', $select);
        if ($banks[$i] === '') {
            checkBank($selectedOpts->length === 0, 'Empty bank value should keep placeholder selected');
        } else {
            checkBank($selectedOpts->length === 1 && $selectedOpts->item(0)->getAttribute('value') === $banks[$i], 'Saved bank details must stay selected, including legacy/special characters');
        }
        checkBank($xpath->query('.//option[@value="HDFC"]', $select)->length === 1, 'Firm bank option must be available in dropdown');
    }
}
$empty = renderBankTable([], '', $integrexOptions);
checkBank($empty->query('//tbody/tr/td')->length === 6, 'First payment row must align with the bank header');
checkBank($empty->query('//td[5]//select[@name="consultingBankAcccountNo"]/option[@value="HDFC"]')->length === 1, 'New payment row must offer relevant firm bank option');
echo "PASS: consulting firm bank options, saved/legacy escaping, receipt/loss/adjustment rows, empty row, readonly access and no duplicate bank fields\n";
