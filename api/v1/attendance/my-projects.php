<?php
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/auth_middleware.php';
require_once __DIR__ . '/../helpers/intermediate_reporting.php';
require_once dirname(__DIR__, 3) . '/include/dashboard_projects.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAuth($db);
$uid = (int)$user['user_id'];
$sys = (string)($user['system_code'] ?? 'AITF_MAIN');

if (!isQmsSystemCode($sys)) {
    jsonResponse(false, 'My projects for intermediate reporting are only available for QMS Care users.', [], 403);
}

$policyDb = $GLOBALS['aitf_identity_db'] ?? $db;
$projects = dashboardProjectsForUser($policyDb, $uid);

// Count total visits recorded per (customer_id, service_id)
$visitCountsByKey = [];
$visitCountsByCustomer = [];
try {
    $vcStmt = $db->prepare("
        SELECT customer_id, service_id, COUNT(*) AS cnt
        FROM aitf_intermediate_reports
        WHERE system_code = :sys AND customer_id IS NOT NULL
        GROUP BY customer_id, service_id
    ");
    $vcStmt->execute([':sys' => $sys]);
    while ($row = $vcStmt->fetch(PDO::FETCH_ASSOC)) {
        $cid = (int)$row['customer_id'];
        $sid = $row['service_id'] !== null ? (int)$row['service_id'] : 0;
        $cnt = (int)$row['cnt'];
        if ($sid > 0) {
            $visitCountsByKey[$cid . ':' . $sid] = $cnt;
        }
        $visitCountsByCustomer[$cid] = ($visitCountsByCustomer[$cid] ?? 0) + $cnt;
    }
} catch (PDOException $e) {
    if (!in_array((string)$e->getCode(), ['42S02', '42S22'], true)) {
        throw $e;
    }
}

$items = [];
foreach ($projects as $p) {
    $cid = (int)$p['customer_id'];
    $sid = (int)$p['service_id'];
    $key = $cid . ':' . $sid;
    $items[] = [
        'service_id' => $sid,
        'customer_id' => $cid,
        'client_name' => trim((string)($p['company_name'] ?? '')) ?: ('Client #' . $cid),
        'service_name' => isset($p['service_name']) && trim((string)$p['service_name']) !== ''
            ? trim((string)$p['service_name'])
            : null,
        'service_type' => isset($p['service_type']) && trim((string)$p['service_type']) !== ''
            ? trim((string)$p['service_type'])
            : null,
        'status' => (string)($p['add_service_to'] ?? ''),
        'roles' => array_values($p['roles'] ?? []),
        'visit_count' => $visitCountsByKey[$key] ?? ($visitCountsByCustomer[$cid] ?? 0),
    ];
}

jsonResponse(true, 'My projects fetched', [
    'projects' => $items,
    'total' => count($items),
], 200);
