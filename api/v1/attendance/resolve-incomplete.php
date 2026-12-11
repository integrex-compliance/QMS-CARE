<?php
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/auth_middleware.php';
require_once __DIR__ . '/../helpers/incomplete_attendance.php';
require_once dirname(__DIR__, 3) . '/include/hrms.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAuth($db);
$currentUserId = (int)$user['user_id'];
$systemCode = (string)($user['system_code'] ?? 'QMS_CARE');

$input = getJsonInput();
$targetUserId = isset($input['user_id']) && is_numeric($input['user_id'])
    ? (int)$input['user_id']
    : $currentUserId;
if ($targetUserId <= 0) {
    $targetUserId = $currentUserId;
}

$policyDb = $GLOBALS['aitf_identity_db'] ?? $db;
if (!hrms_can_view_dashboard($policyDb, $currentUserId, $user['role'] ?? '', $targetUserId)
    && !canResolveIncompleteAttendance($user['role'] ?? '')) {
    jsonResponse(false, 'You do not have access to this dashboard.', [], 403);
}

$dateStr = trim((string)($input['date'] ?? ''));
$newStatus = trim((string)($input['status'] ?? ''));

try {
    $updated = resolveIncompleteAttendanceDay(
        $db,
        $user,
        $targetUserId,
        $dateStr,
        $newStatus,
        $systemCode
    );
    jsonResponse(true, 'Attendance updated with management approval.', $updated, 200);
} catch (IncompleteResolutionException $e) {
    jsonResponse(false, $e->getMessage(), [], $e->statusCode);
}
