<?php
require_once __DIR__ . '/../helpers/auth_middleware.php';
require_once __DIR__ . '/../helpers/attendance_security.php';
require_once __DIR__ . '/../helpers/intermediate_reporting.php';
require_once dirname(__DIR__, 3) . '/include/dashboard_projects.php';

attendanceEndpoint(function () use ($db) {
    date_default_timezone_set('Asia/Kolkata');

    $user = requireAuth($db);
    $uid = (int)$user['user_id'];
    $sys = (string)($user['system_code'] ?? 'AITF_MAIN');

    if (!isQmsSystemCode($sys)) {
        throw new AttendanceRejected('Intermediate reporting is only available for QMS Care users.', 403);
    }

    $input = getJsonInput();
    $customerId = isset($input['customer_id']) && is_numeric($input['customer_id'])
        ? (int)$input['customer_id']
        : 0;
    $serviceId = isset($input['service_id']) && is_numeric($input['service_id'])
        ? (int)$input['service_id']
        : 0;
    $isCustom = !empty($input['is_custom']) || $customerId <= 0;

    $resolvedCustomerId = null;
    $resolvedServiceId = null;
    $serviceName = null;
    $serviceType = null;

    if ($customerId > 0) {
        // Authorize & resolve authoritative client/service details from My Project
        $policyDb = $GLOBALS['aitf_identity_db'] ?? $db;
        $projects = dashboardProjectsForUser($policyDb, $uid);
        $matchedProject = null;
        foreach ($projects as $p) {
            if ((int)$p['customer_id'] !== $customerId) {
                continue;
            }
            if ($serviceId > 0 && (int)$p['service_id'] !== $serviceId) {
                continue;
            }
            $matchedProject = $p;
            break;
        }

        if (!$matchedProject) {
            throw new AttendanceRejected('Selected client project is not assigned to you in My Project.', 403);
        }

        $resolvedCustomerId = (int)$matchedProject['customer_id'];
        $resolvedServiceId = (int)$matchedProject['service_id'];
        $clientName = mb_substr(
            trim((string)($matchedProject['company_name'] ?? '')) ?: ('Client #' . $resolvedCustomerId),
            0,
            255
        );
        $serviceName = isset($matchedProject['service_name']) && trim((string)$matchedProject['service_name']) !== ''
            ? mb_substr(trim((string)$matchedProject['service_name']), 0, 255)
            : null;
        $serviceType = isset($matchedProject['service_type']) && trim((string)$matchedProject['service_type']) !== ''
            ? mb_substr(trim((string)$matchedProject['service_type']), 0, 100)
            : null;
    } else {
        $clientName = trim((string)($input['client_name'] ?? ''));
        if ($clientName === '') {
            throw new AttendanceRejected($isCustom ? 'Please enter the client name.' : 'Please select a client from My Project.');
        }
        $clientName = mb_substr($clientName, 0, 255);
    }

    $location = attendanceLocation($input);

    $date = date('Y-m-d');
    $time = date('H:i:s');

    $db->beginTransaction();
    $stmt = $db->prepare('SELECT id, in_time, out_time FROM aitf_attendance
        WHERE user_id = ? AND system_code = ? AND attendance_date = ? FOR UPDATE');
    $stmt->execute([$uid, $sys, $date]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record || empty($record['in_time'])) {
        throw new AttendanceRejected('Clock in before submitting intermediate reporting.', 409);
    }
    if (!empty($record['out_time'])) {
        throw new AttendanceRejected('You have already clocked out for today.', 409);
    }

    $attendanceId = (int)$record['id'];
    $locCapturedUtc = $location['captured_at']->format('Y-m-d H:i:s');

    $ins = $db->prepare('INSERT INTO aitf_intermediate_reports
        (attendance_id, user_id, system_code, customer_id, service_id, service_name, service_type,
         report_date, reported_at, client_name, latitude, longitude, accuracy_m, address, location_captured_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([
        $attendanceId,
        $uid,
        $sys,
        $resolvedCustomerId,
        $resolvedServiceId,
        $serviceName,
        $serviceType,
        $date,
        $time,
        $clientName,
        $location['latitude'],
        $location['longitude'],
        $location['location_accuracy_m'],
        $location['address'],
        $locCapturedUtc,
    ]);
    $reportId = (int)$db->lastInsertId();
    $db->commit();

    // Sync to separate tenant DB only when identityDatabase returned a distinct PDO instance
    if (isset($GLOBALS['aitf_identity_db']) && $GLOBALS['aitf_identity_db'] instanceof PDO
        && $GLOBALS['aitf_identity_db'] !== $db && $sys !== 'AITF_MAIN') {
        try {
            $tenantDb = $GLOBALS['aitf_identity_db'];
            $tStmt = $tenantDb->prepare('INSERT INTO aitf_intermediate_reports
                (attendance_id, user_id, system_code, customer_id, service_id, service_name, service_type,
                 report_date, reported_at, client_name, latitude, longitude, accuracy_m, address, location_captured_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $tStmt->execute([
                $attendanceId,
                $uid,
                $sys,
                $resolvedCustomerId,
                $resolvedServiceId,
                $serviceName,
                $serviceType,
                $date,
                $time,
                $clientName,
                $location['latitude'],
                $location['longitude'],
                $location['location_accuracy_m'],
                $location['address'],
                $locCapturedUtc,
            ]);
        } catch (Throwable $e) {
            error_log('Tenant intermediate report sync notice: ' . $e->getMessage());
        }
    }

    $reportsByDate = fetchIntermediateReportsByDate($db, $uid, $sys, $date, $date);
    $todayReports = $reportsByDate[$date] ?? [];

    jsonResponse(true, 'Intermediate reporting recorded successfully.', [
        'id' => $reportId,
        'date' => $date,
        'time' => date('h:i A', strtotime($time)),
        'reported_at' => $time,
        'customer_id' => $resolvedCustomerId,
        'service_id' => $resolvedServiceId,
        'service_name' => $serviceName,
        'service_type' => $serviceType,
        'client_name' => $clientName,
        'address' => $location['address'],
        'latitude' => $location['latitude'],
        'longitude' => $location['longitude'],
        'location_accuracy_m' => $location['location_accuracy_m'],
        'total_reports_today' => count($todayReports),
        'intermediate_reports' => $todayReports,
    ], 200);
});
