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
    ['consulting_firm_id' => 34, 'firm_name' => 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'firm_abbrevation' => 'INTEGREX', 'bank_name' => 'HDFC Bank', 'bank_account_no' => '50200112371211'],
    ['consulting_firm_id' => 33, 'firm_name' => 'Pune Management Certification', 'firm_abbrevation' => 'PMC', 'bank_name' => 'IDBI Bank Ltd', 'bank_account_no' => '0087102000058566'],
    ['consulting_firm_id' => 99, 'firm_name' => 'Fallback Firm', 'firm_abbrevation' => 'FF', 'bank_name' => 'Axis Bank', 'bank_account_no' => '9988776655'],
];
$abbrs = [
    ['firm_ids' => '34', 'bank_abbr' => 'HDFC'],
    ['firm_ids' => '33', 'bank_abbr' => 'PMC'],
];
$firmBankMap = consultingFirmBankOptions($firms, $abbrs);
$integrexOptions = resolveFirmBankOptions($firmBankMap, 'integrex compliance tech private limited');
checkBank(count($integrexOptions) === 1 && $integrexOptions[0]['value'] === 'HDFC', 'Relevant firm must expose Master Creator bank abbreviation');
checkBank(strpos($integrexOptions[0]['label'], '50200112371211') !== false, 'Single bank firm option should display account number context');
$pmcOptions = resolveFirmBankOptions($firmBankMap, 'Pune Management Certification');
checkBank(count($pmcOptions) === 1 && $pmcOptions[0]['value'] === 'IDBI', 'Must derive bank abbreviation (IDBI), never consulting firm abbreviation (PMC)');
$fallbackOptions = resolveFirmBankOptions($firmBankMap, 'Fallback Firm');
checkBank(count($fallbackOptions) === 1 && $fallbackOptions[0]['value'] === 'AXIS', 'Firm without abbreviation must derive short bank abbreviation from bank name');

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

// Multi-bank Master Creator schema, validation, persistence and Payment System mapping
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE consulting_firm (consulting_firm_id INTEGER PRIMARY KEY AUTOINCREMENT, firm_name TEXT, bank_name TEXT, bank_account_no TEXT, bank_address TEXT, ifsc_code TEXT, micr_no TEXT)');
$db->exec('CREATE TABLE consulting_abbrevation (id INTEGER PRIMARY KEY AUTOINCREMENT, firm_ids TEXT, cert_id TEXT, bank_abbr TEXT)');
$db->exec("INSERT INTO consulting_firm (consulting_firm_id, firm_name) VALUES (34, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED')");
ensureConsultingFirmBanksSchema($db);

$posted = collectPostedConsultingFirmBanks([
    'firmBankName' => ['HDFC Bank', 'ICICI Bank'],
    'firmBankAccountNo' => ['50200112371211', '000905012345'],
    'firmBankAbbr' => ['HDFC', 'ICICI'],
    'firmBankIfsc' => ['hdfc0007692', 'icic0000009'],
    'firmBankMicr' => ['', ''],
    'firmBankAddress' => ['Pune', 'Mumbai'],
], false);
$validated = validateConsultingFirmBanks($posted);
checkBank(count($validated) === 2 && $validated[0]['ifsc_code'] === 'HDFC0007692', 'Multiple valid bank accounts must validate and normalize IFSC');

saveConsultingFirmBanks($db, 34, $validated);
syncConsultingFirmAbbrs($db, 34, $validated);

$multiMap = loadConsultingFirmBankOptionsMap($db);
$multiOptions = resolveFirmBankOptions($multiMap, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED');
checkBank(count($multiOptions) === 2, 'Payment system must show all multiple bank accounts configured for the consulting firm');
checkBank(isValidConsultingBankForFirm($multiMap, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'HDFC') === true, 'Primary firm bank must validate');
checkBank(isValidConsultingBankForFirm($multiMap, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'ICICI') === true, 'Second firm bank must validate');
checkBank(isValidConsultingBankForFirm($multiMap, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'OTHER_BANK') === false, 'Unconfigured bank must fail firm validation');
checkBank($db->query("SELECT bank_account_no FROM consulting_firm WHERE consulting_firm_id = 34")->fetchColumn() === '50200112371211', 'Primary bank must sync back to consulting_firm');

$dupThrown = false;
try {
    validateConsultingFirmBanks([
        ['bank_name' => 'HDFC', 'bank_account_no' => '12345678', 'bank_abbr' => 'HDFC1'],
        ['bank_name' => 'HDFC', 'bank_account_no' => '12345678', 'bank_abbr' => 'HDFC2'],
    ]);
} catch (InvalidArgumentException $e) {
    $dupThrown = true;
}
checkBank($dupThrown, 'Duplicate account numbers in the same firm must be rejected');

$dupAbbrThrown = false;
try {
    validateConsultingFirmBanks([
        ['bank_name' => 'HDFC', 'bank_account_no' => '12345678', 'bank_abbr' => 'HDFC'],
        ['bank_name' => 'ICICI', 'bank_account_no' => '87654321', 'bank_abbr' => 'hdfc'],
    ]);
} catch (InvalidArgumentException $e) {
    $dupAbbrThrown = true;
}
checkBank($dupAbbrThrown, 'Duplicate bank abbreviations in the same firm must be rejected');

$multiXpath = renderBankTable([['consulting_id' => 1, 'bank_ac' => 'ICICI', 'consulting_fees' => 'Payment', 'consulting_payment_received' => 500]], '', $multiOptions);
checkBank($multiXpath->query('//td[5]//select[@name="consultingBankAcccountNo"]/option[@value="HDFC"]')->length === 1, 'First firm bank must appear in payment dropdown');
checkBank($multiXpath->query('//td[5]//select[@name="consultingBankAcccountNo"]/option[@value="ICICI" and @selected]')->length === 1, 'Second firm bank must appear and stay selected in payment dropdown');

$invBankLabels = consultingFirmInvoiceBankLabels($db);
checkBank(($invBankLabels['34']['label'] ?? '') === 'HDFC', 'Invoicing table must show primary bank abbreviation when single bank applies');
checkBank(strpos($invBankLabels['34']['title'] ?? '', 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED') !== false, 'Tooltip should retain full consulting firm and bank details');

$resolvedExplicit = resolveInvoiceDisplayBank(['invoice_id' => 10, 'firm_id' => 34, 'bank_abbr' => 'ICICI'], [['invoice_id' => 10, 'bank_ac' => 'HDFC']], $invBankLabels);
checkBank($resolvedExplicit['label'] === 'ICICI' && $resolvedExplicit['explicit'] === true, 'Explicit invoice bank_abbr must override receipt bank');
$resolvedFromReceipt = resolveInvoiceDisplayBank(['invoice_id' => 10, 'firm_id' => 34, 'bank_abbr' => ''], [['invoice_id' => 10, 'bank_ac' => 'ICICI']], $invBankLabels);
checkBank($resolvedFromReceipt['label'] === 'ICICI' && $resolvedFromReceipt['explicit'] === false, 'Unset invoice bank_abbr must reflect linked receipt bank');
checkBank(isValidConsultingBankForFirm($multiMap, 'INTEGREX COMPLIANCE TECH PRIVATE LIMITED', 'icici') === true, 'Bank validation must match case-insensitively');

echo "PASS: multi-bank Master Creator validation/persistence, firm-scoped dropdown options, saved/legacy escaping, readonly access and no duplicate bank fields\n";
