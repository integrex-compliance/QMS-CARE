<?php
// Run: C:\xampp\php\php.exe tests\payroll_calculation_regression.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../include/hrms.php';
require_once __DIR__ . '/../include/payroll.php';

function assertPayroll($cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException('FAIL: ' . $msg);
    }
}

// 1. Role authorization check
assertPayroll(payroll_is_authorized_role('Main Admin') === true, 'Main Admin must be authorized');
assertPayroll(payroll_is_authorized_role('Finance') === true, 'Finance must be authorized');
assertPayroll(payroll_is_authorized_role('Admin') === false, 'Regular Admin must NOT see payroll sections');
assertPayroll(payroll_is_authorized_role('Consultant') === false, 'Consultant must NOT see payroll sections');
assertPayroll(payroll_is_authorized_role('Marketing') === false, 'Marketing must NOT see payroll sections');

// Setup SQLite in-memory DB
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_name TEXT, role TEXT, abbreviation TEXT, email_id TEXT, e_id TEXT, designation_assigned TEXT, is_deleted TEXT)');
$db->exec('CREATE TABLE aitf_attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, system_code TEXT, attendance_date TEXT, status TEXT, in_time TEXT, out_time TEXT, total_working_hours REAL, remarks TEXT)');
hrms_ensure_schema($db);
hrms_save_weekoff($db, '4', 1); // Thursday weekoff
payroll_ensure_schema($db);

$db->exec("INSERT INTO user VALUES (10, 'Test Emp', 'Consultant', 'TE', 'te@example.com', 'E010', 'Consultant', '0')");
payroll_save_employee_info($db, 10, ['monthly_basic_salary' => 35000], 1);

// 2. Full month Nov 2026 (30 days, 4 Thursdays = 26 working days): 24 present + 2 holidays = 26 paid days
$attStmt = $db->prepare('INSERT INTO aitf_attendance (user_id, system_code, attendance_date, status, in_time, out_time) VALUES (?, ?, ?, ?, ?, ?)');
$novHolidays = ['2026-11-04', '2026-11-16'];
for ($d = 1; $d <= 30; $d++) {
    $dt = sprintf('2026-11-%02d', $d);
    $dow = (int)date('w', strtotime($dt));
    if ($dow === 4) continue; // Thursday weekoff
    if (in_array($dt, $novHolidays, true)) {
        $attStmt->execute([10, 'QMS_CARE', $dt, 'holiday', null, null]);
    } else {
        $attStmt->execute([10, 'QMS_CARE', $dt, 'present', '09:30:00', '18:30:00']);
    }
}
$novFull = payroll_calculate_month($db, 10, 2026, 11, [], '2026-12-10');
assertPayroll(abs($novFull['summary']['payable_days'] - 26.0) < 0.01, 'Nov full month must be 26 payable days');
assertPayroll(abs($novFull['summary']['earned_basic'] - 35000.0) < 0.05, 'Nov full month earned basic must be 35000');

// Mark 2 days in Nov as leave => 24 paid days => 24 * (35000 / 26) = 32307.69
$db->exec("UPDATE aitf_attendance SET status = 'leave', in_time = NULL, out_time = NULL WHERE user_id = 10 AND attendance_date IN ('2026-11-02', '2026-11-03')");
$nov2Leave = payroll_calculate_month($db, 10, 2026, 11, [], '2026-12-10');
assertPayroll(abs($nov2Leave['summary']['payable_days'] - 24.0) < 0.01, 'Nov with 2 leaves must be 24 payable days');
assertPayroll(abs($nov2Leave['summary']['earned_basic'] - round(24 * (35000 / 26), 2)) < 0.05, 'Nov with 2 leaves earned basic mismatch');

