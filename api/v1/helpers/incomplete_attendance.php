<?php

function canResolveIncompleteAttendance(?string $role): bool {
    $norm = strtolower(str_replace([' ', '_', '-'], '', trim((string)$role)));
    return in_array($norm, [
        'mainadmin',
        'topmgmt',
        'topmanagement',
        'director',
        'mgmt',
        'finance',
        'admin',
    ], true);
}

function attendanceStatusLabel(string $status): string {
    $st = strtolower(trim($status));
    if ($st === 'late') return 'Late Login';
    if ($st === 'halfday') return 'Half Day';
    if ($st === 'absent') return 'Absent';
    if ($st === 'leave') return 'Leave';
    if ($st === 'holiday') return 'Holiday';
    if ($st === 'incomplete') return 'Incomplete Day';
    return 'Present';
}

function ensureIncompleteAttendanceColumns(PDO $db): void {
    static $done = [];
    $key = spl_object_hash($db);
    if (isset($done[$key])) return;
    try {
        $cols = $db->query('SHOW COLUMNS FROM aitf_attendance')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('is_manual_override', $cols, true)) {
            $db->exec("ALTER TABLE aitf_attendance MODIFY COLUMN status varchar(50) NOT NULL DEFAULT 'present'");
            $db->exec("ALTER TABLE aitf_attendance ADD COLUMN is_manual_override tinyint(1) NOT NULL DEFAULT 0 AFTER remarks");
        }
        $missing = [
            'override_reason' => "ADD COLUMN override_reason varchar(255) DEFAULT NULL AFTER is_manual_override",
            'override_by_user_id' => "ADD COLUMN override_by_user_id int(11) DEFAULT NULL AFTER override_reason",
            'override_by_name' => "ADD COLUMN override_by_name varchar(150) DEFAULT NULL AFTER override_by_user_id",
            'override_by_role' => "ADD COLUMN override_by_role varchar(100) DEFAULT NULL AFTER override_by_name",
            'override_at' => "ADD COLUMN override_at datetime DEFAULT NULL AFTER override_by_role",
        ];
        foreach ($missing as $col => $ddl) {
            if (!in_array($col, $cols, true)) {
                $db->exec("ALTER TABLE aitf_attendance $ddl");
            }
        }
    } catch (Throwable $e) {
        error_log('Incomplete attendance schema check notice: ' . $e->getMessage());
    }
    $done[$key] = true;
}

function formatAttendanceCalendarRecord(array $r, string $todayDate, string $targetUserName): array {
    $dateKey = (string)$r['attendance_date'];
    $inRaw = trim((string)($r['in_time'] ?? ''));
    $outRaw = trim((string)($r['out_time'] ?? ''));
    $isOverride = !empty($r['is_manual_override']);
    $overrideReason = trim((string)($r['override_reason'] ?? ''));

    $isUnresolvedIncomplete = ($dateKey < $todayDate && $inRaw !== '' && $outRaw === '' && !$isOverride);
    $st = $isUnresolvedIncomplete ? 'incomplete' : strtolower(trim((string)($r['status'] ?? 'present')));
    $lbl = attendanceStatusLabel($st);

    $withManagementApproval = ($isOverride && $overrideReason === 'no_punch_out');
    $incompleteNote = $isUnresolvedIncomplete
        ? 'Incomplete day (due to no punch out of the day)'
        : null;
    $resolutionMessage = $withManagementApproval
        ? ('No punch out by user ' . $targetUserName . ' marked as ' . $lbl . ' for this day')
        : null;

    $inAddr = trim((string)($r['in_address'] ?? ''));
    if ($inAddr === '' && !empty($r['in_latitude']) && !empty($r['in_longitude'])) {
        $inAddr = $r['in_latitude'] . ', ' . $r['in_longitude'];
    }
    $outAddr = trim((string)($r['out_address'] ?? ''));
    if ($outAddr === '' && !empty($r['out_latitude']) && !empty($r['out_longitude'])) {
        $outAddr = $r['out_latitude'] . ', ' . $r['out_longitude'];
    }

    return [
        'date' => $dateKey,
        'status' => $st,
        'label' => $lbl,
        'in_time' => $inRaw !== '' ? date('h:i A', strtotime($inRaw)) : '--',
        'out_time' => $outRaw !== '' ? date('h:i A', strtotime($outRaw)) : '--',
        'working_hours' => (float)($r['total_working_hours'] ?? 0),
        'note' => (string)($r['remarks'] ?? ''),
        'punch_in_selfie_url' => (string)($r['punch_in_selfie_url'] ?? ''),
        'punch_out_selfie_url' => (string)($r['punch_out_selfie_url'] ?? ''),
        'in_address' => $inAddr !== '' ? $inAddr : null,
        'clock_in_location' => $inAddr !== '' ? $inAddr : null,
        'in_latitude' => isset($r['in_latitude']) && $r['in_latitude'] !== null ? (float)$r['in_latitude'] : null,
        'in_longitude' => isset($r['in_longitude']) && $r['in_longitude'] !== null ? (float)$r['in_longitude'] : null,
        'out_address' => $outAddr !== '' ? $outAddr : null,
        'clock_out_location' => $outAddr !== '' ? $outAddr : null,
        'out_latitude' => isset($r['out_latitude']) && $r['out_latitude'] !== null ? (float)$r['out_latitude'] : null,
        'out_longitude' => isset($r['out_longitude']) && $r['out_longitude'] !== null ? (float)$r['out_longitude'] : null,
        'is_incomplete' => $isUnresolvedIncomplete,
        'incomplete_note' => $incompleteNote,
        'with_management_approval' => $withManagementApproval,
        'management_approval_label' => $withManagementApproval ? 'with management approval' : null,
        'resolution_message' => $resolutionMessage,
        'resolved_by_name' => $withManagementApproval ? ($r['override_by_name'] ?? null) : null,
        'resolved_by_role' => $withManagementApproval ? ($r['override_by_role'] ?? null) : null,
        'resolved_at' => $withManagementApproval && !empty($r['override_at'])
            ? date('d M Y, h:i A', strtotime($r['override_at']))
            : null,
    ];
}

