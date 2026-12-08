<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/dbConnect.php';
require_once __DIR__ . '/include/bad_debts_helper.php';

date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json');

function badDebtJsonResponse(array $payload, int $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

try {
    if (empty($_SESSION['username']) || !aitf_can_view_bad_debts()) {
        badDebtJsonResponse(['success' => false, 'message' => 'Unauthorized access. Please sign in with a valid staff account.'], 403);
    }

    aitf_bad_debts_schema($db);

    $action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));
    $username = trim((string)($_SESSION['username'] ?? 'Staff'));

    if ($action === 'getBadDebtSettlement') {
        $customerId = (int)($_POST['customer_id'] ?? $_GET['customer_id'] ?? 0);
        $serviceId = (int)($_POST['service_id'] ?? $_GET['service_id'] ?? 0);
        if ($customerId <= 0 || $serviceId <= 0) {
            badDebtJsonResponse(['success' => false, 'message' => 'Invalid customer or service ID.'], 400);
        }
        badDebtJsonResponse(aitf_service_bad_debt_snapshot($db, $customerId, $serviceId));
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        badDebtJsonResponse(['success' => false, 'message' => 'Use POST for bad debt changes.'], 405);
    }

    if ($action === 'markBadDebt') {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $serviceId = (int)($_POST['service_id'] ?? 0);
        badDebtJsonResponse(aitf_mark_bad_debt($db, $customerId, $serviceId, $_POST, $username));
    }

    if ($action === 'approveBadDebt') {
        $badDebtId = (int)($_POST['bad_debt_id'] ?? 0);
        badDebtJsonResponse(aitf_approve_bad_debt($db, $badDebtId, $username));
    }

    if ($action === 'revertBadDebt') {
        $badDebtId = (int)($_POST['bad_debt_id'] ?? 0);
        badDebtJsonResponse(aitf_revert_bad_debt($db, $badDebtId, $username));
    }

    badDebtJsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (InvalidArgumentException $e) {
    badDebtJsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    $code = stripos($e->getMessage(), 'Unauthorized') === 0 ? 403 : 400;
    badDebtJsonResponse(['success' => false, 'message' => $e->getMessage()], $code);
} catch (Throwable $e) {
    error_log('Bad debt action failed: ' . $e->getMessage());
    badDebtJsonResponse(['success' => false, 'message' => 'Unable to process Bad Debt request. Please retry.'], 500);
}
