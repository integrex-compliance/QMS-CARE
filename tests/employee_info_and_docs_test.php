<?php
// Run: C:\xampp\php\php.exe tests\employee_info_and_docs_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('PHPUNIT_TEST_ALLOW_LOCAL_FILE_MOVE', true);

require_once __DIR__ . '/../include/hrms.php';
require_once __DIR__ . '/../include/payroll.php';

function assertEmpTest($cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException('FAIL: ' . $msg);
    }
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_name TEXT, role TEXT, abbreviation TEXT, email_id TEXT, e_id TEXT, designation_assigned TEXT, contact_no TEXT, is_deleted TEXT)');
$db->exec('CREATE TABLE aitf_attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, system_code TEXT, attendance_date TEXT, status TEXT, in_time TEXT, out_time TEXT, total_working_hours REAL, remarks TEXT)');

hrms_ensure_schema($db);
payroll_ensure_schema($db);

$userRow = [
    'user_id' => 25,
    'user_name' => 'Aarav Patel',
    'role' => 'Consultant',
    'abbreviation' => 'AP',
    'email_id' => 'aarav@aitf.co.in',
    'e_id' => 'EMP-025',
    'designation_assigned' => 'Lead Auditor',
    'contact_no' => '9876500001',
    'is_deleted' => '0',
];

// 1. Default fallbacks before first save
$initial = payroll_get_employee_info($db, 25, $userRow);
assertEmpTest($initial['full_name'] === 'Aarav Patel', 'Initial full_name should fall back to user_name');
assertEmpTest($initial['mobile_no'] === '9876500001', 'Initial mobile_no should fall back to contact_no');
assertEmpTest($initial['email_addresses'] === 'aarav@aitf.co.in', 'Initial email_addresses should fall back to email_id');

// 2. Full save with Same as Current Address checked
$savedSame = payroll_save_employee_info($db, 25, [
    'full_name' => 'Aarav M. Patel',
    'monthly_basic_salary' => 42000,
    'employee_code' => 'EMP-025',
    'designation' => 'Lead Auditor',
    'department' => 'ISO Consulting',
    'joining_date' => '2024-03-15',
    'payment_mode' => 'Bank Transfer',
    'mobile_no' => '9876500001',
    'alternate_contact' => '9823000002',
    'email_addresses' => 'aarav@aitf.co.in, aarav.patel@gmail.com',
    'current_street' => '102 MG Road',
    'current_city' => 'Pune',
    'current_state' => 'Maharashtra',
    'current_pincode' => '411001',
    'current_country' => 'India',
    'same_as_current_address' => '1',
    'permanent_street' => 'Old Ignored Street',
    'date_of_birth' => '1993-08-21',
    'pan_no' => 'abcde1234f',
    'uan_pf_no' => '100987654321',
    'emergency_contact' => '9811122233 - Meera Patel (Spouse)',
    'blood_group' => 'O+',
    'medical_conditions' => 'None',
    'bank_account_holder' => 'Aarav M Patel',
    'bank_name' => 'HDFC Bank, Pune Camp Branch',
    'bank_account_no' => '50100123456789',
    'bank_ifsc' => 'hdfc0000123',
    'bank_account_type' => 'Savings',
], 1);

assertEmpTest($savedSame['full_name'] === 'Aarav M. Patel', 'Full name mismatch');
assertEmpTest($savedSame['same_as_current_address'] === 1, 'same_as_current_address should be 1');
assertEmpTest($savedSame['permanent_street'] === '102 MG Road', 'Permanent street should mirror current street when same_as_current_address=1');
assertEmpTest($savedSame['permanent_pincode'] === '411001', 'Permanent pincode should mirror current pincode');
assertEmpTest($savedSame['pan_no'] === 'ABCDE1234F', 'PAN should be uppercased');
assertEmpTest($savedSame['bank_ifsc'] === 'HDFC0000123', 'IFSC should be uppercased');
assertEmpTest($savedSame['uan_pf_no'] === '100987654321', 'UAN/PF mismatch');
assertEmpTest($savedSame['blood_group'] === 'O+', 'Blood group mismatch');
assertEmpTest($savedSame['bank_account_holder'] === 'Aarav M Patel', 'Account holder mismatch');
assertEmpTest($savedSame['bank_account_type'] === 'Savings', 'Account type mismatch');

