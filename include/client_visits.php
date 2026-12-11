<?php

function fetchClientVisitsGrouped(PDO $db, int $customerId): array {
    $byService = [];
    $customerLevel = [];
    if ($customerId <= 0) {
        return ['by_service' => $byService, 'customer_level' => $customerLevel, 'total' => 0];
    }
    try {
        $stmt = $db->prepare("
            SELECT ir.id, ir.user_id, ir.customer_id, ir.service_id, ir.service_name, ir.service_type,
                   ir.report_date, ir.reported_at, ir.client_name, ir.address, ir.latitude, ir.longitude,
                   u.user_name, u.role
            FROM aitf_intermediate_reports ir
            LEFT JOIN user u ON u.user_id = ir.user_id
            WHERE ir.customer_id = :cid
            ORDER BY ir.report_date DESC, ir.reported_at DESC, ir.id DESC
        ");
        $stmt->execute([':cid' => $customerId]);
        $total = 0;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $addr = trim((string)($row['address'] ?? ''));
            if ($addr === '' && $row['latitude'] !== null && $row['longitude'] !== null) {
                $addr = $row['latitude'] . ', ' . $row['longitude'];
            }
            $item = [
                'id' => (int)$row['id'],
                'date' => !empty($row['report_date']) ? date('d M Y', strtotime($row['report_date'])) : '--',
                'raw_date' => (string)($row['report_date'] ?? ''),
                'time' => !empty($row['reported_at']) ? date('h:i A', strtotime($row['reported_at'])) : '--',
                'visited_by' => trim((string)($row['user_name'] ?? '')) ?: ('User #' . $row['user_id']),
                'visitor_role' => trim((string)($row['role'] ?? '')),
                'service_name' => trim((string)($row['service_name'] ?? '')),
                'service_type' => trim((string)($row['service_type'] ?? '')),
                'address' => $addr,
            ];
            $total++;
            $sid = isset($row['service_id']) && $row['service_id'] !== null ? (int)$row['service_id'] : 0;
            if ($sid > 0) {
                if (!isset($byService[$sid])) {
                    $byService[$sid] = [];
                }
                $byService[$sid][] = $item;
            } else {
                $customerLevel[] = $item;
            }
        }
        return ['by_service' => $byService, 'customer_level' => $customerLevel, 'total' => $total];
    } catch (PDOException $e) {
        if (in_array((string)$e->getCode(), ['42S02', '42S22'], true)) {
            return ['by_service' => [], 'customer_level' => [], 'total' => 0];
        }
        throw $e;
    }
}

function fetchVisitsForProjects(PDO $db, array $projects): array {
    $customerIds = [];
    foreach ($projects as $p) {
        $cid = (int)($p['customer_id'] ?? 0);
        if ($cid > 0) {
            $customerIds[$cid] = $cid;
        }
    }
    if (!$customerIds) {
        return [];
    }
    $result = [];
    try {
        $placeholders = implode(',', array_fill(0, count($customerIds), '?'));
        $stmt = $db->prepare("
            SELECT ir.id, ir.user_id, ir.customer_id, ir.service_id, ir.service_name, ir.service_type,
                   ir.report_date, ir.reported_at, ir.client_name, ir.address, ir.latitude, ir.longitude,
                   u.user_name, u.role
            FROM aitf_intermediate_reports ir
            LEFT JOIN user u ON u.user_id = ir.user_id
            WHERE ir.customer_id IN ($placeholders)
            ORDER BY ir.report_date DESC, ir.reported_at DESC, ir.id DESC
        ");
        $stmt->execute(array_values($customerIds));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cid = (int)$row['customer_id'];
            $sid = isset($row['service_id']) && $row['service_id'] !== null ? (int)$row['service_id'] : 0;
            $addr = trim((string)($row['address'] ?? ''));
            if ($addr === '' && $row['latitude'] !== null && $row['longitude'] !== null) {
                $addr = $row['latitude'] . ', ' . $row['longitude'];
            }
            $key = $cid . ':' . $sid;
            if (!isset($result[$key])) {
                $result[$key] = [];
            }
            $result[$key][] = [
                'id' => (int)$row['id'],
                'date' => !empty($row['report_date']) ? date('d M Y', strtotime($row['report_date'])) : '--',
                'raw_date' => (string)($row['report_date'] ?? ''),
                'time' => !empty($row['reported_at']) ? date('h:i A', strtotime($row['reported_at'])) : '--',
                'visited_by' => trim((string)($row['user_name'] ?? '')) ?: ('User #' . $row['user_id']),
                'visitor_role' => trim((string)($row['role'] ?? '')),
                'service_name' => trim((string)($row['service_name'] ?? '')),
                'service_type' => trim((string)($row['service_type'] ?? '')),
                'address' => $addr,
            ];
        }
    } catch (PDOException $e) {
        if (!in_array((string)$e->getCode(), ['42S02', '42S22'], true)) {
            throw $e;
        }
    }
    return $result;
}

function summarizeProjectRowVisits(array $projectVisitsMap, int $customerId, int $serviceId, ?string $monthYm = null): array {
    if ($monthYm === null || $monthYm === '') {
        $monthYm = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m');
    }

    $allVisits = [];
    $seenIds = [];
    $buckets = [];
    if ($customerId > 0 && $serviceId > 0 && !empty($projectVisitsMap[$customerId . ':' . $serviceId])) {
        $buckets[] = $projectVisitsMap[$customerId . ':' . $serviceId];
    }
    if ($customerId > 0 && !empty($projectVisitsMap[$customerId . ':0'])) {
        $buckets[] = $projectVisitsMap[$customerId . ':0'];
    }

    foreach ($buckets as $bucket) {
        foreach ($bucket as $visit) {
            $vid = (int)($visit['id'] ?? 0);
            if ($vid > 0) {
                if (isset($seenIds[$vid])) {
                    continue;
                }
                $seenIds[$vid] = true;
            }
            $allVisits[] = $visit;
        }
    }

    usort($allVisits, function ($a, $b) {
        $cmp = strcmp((string)($b['raw_date'] ?? ''), (string)($a['raw_date'] ?? ''));
        if ($cmp !== 0) {
            return $cmp;
        }
        return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
    });

    $monthVisits = array_values(array_filter($allVisits, function ($v) use ($monthYm) {
        return substr((string)($v['raw_date'] ?? ''), 0, 7) === $monthYm;
    }));

    return [
        'total_visits' => $allVisits,
        'total_count' => count($allVisits),
        'month_visits' => $monthVisits,
        'month_count' => count($monthVisits),
    ];
}
