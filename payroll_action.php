<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/dbConnect.php';
require_once __DIR__ . '/utility.php';
require_once __DIR__ . '/include/hrms.php';
require_once __DIR__ . '/include/payroll.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id']) || !isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$actorId = (int)$_SESSION['id'];
$actorRole = (string)($_SESSION['role'] ?? '');

if (!payroll_is_authorized_role($actorRole)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied. Only Main Admin and Finance can manage payroll.']);
    exit();
}

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

$year = (int)($_POST['year'] ?? $_GET['year'] ?? date('Y'));
$month = (int)($_POST['month'] ?? $_GET['month'] ?? date('n'));
if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Invalid year or month.']);
    exit();
}
$monthYm = sprintf('%04d-%02d', $year, $month);

if ($action === 'load_all_salary') {
    try {
        $sheet = payroll_calculate_all_employees($db, $year, $month);
        echo json_encode(['success' => true, 'sheet' => $sheet]);
    } catch (Throwable $e) {
        error_log('Payroll all-salary error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to load organisation salary sheet.']);
    }
    exit();
}

$targetUserId = (int)($_POST['target_user_id'] ?? $_GET['target_user_id'] ?? $actorId);
if ($targetUserId <= 0) {
    $targetUserId = $actorId;
}

if (!hrms_can_view_dashboard($db, $actorId, $actorRole, $targetUserId)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'You do not have access to this employee dashboard.']);
    exit();
}

$uStmt = $db->prepare('SELECT * FROM `user` WHERE user_id = ? LIMIT 1');
$uStmt->execute([$targetUserId]);
$targetUserRow = $uStmt->fetch(PDO::FETCH_ASSOC);
if (!$targetUserRow) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Employee not found.']);
    exit();
}

try {
    if ($action === 'load_month') {
        $payroll = payroll_calculate_month($db, $targetUserId, $year, $month, $targetUserRow);
        echo json_encode(['success' => true, 'payroll' => $payroll]);
        exit();
    }

    if ($action === 'save_employee_info') {
        payroll_save_employee_info($db, $targetUserId, $_POST, $actorId);
        $payroll = payroll_calculate_month($db, $targetUserId, $year, $month, $targetUserRow);
        echo json_encode(['success' => true, 'message' => 'Employee information saved.', 'payroll' => $payroll]);
        exit();
    }

    if ($action === 'save_components') {
        $incentives = json_decode((string)($_POST['incentives_json'] ?? '[]'), true);
        $allowances = json_decode((string)($_POST['allowances_json'] ?? '[]'), true);
        if (!is_array($incentives) || !is_array($allowances)) {
            throw new InvalidArgumentException('Invalid incentives or allowances payload.');
        }
        payroll_save_components($db, $targetUserId, $monthYm, $incentives, $allowances, $actorId);
        $payroll = payroll_calculate_month($db, $targetUserId, $year, $month, $targetUserRow);
        echo json_encode(['success' => true, 'message' => 'Incentives & allowances saved for ' . $payroll['month_label'] . '.', 'payroll' => $payroll]);
        exit();
    }

    if ($action === 'resolve_incomplete') {
        $dateStr = trim((string)($_POST['attendance_date'] ?? ''));
        $status = trim((string)($_POST['override_status'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));
        payroll_save_attendance_override($db, $targetUserId, $dateStr, $status, $note, $actorId);
        $payroll = payroll_calculate_month($db, $targetUserId, $year, $month, $targetUserRow);
        echo json_encode(['success' => true, 'message' => 'Attendance status updated for ' . $dateStr . '.', 'payroll' => $payroll]);
        exit();
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid action.']);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Payroll action error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to process payroll action.']);
}