// 3. Running daily accrual in Dec 2026 (Dec 1..10 vs Dec 1..11) + Late-mark 4 vs 5 rule
$db->exec('DELETE FROM aitf_attendance WHERE user_id = 10');
// Dec 2026: Thursdays are Dec 3 and Dec 10.
// Working days Dec 1..10: 1, 2, 4, 5, 6, 7, 8, 9 (8 days)
$decLates4 = [
    '2026-12-01' => '09:50:00', // Tier 1: 200
    '2026-12-02' => '10:15:00', // Tier 2: 300
    '2026-12-04' => '09:59:00', // Tier 1: 200
    '2026-12-05' => '10:30:00', // Tier 2: 300
    '2026-12-06' => '09:30:00', // On time
    '2026-12-07' => '09:40:00', // On time
    '2026-12-08' => '09:45:00', // On time
    '2026-12-09' => '09:35:00', // On time
];
foreach ($decLates4 as $dt => $inT) {
    $attStmt->execute([10, 'QMS_CARE', $dt, 'present', $inT, '18:30:00']);
}

$dec10 = payroll_calculate_month($db, 10, 2026, 12, [], '2026-12-10');
assertPayroll(abs($dec10['summary']['payable_days'] - 8.0) < 0.01, 'Dec 10 must have 8 payable days');
assertPayroll(abs($dec10['summary']['earned_basic'] - round(8 * (35000 / 26), 2)) < 0.05, 'Dec 10 basic mismatch');
assertPayroll($dec10['summary']['grace_late_count'] === 4, 'Must have 4 grace lates');
assertPayroll(abs($dec10['summary']['total_late_penalty'] - 0.0) < 0.01, '4 late logins must have Rs 0 penalty');

// 5th late login on Dec 11 (09:55:00 => Rs 200) -> All 5 penalized (200+300+200+300+200 = 1200)
$attStmt->execute([10, 'QMS_CARE', '2026-12-11', 'late', '09:55:00', '18:30:00']);
$dec11 = payroll_calculate_month($db, 10, 2026, 12, [], '2026-12-11');
assertPayroll(abs($dec11['summary']['payable_days'] - 9.0) < 0.01, 'Dec 11 must have 9 payable days');
assertPayroll($dec11['summary']['grace_late_count'] === 5, 'Must have 5 grace lates');
assertPayroll(abs($dec11['summary']['total_late_penalty'] - 1200.0) < 0.01, '5+ lates must penalize all 5 days = Rs 1200');

// 4. Single-day 10:30-11:00 (Rs 500 immediate) + >11:00 (Half day)
$db->exec("INSERT INTO user VALUES (11, 'Emp B', 'Consultant', 'EB', 'eb@example.com', 'E011', 'Consultant', '0')");
payroll_save_employee_info($db, 11, ['monthly_basic_salary' => 26000], 1); // Rs 1000/day
$attStmt->execute([11, 'QMS_CARE', '2026-12-01', 'late', '10:45:00', '18:30:00']); // Immediate 500
$attStmt->execute([11, 'QMS_CARE', '2026-12-02', 'halfday', '11:05:00', '18:30:00']); // Half day (0.5 day = 500)
$attStmt->execute([11, 'QMS_CARE', '2026-12-04', 'present', '09:50:00', null]); // Past incomplete (no out_time)
$empB = payroll_calculate_month($db, 11, 2026, 12, [], '2026-12-05');
assertPayroll($empB['summary']['immediate_500_count'] === 1, '10:45 arrival must trigger Rs 500 immediate penalty');
assertPayroll(abs($empB['summary']['total_late_penalty'] - 500.0) < 0.01, 'Total penalty must be 500');
assertPayroll($empB['summary']['half_days'] === 1, '11:05 arrival must be halfday');
assertPayroll($empB['summary']['incomplete_days'] === 1, 'Dec 4 with no punch-out must be Incomplete');
assertPayroll(abs($empB['summary']['payable_days'] - 1.5) < 0.01, 'Paid days before resolving incomplete must be 1.5 (1 + 0.5 + 0)');

