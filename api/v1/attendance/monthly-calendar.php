<?php
// C:\xampp\htdocs\public_html\api\v1\attendance\monthly-calendar.php
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/auth_middleware.php';
require_once __DIR__ . '/../helpers/intermediate_reporting.php';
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

// Fetch attendance records for this month
$stmt = $db->prepare("
    SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks, punch_in_selfie_url, punch_out_selfie_url, in_latitude, in_longitude, in_address, out_latitude, out_longitude, out_address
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
    'holidays' => 0
];

foreach ($rows as $r) {
    $dateKey = $r['attendance_date'];
    $st = strtolower($r['status'] ?? 'present');
    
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
    }

    $inAddr = trim($r['in_address'] ?? '');
    if ($inAddr === '' && !empty($r['in_latitude']) && !empty($r['in_longitude'])) {
        $inAddr = $r['in_latitude'] . ', ' . $r['in_longitude'];
    }
    if ($inAddr === '') $inAddr = null;

    $outAddr = trim($r['out_address'] ?? '');
    if ($outAddr === '' && !empty($r['out_latitude']) && !empty($r['out_longitude'])) {
        $outAddr = $r['out_latitude'] . ', ' . $r['out_longitude'];
    }
    if ($outAddr === '') $outAddr = null;

    $dayReports = $intermediateReportsByDate[$dateKey] ?? [];
    $records[$dateKey] = [
        'status' => $st,
        'label' => ucfirst($st),
        'in_time' => !empty($r['in_time']) ? date('h:i A', strtotime($r['in_time'])) : '--',
        'out_time' => !empty($r['out_time']) ? date('h:i A', strtotime($r['out_time'])) : '--',
        'working_hours' => (float)$r['total_working_hours'],
        'note' => $r['remarks'] ?? '',
        'punch_in_selfie_url' => $r['punch_in_selfie_url'] ?? '',
        'punch_out_selfie_url' => $r['punch_out_selfie_url'] ?? '',
        'in_address' => $inAddr,
        'clock_in_location' => $inAddr,
        'in_latitude' => $r['in_latitude'] !== null ? (float)$r['in_latitude'] : null,
        'in_longitude' => $r['in_longitude'] !== null ? (float)$r['in_longitude'] : null,
        'out_address' => $outAddr,
        'clock_out_location' => $outAddr,
        'out_latitude' => $r['out_latitude'] !== null ? (float)$r['out_latitude'] : null,
        'out_longitude' => $r['out_longitude'] !== null ? (float)$r['out_longitude'] : null,
        'intermediate_reports' => $dayReports,
        'intermediate_reports_count' => count($dayReports),
    ];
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
    'records' => $records,
    'summary' => $summary
], 200);