// 3. Partial update preserves existing fields
$afterPartial = payroll_save_employee_info($db, 25, ['monthly_basic_salary' => 45000], 1);
assertEmpTest(abs($afterPartial['monthly_basic_salary'] - 45000.0) < 0.01, 'Salary must update');
assertEmpTest($afterPartial['full_name'] === 'Aarav M. Patel', 'Partial update must preserve full_name');
assertEmpTest($afterPartial['bank_account_holder'] === 'Aarav M Patel', 'Partial update must preserve bank_account_holder');

// 4. Separate permanent address when same_as_current_address=0
$separatePerm = payroll_save_employee_info($db, 25, [
    'same_as_current_address' => '0',
    'permanent_street' => '45 Ring Road',
    'permanent_city' => 'Nashik',
    'permanent_state' => 'Maharashtra',
    'permanent_pincode' => '422001',
    'permanent_country' => 'India',
], 1);
assertEmpTest($separatePerm['same_as_current_address'] === 0, 'same_as_current_address should be 0');
assertEmpTest($separatePerm['permanent_city'] === 'Nashik', 'Permanent city should update independently');
assertEmpTest($separatePerm['current_city'] === 'Pune', 'Current city should remain Pune');

// 5. Document type label resolution & validation
$otherErr = false;
try {
    payroll_resolve_document_label('other', '   ');
} catch (InvalidArgumentException $e) {
    $otherErr = true;
}
assertEmpTest($otherErr, 'Empty custom name for Other document must throw InvalidArgumentException');

$invalidTypeErr = false;
try {
    payroll_resolve_document_label('invalid_doc_type', '');
} catch (InvalidArgumentException $e) {
    $invalidTypeErr = true;
}
assertEmpTest($invalidTypeErr, 'Invalid document type must throw InvalidArgumentException');

$aadhaarResolved = payroll_resolve_document_label('aadhaar_card', '');
assertEmpTest($aadhaarResolved['label'] === 'Aadhaar Card', 'Aadhaar label mismatch');
$otherResolved = payroll_resolve_document_label('other', 'Passport Copy');
assertEmpTest($otherResolved['label'] === 'Passport Copy', 'Other custom label mismatch');

// 6. Multiple document upload, list, and delete using isolated temp project dir
$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qms_emp_doc_test_' . uniqid();
mkdir($tmpRoot, 0777, true);
$tmpFile1 = $tmpRoot . DIRECTORY_SEPARATOR . 'sample_aadhaar.pdf';
$tmpFile2 = $tmpRoot . DIRECTORY_SEPARATOR . 'sample_passport.png';
file_put_contents($tmpFile1, '%PDF-1.4 sample aadhaar');
file_put_contents($tmpFile2, 'fake png bytes');

try {
    $doc1 = payroll_upload_employee_document($db, 25, 'aadhaar_card', '', [
        'name' => 'aadhaar_front_back.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $tmpFile1,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpFile1),
    ], 1, $tmpRoot);

    $doc2 = payroll_upload_employee_document($db, 25, 'other', 'Passport', [
        'name' => 'passport_scan.png',
        'type' => 'image/png',
        'tmp_name' => $tmpFile2,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpFile2),
    ], 1, $tmpRoot);

    $doc3 = payroll_upload_employee_document($db, 25, 'pan_card', '', [
        'name' => 'pan.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $tmpFile1,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpFile1),
    ], 1, $tmpRoot);

    $docs = payroll_get_documents($db, 25);
    assertEmpTest(count($docs) === 3, 'Should store unlimited multiple documents (expected 3)');
    assertEmpTest($docs[0]['document_label'] === 'PAN Card', 'Latest uploaded doc should appear first');
    assertEmpTest($docs[1]['document_type'] === 'other' && $docs[1]['document_label'] === 'Passport', 'Other doc custom name mismatch');

    $storedAbs1 = $tmpRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $doc1['file_path']);
    assertEmpTest(is_file($storedAbs1), 'Uploaded file must exist on disk');

    $deleted = payroll_delete_document($db, 25, (int)$doc1['id'], $tmpRoot);
    assertEmpTest($deleted === true, 'Delete must return true');
    assertEmpTest(!is_file($storedAbs1), 'Deleted file must be removed from disk');
    assertEmpTest(count(payroll_get_documents($db, 25)) === 2, '2 docs should remain after deleting 1');
} finally {
    // Cleanup temp test folder
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
    }
    @rmdir($tmpRoot);
}

echo "PASS: all employee information fields, address sync, partial update preservation, and unlimited document attachment tests passed\n";
