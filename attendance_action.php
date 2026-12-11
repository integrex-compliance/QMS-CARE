<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kolkata');
include_once __DIR__ . '/dbConnect.php';
require_once __DIR__ . '/include/hrms.php';
require_once __DIR__ . '/api/v1/helpers/incomplete_attendance.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id'])) {
    echo json_encode(['success' => false, 'error' => 'Please log in to perform this action.']);
    exit();
}

if (!isset($db) || !($db instanceof PDO)) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed.']);
    exit();
}

$currentUserId = (int)$_SESSION['id'];
$currentUserRole = (string)(isset($_SESSION['role']) ? $_SESSION['role'] : '');

// Permission helpers
if (!function_exists('aitf_is_main_admin_role')) {
    function aitf_is_main_admin_role($role) {
        $r = strtolower(str_replace([' ', '_', '-'], '', (string)$role));
        return in_array($r, ['mainadmin', 'topmgmt', 'topmanagement', 'director'], true);
    }
}

if (!function_exists('aitf_can_manage_attendance')) {
    function aitf_can_manage_attendance($role) {
        $r = strtolower(str_replace([' ', '_', '-'], '', (string)$role));
        return in_array($r, ['mainadmin', 'admin', 'finance', 'bdm', 'officebdm', 'topmgmt', 'topmanagement', 'director', 'taskmanager'], true)
            || (class_exists('Utitlity') && (Utitlity::checkForMainAdmin() || Utitlity::checkForUserAdmin()));
    }
}

$action = isset($_POST['action']) ? trim($_POST['action']) : '';
$targetUserId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : $currentUserId;
if ($targetUserId <= 0) {
    $targetUserId = $currentUserId;
}

// Can only manage other users if admin / manager / Finance
$isManager = aitf_can_manage_attendance($currentUserRole) || aitf_is_main_admin_role($currentUserRole);
$canResolveAction = ($action === 'resolve_incomplete') && canResolveIncompleteAttendance($currentUserRole);
if ((!hrms_can_view_dashboard($db, $currentUserId, $currentUserRole, $targetUserId) && !$canResolveAction)
    || ($action !== 'fetch_month' && $targetUserId !== $currentUserId && !$isManager)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Permission denied to manage other users attendance.']);
    exit();
}

$dateStr = isset($_POST['date']) ? trim($_POST['date']) : '';
if (!empty($dateStr) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
    echo json_encode(['success' => false, 'error' => 'Invalid date format (YYYY-MM-DD required).']);
    exit();
}

$systemCode = 'QMS_CARE';

if ($action === 'mark' || $action === 'clear') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Manual attendance status modification is disabled.']);
    exit();
} elseif ($action === 'resolve_incomplete') {
    if (!canResolveIncompleteAttendance($currentUserRole)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Only Top Management or Finance can update incomplete attendance days.']);
        exit();
    }
    $newStatus = isset($_POST['status']) ? trim((string)$_POST['status']) : '';
    try {
        $actorUser = [
            'user_id' => $currentUserId,
            'user_name' => (string)($_SESSION['username'] ?? 'Management'),
            'role' => $currentUserRole,
        ];
        $updated = resolveIncompleteAttendanceDay($db, $actorUser, $targetUserId, $dateStr, $newStatus, null);
        echo json_encode(['success' => true, 'record' => toWebAttendanceRecord($updated)]);
    } catch (IncompleteResolutionException $e) {
        http_response_code($e->statusCode);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit();
} elseif ($action === 'fetch_month') {
    $year = isset($_POST['year']) ? (int)$_POST['year'] : (int)date('Y');
    $month = isset($_POST['month']) ? (int)$_POST['month'] : (int)date('m');
    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid calendar month.']);
        exit;
    }
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = date('Y-m-t', strtotime($startDate));
    $todayDate = date('Y-m-d');
    ensureIncompleteAttendanceColumns($db);

    $uStmt = $db->prepare('SELECT user_name FROM user WHERE user_id = ? LIMIT 1');
    $uStmt->execute([$targetUserId]);
    $targetUserName = trim((string)($uStmt->fetchColumn() ?: 'User #' . $targetUserId));

    $fetchStmt = $db->prepare("
        SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks,
               is_manual_override, override_reason, override_by_user_id, override_by_name, override_by_role, override_at,
               punch_in_selfie_url, punch_out_selfie_url, 
               in_latitude, in_longitude, in_address, 
               out_latitude, out_longitude, out_address
        FROM aitf_attendance
        WHERE user_id = ? AND attendance_date BETWEEN ? AND ?
        ORDER BY attendance_date ASC
    ");
    $fetchStmt->execute([$targetUserId, $startDate, $endDate]);
    $rows = $fetchStmt->fetchAll(PDO::FETCH_ASSOC);

    $records = [];
    foreach ($rows as $r) {
        $formatted = formatAttendanceCalendarRecord($r, $todayDate, $targetUserName);
        $records[$r['attendance_date']] = toWebAttendanceRecord($formatted);
    }
    if (function_exists('hrms_month_holidays')) {
        foreach (hrms_month_holidays($db, $year, $month) as $hd => $hname) {
            if (!isset($records[$hd])) {
                $records[$hd] = [
                    'status' => 'holiday',
                    'label' => 'Holiday',
                    'inTime' => '--',
                    'outTime' => '--',
                    'workingHours' => null,
                    'inAddress' => null,
                    'outAddress' => null,
                    'note' => $hname,
                    'selfieUrl' => '',
                    'outSelfieUrl' => '',
                    'intermediateReports' => [],
                ];
            }
        }
    }
    $weekoffDay = hrms_weekoff_day($db);
    echo json_encode(['success' => true, 'records' => $records, 'weekoff_day' => $weekoffDay, 'weekoff_dates' => hrms_weekoff_dates($year, $month, $weekoffDay)]);
    exit();
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid action.']);
    exit();
}