// Resolve Dec 4 as Present -> payable_days = 2.5, grace_late_count = 1 (still <=4, Rs 0 extra penalty)
payroll_save_attendance_override($db, 11, '2026-12-04', 'present', 'Forgot to clock out', 1);
$empBResolved = payroll_calculate_month($db, 11, 2026, 12, [], '2026-12-05');
assertPayroll(abs($empBResolved['summary']['payable_days'] - 2.5) < 0.01, 'After marking incomplete Present, payable days must be 2.5');
assertPayroll($empBResolved['summary']['pending_incomplete_count'] === 0, 'Pending incomplete count must be 0');

// 5. Incentives & Allowances calculation
payroll_save_components(
    $db,
    11,
    '2026-12',
    [['title' => 'ISO Consulting Projects', 'multi_factor' => 2, 'amount' => 2500]],
    [['title' => 'Travelling Bike Petrol charges / Km', 'multi_factor' => 100, 'amount' => 1.5]],
    1
);
$empBFinal = payroll_calculate_month($db, 11, 2026, 12, [], '2026-12-05');
// Basic: 2.5 * 1000 = 2500; Incentives: 5000; Allowances: 150; Penalty: 500 => Net: 7150
assertPayroll(abs($empBFinal['summary']['total_incentives'] - 5000.0) < 0.01, 'Incentives total mismatch');
assertPayroll(abs($empBFinal['summary']['total_allowances'] - 150.0) < 0.01, 'Allowances total mismatch');
assertPayroll(abs($empBFinal['summary']['net_payable_salary'] - 7150.0) < 0.01, 'Net payable salary mismatch');

// 6. Incentive-only (blank allowance placeholder row with factor=1, amount=0) & Allowance-only
$incOnly = payroll_save_components(
    $db,
    11,
    '2026-12',
    [['title' => 'zed allocation', 'multi_factor' => 4, 'amount' => 2500]],
    [['title' => '', 'multi_factor' => 1, 'amount' => 0]],
    1
);
assertPayroll(abs($incOnly['total_incentives'] - 10000.0) < 0.01 && abs($incOnly['total_allowances'] - 0.0) < 0.01, 'Incentive-only save with blank allowance row must succeed');

$allowOnly = payroll_save_components(
    $db,
    11,
    '2026-12',
    [['title' => '', 'multi_factor' => 1, 'amount' => 0]],
    [['title' => 'Travelling Bike Petrol charges / Km', 'multi_factor' => 20, 'amount' => 1.5]],
    1
);
assertPayroll(abs($allowOnly['total_incentives'] - 0.0) < 0.01 && abs($allowOnly['total_allowances'] - 30.0) < 0.01, 'Allowance-only save with blank incentive row must succeed');

// 7. Organisation Paid Holiday integration + All-Employees Aggregation
hrms_save_holiday($db, '2026-12-08', 'Foundation Day', 1); // Working Tuesday with no attendance row for Emp 11 -> becomes Paid Holiday
$empBWithHol = payroll_calculate_month($db, 11, 2026, 12, [], '2026-12-05'); // Cutoff Dec 5 => holiday on Dec 8 not yet elapsed
$empBDec9 = payroll_calculate_month($db, 11, 2026, 12, [], '2026-12-09'); // Cutoff Dec 9 => Dec 8 paid holiday counts +1.0 day!
assertPayroll($empBDec9['summary']['holiday_days'] === 1, 'Org paid holiday must count as 1 paid holiday');
assertPayroll(abs($empBDec9['summary']['payable_days'] - 3.5) < 0.01, 'Payable days must include Dec 8 paid holiday (2.5 + 1.0 = 3.5)');

$sheet = payroll_calculate_all_employees($db, 2026, 12, '2026-12-09');
assertPayroll($sheet['totals']['employee_count'] === 2, 'Must include both active employees');
assertPayroll(abs($sheet['totals']['total_allowances'] - 30.0) < 0.01, 'All-employees allowances total mismatch');
assertPayroll($sheet['totals']['total_net_salary'] > 0, 'All-employees net salary must be positive');

echo "PASS: all payroll, daily accrual, 26-day divisor, late-mark 4/5 penalty, incomplete override, holiday, all-employee sheet, and incentive/allowance tests passed\n";