function toWebAttendanceRecord(array $formatted, array $intermediateReports = []): array {
    return [
        'status' => $formatted['status'],
        'label' => $formatted['label'],
        'inTime' => $formatted['in_time'],
        'outTime' => $formatted['out_time'],
        'workingHours' => $formatted['working_hours'] ?: null,
        'inAddress' => $formatted['in_address'],
        'outAddress' => $formatted['out_address'],
        'note' => $formatted['note'],
        'selfieUrl' => $formatted['punch_in_selfie_url'],
        'outSelfieUrl' => $formatted['punch_out_selfie_url'],
        'isIncomplete' => (bool)$formatted['is_incomplete'],
        'incompleteNote' => $formatted['incomplete_note'],
        'withManagementApproval' => (bool)$formatted['with_management_approval'],
        'managementApprovalLabel' => $formatted['management_approval_label'],
        'resolutionMessage' => $formatted['resolution_message'],
        'resolvedByName' => $formatted['resolved_by_name'],
        'resolvedByRole' => $formatted['resolved_by_role'],
        'resolvedAt' => $formatted['resolved_at'],
        'intermediateReports' => $intermediateReports,
    ];
}

class IncompleteResolutionException extends RuntimeException {
    public int $statusCode;
    public function __construct(string $message, int $statusCode = 422) {
        parent::__construct($message);
        $this->statusCode = $statusCode;
    }
}

function resolveIncompleteAttendanceDay(
    PDO $db,
    array $actorUser,
    int $targetUserId,
    string $dateStr,
    string $newStatus,
    ?string $systemCode = null
): array {
    date_default_timezone_set('Asia/Kolkata');
    ensureIncompleteAttendanceColumns($db);

    if (!canResolveIncompleteAttendance($actorUser['role'] ?? '')) {
        throw new IncompleteResolutionException('Only Top Management or Finance can update incomplete attendance days.', 403);
    }
    if ($targetUserId <= 0) {
        throw new IncompleteResolutionException('Invalid employee ID.', 422);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        throw new IncompleteResolutionException('Invalid date format (YYYY-MM-DD required).', 422);
    }
    $todayDate = date('Y-m-d');
    if ($dateStr >= $todayDate) {
        throw new IncompleteResolutionException('Only past incomplete days can be updated.', 422);
    }

    $normalizedStatus = strtolower(trim($newStatus));
    $statusAliases = [
        'half_day' => 'halfday',
        'half day' => 'halfday',
        'halfday' => 'halfday',
        'absent' => 'absent',
        'present' => 'present',
        'leave' => 'leave',
    ];
    if (!isset($statusAliases[$normalizedStatus])) {
        throw new IncompleteResolutionException('Select a valid status (Half Day, Absent, Present, or Leave).', 422);
    }
    $finalStatus = $statusAliases[$normalizedStatus];
    $finalLabel = attendanceStatusLabel($finalStatus);

    $identityDb = $GLOBALS['aitf_identity_db'] ?? $db;
    $uStmt = $identityDb->prepare('SELECT user_name FROM user WHERE user_id = ? LIMIT 1');
    $uStmt->execute([$targetUserId]);
    $targetUserName = trim((string)($uStmt->fetchColumn() ?: ''));
    if ($targetUserName === '') {
        $targetUserName = 'User #' . $targetUserId;
    }

    $db->beginTransaction();
    try {
        if ($systemCode !== null && $systemCode !== '') {
            $sel = $db->prepare('SELECT * FROM aitf_attendance WHERE user_id = ? AND system_code = ? AND attendance_date = ? FOR UPDATE');
            $sel->execute([$targetUserId, $systemCode, $dateStr]);
        } else {
            $sel = $db->prepare('SELECT * FROM aitf_attendance WHERE user_id = ? AND attendance_date = ? FOR UPDATE');
            $sel->execute([$targetUserId, $dateStr]);
        }
        $row = $sel->fetch(PDO::FETCH_ASSOC);

        if (!$row || empty($row['in_time'])) {
            throw new IncompleteResolutionException('No punch-in record exists for this date.', 409);
        }
        if (!empty($row['out_time'])) {
            throw new IncompleteResolutionException('This day already has a punch-out recorded.', 409);
        }

        $resolutionMsg = 'No punch out by user ' . $targetUserName . ' marked as ' . $finalLabel . ' for this day';
        $actorId = (int)($actorUser['user_id'] ?? 0);
        $actorName = trim((string)($actorUser['user_name'] ?? 'Management'));
        $actorRole = trim((string)($actorUser['role'] ?? ''));

        $upd = $db->prepare("
            UPDATE aitf_attendance
            SET status = ?,
                remarks = ?,
                is_manual_override = 1,
                override_reason = 'no_punch_out',
                override_by_user_id = ?,
                override_by_name = ?,
                override_by_role = ?,
                override_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([
            $finalStatus,
            $resolutionMsg,
            $actorId,
            $actorName,
            $actorRole,
            $row['id'],
        ]);
        $db->commit();

        $refetch = $db->prepare('SELECT * FROM aitf_attendance WHERE id = ?');
        $refetch->execute([$row['id']]);
        $updatedRow = $refetch->fetch(PDO::FETCH_ASSOC);
        return formatAttendanceCalendarRecord($updatedRow ?: $row, $todayDate, $targetUserName);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
