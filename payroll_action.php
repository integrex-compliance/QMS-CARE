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

    if ($action === 'list_documents') {
        $docs = payroll_get_documents($db, $targetUserId);
        echo json_encode(['success' => true, 'documents' => $docs]);
        exit();
    }

    if ($action === 'upload_document') {
        $docType = (string)($_POST['document_type'] ?? '');
        $customName = (string)($_POST['custom_name'] ?? '');
        $file = $_FILES['document_file'] ?? [];
        $doc = payroll_upload_employee_document($db, $targetUserId, $docType, $customName, $file, $actorId, __DIR__);
        $docs = payroll_get_documents($db, $targetUserId);
        echo json_encode([
            'success' => true,
            'message' => 'Document attached successfully.',
            'document' => $doc,
            'documents' => $docs,
        ]);
        exit();
    }

    if ($action === 'delete_document') {
        $docId = (int)($_POST['document_id'] ?? 0);
        if ($docId <= 0) {
            throw new InvalidArgumentException('Invalid document ID.');
        }
        $deleted = payroll_delete_document($db, $targetUserId, $docId, __DIR__);
        if (!$deleted) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Document not found.']);
            exit();
        }
        $docs = payroll_get_documents($db, $targetUserId);
        echo json_encode(['success' => true, 'message' => 'Document deleted.', 'documents' => $docs]);
        exit();
    }

    if ($action === 'view_document') {
        $docId = (int)($_GET['document_id'] ?? 0);
        $forceDownload = !empty($_GET['download']);
        if ($docId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid document ID.']);
            exit();
        }
        $doc = payroll_get_document_by_id($db, $targetUserId, $docId);
        if (!$doc) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Document not found.']);
            exit();
        }
        $relPath = (string)($doc['file_path'] ?? '');
        $expectedPrefix = 'uploads/employee_docs/' . $targetUserId . '/';
        $absPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (strpos($relPath, $expectedPrefix) !== 0 || strpos($relPath, '..') !== false || !is_file($absPath)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Document file not found on server.']);
            exit();
        }

        $ext = strtolower((string)($doc['file_ext'] ?? ''));
        $inlineMimes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'txt' => 'text/plain; charset=utf-8',
        ];
        $contentType = (!$forceDownload && isset($inlineMimes[$ext])) ? $inlineMimes[$ext] : 'application/octet-stream';
        $disposition = (!$forceDownload && isset($inlineMimes[$ext])) ? 'inline' : 'attachment';
        $safeOrig = str_replace(['"', "\r", "\n"], '', basename((string)$doc['original_name']));
        if ($safeOrig === '') {
            $safeOrig = 'document.' . ($ext ?: 'bin');
        }

        header_remove('Content-Type');
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeOrig . '"');
        header('Content-Length: ' . (string)filesize($absPath));
        readfile($absPath);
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
