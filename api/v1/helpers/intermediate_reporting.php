<?php

function isQmsSystemCode(?string $systemCode): bool {
    $upper = strtoupper(trim((string)$systemCode));
    return $upper === 'QMS_CARE' || $upper === '01' || strpos($upper, 'QMS') !== false;
}

function formatIntermediateReportRow(array $row): array {
    $addr = trim((string)($row['address'] ?? ''));
    if ($addr === '' && isset($row['latitude'], $row['longitude']) && $row['latitude'] !== null && $row['longitude'] !== null) {
        $addr = $row['latitude'] . ', ' . $row['longitude'];
    }
    $timeRaw = (string)($row['reported_at'] ?? '');
    return [
        'id' => (int)$row['id'],
        'date' => (string)($row['report_date'] ?? ''),
        'time' => $timeRaw !== '' ? date('h:i A', strtotime($timeRaw)) : '--',
        'reported_at' => $timeRaw,
        'customer_id' => isset($row['customer_id']) && $row['customer_id'] !== null ? (int)$row['customer_id'] : null,
        'service_id' => isset($row['service_id']) && $row['service_id'] !== null ? (int)$row['service_id'] : null,
        'service_name' => isset($row['service_name']) && $row['service_name'] !== '' ? (string)$row['service_name'] : null,
        'service_type' => isset($row['service_type']) && $row['service_type'] !== '' ? (string)$row['service_type'] : null,
        'client_name' => (string)($row['client_name'] ?? ''),
        'address' => $addr !== '' ? $addr : null,
        'latitude' => isset($row['latitude']) && $row['latitude'] !== null ? (float)$row['latitude'] : null,
        'longitude' => isset($row['longitude']) && $row['longitude'] !== null ? (float)$row['longitude'] : null,
    ];
}

function fetchIntermediateReportsByDate(PDO $db, int $userId, string $systemCode, string $startDate, string $endDate): array {
    if (!isQmsSystemCode($systemCode)) {
        return [];
    }
    try {
        $stmt = $db->prepare("
            SELECT id, customer_id, service_id, service_name, service_type,
                   report_date, reported_at, client_name, latitude, longitude, address
            FROM aitf_intermediate_reports
            WHERE user_id = :uid
              AND system_code = :sys
              AND report_date BETWEEN :start AND :end
            ORDER BY report_date ASC, reported_at ASC, id ASC
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':sys' => $systemCode,
            ':start' => $startDate,
            ':end' => $endDate,
        ]);
        $grouped = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $dateKey = (string)$row['report_date'];
            if (!isset($grouped[$dateKey])) {
                $grouped[$dateKey] = [];
            }
            $grouped[$dateKey][] = formatIntermediateReportRow($row);
        }
        return $grouped;
    } catch (PDOException $e) {
        // Allow read endpoints to stay backwards-compatible before migration runs.
        if (in_array((string)$e->getCode(), ['42S02', '42S22'], true)) {
            return [];
        }
        throw $e;
    }
}
