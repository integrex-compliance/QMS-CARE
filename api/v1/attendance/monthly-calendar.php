<?php
// C:\xampp\htdocs\public_html\api\v1\attendance\monthly-calendar.php
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/auth_middleware.php';
require_once __DIR__ . '/../helpers/intermediate_reporting.php';
require_once __DIR__ . '/../helpers/incomplete_attendance.php';
require_once dirname(__DIR__, 3) . '/include/hrms.php';

date_default_timezone_set('Asia/Kolkata');

$user = requireAuth($db);
$currentUserId = (int)$user['user_id'];
$systemCode = $user['system_code'] ?? 'AITF_MAIN';

// Use the organisation's explicit dashboard permissions for attendance reads.
$targetUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : $currentUserId;
$policyDb = $GLOBALS['aitf_identity_db'] ?? $db;
if (!hrms_can_view_dashboard($policyDb, $currentUserId, $user['role'] ?? '', $targetUserId)) {
    jsonResponse(false, 'You do not have access to this dashboard.', [], 403);
}

$year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');

if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
    jsonResponse(false, 'Invalid calendar month.', [], 422);
}

$startDate = sprintf('%04d-%02d-01', $year, $month);
$endDate   = date('Y-m-t', strtotime($startDate));
$todayDate = date('Y-m-d');

ensureIncompleteAttendanceColumns($db);

$uStmt = $policyDb->prepare('SELECT user_name FROM user WHERE user_id = ? LIMIT 1');
$uStmt->execute([$targetUserId]);
$targetUserName = trim((string)($uStmt->fetchColumn() ?: ''));
if ($targetUserName === '') {
    $targetUserName = 'User #' . $targetUserId;
}

// Fetch attendance records for this month
$stmt = $db->prepare("
    SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks,
           is_manual_override, override_reason, override_by_user_id, override_by_name, override_by_role, override_at,
           punch_in_selfie_url, punch_out_selfie_url, in_latitude, in_longitude, in_address, out_latitude, out_longitude, out_address
    FROM aitf_attendance
    WHERE user_id = :uid 
      AND system_code = :sys
      AND attendance_date BETWEEN :start AND :end
    ORDER BY attendance_date ASC
");
$stmt->execute([
    ':uid' => $targetUserId,
    ':sys' => $systemCode,
    ':start' => $startDate,
    ':end' => $endDate
]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$intermediateReportsByDate = fetchIntermediateReportsByDate($db, $targetUserId, $systemCode, $startDate, $endDate);

$records = [];
$summary = [
    'present_days' => 0,
    'late_days' => 0,
    'half_days' => 0,
    'leaves' => 0,
    'holidays' => 0,
    'absent_days' => 0,
    'incomplete_days' => 0,
];

foreach ($rows as $r) {
    $dateKey = $r['attendance_date'];
    $formatted = formatAttendanceCalendarRecord($r, $todayDate, $targetUserName);
    $st = $formatted['status'];

    if ($st === 'present') {
        $summary['present_days']++;
    } elseif ($st === 'late') {
        $summary['late_days']++;
    } elseif ($st === 'halfday') {
        $summary['half_days']++;
    } elseif ($st === 'leave') {
        $summary['leaves']++;
    } elseif ($st === 'holiday') {
        $summary['holidays']++;
    } elseif ($st === 'absent') {
        $summary['absent_days']++;
    } elseif ($st === 'incomplete') {
        $summary['incomplete_days']++;
    }

    $dayReports = $intermediateReportsByDate[$dateKey] ?? [];
    $formatted['intermediate_reports'] = $dayReports;
    $formatted['intermediate_reports_count'] = count($dayReports);
    $records[$dateKey] = $formatted;
}

$weekoffDay = hrms_weekoff_day($policyDb);
$weekoffDates = hrms_weekoff_dates($year, $month, $weekoffDay);
$summary['weekoff_days'] = count($weekoffDates);
$summary['working_days'] = (int)date('t', strtotime($startDate)) - count($weekoffDates);
jsonResponse(true, "Monthly calendar fetched", [
    'weekoff_day' => $weekoffDay,
    'weekoff_dates' => $weekoffDates,
    'year' => $year,
    'month' => $month,
    'user_id' => $targetUserId,
    'can_resolve_incomplete' => canResolveIncompleteAttendance($user['role'] ?? ''),
    'records' => $records,
    'summary' => $summary
], 200);
