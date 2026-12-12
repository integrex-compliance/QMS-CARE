<?php
// Payroll, Employee Info, Incentives, Allowances, and Daily Salary Calculation Engine.

function payroll_is_authorized_role($role): bool {
    $norm = strtolower(str_replace([' ', '_', '-'], '', (string)$role));
    return in_array($norm, ['mainadmin', 'finance', 'topmgmt', 'topmanagement', 'director'], true)
        || (class_exists('Utitlity') && (Utitlity::checkForMainAdmin() || Utitlity::checkForUserFinance()));
}

function payroll_ensure_schema(PDO $db): void {
    static $ready = [];
    $key = spl_object_hash($db);
    if (isset($ready[$key])) {
        return;
    }

    $isMysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $autoInc = $isMysql ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $docIndex = $isMysql ? ', INDEX idx_emp_doc_user (user_id)' : '';

    $db->exec("CREATE TABLE IF NOT EXISTS aitf_employee_payroll_info (
        user_id INT NOT NULL PRIMARY KEY,
        full_name VARCHAR(150) NULL,
        employee_code VARCHAR(64) NULL,
        designation VARCHAR(150) NULL,
        department VARCHAR(150) NULL,
        joining_date DATE NULL,
        monthly_basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        payment_mode VARCHAR(50) NULL,
        mobile_no VARCHAR(50) NULL,
        alternate_contact VARCHAR(50) NULL,
        email_addresses VARCHAR(255) NULL,
        current_street VARCHAR(255) NULL,
        current_city VARCHAR(100) NULL,
        current_state VARCHAR(100) NULL,
        current_pincode VARCHAR(20) NULL,
        current_country VARCHAR(100) NULL,
        same_as_current_address TINYINT(1) NOT NULL DEFAULT 0,
        permanent_street VARCHAR(255) NULL,
        permanent_city VARCHAR(100) NULL,
        permanent_state VARCHAR(100) NULL,
        permanent_pincode VARCHAR(20) NULL,
        permanent_country VARCHAR(100) NULL,
        date_of_birth DATE NULL,
        pan_no VARCHAR(32) NULL,
        uan_pf_no VARCHAR(64) NULL,
        emergency_contact VARCHAR(255) NULL,
        blood_group VARCHAR(20) NULL,
        medical_conditions TEXT NULL,
        bank_account_holder VARCHAR(150) NULL,
        bank_name VARCHAR(150) NULL,
        bank_account_no VARCHAR(64) NULL,
        bank_ifsc VARCHAR(32) NULL,
        bank_account_type VARCHAR(50) NULL,
        updated_by INT NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL
    )" . $engine);

    // Ensure new columns exist on already-created tables (MySQL & SQLite)
    $extraColumns = [
        'full_name' => 'VARCHAR(150) NULL',
        'mobile_no' => 'VARCHAR(50) NULL',
        'alternate_contact' => 'VARCHAR(50) NULL',
        'email_addresses' => 'VARCHAR(255) NULL',
        'current_street' => 'VARCHAR(255) NULL',
        'current_city' => 'VARCHAR(100) NULL',
        'current_state' => 'VARCHAR(100) NULL',
        'current_pincode' => 'VARCHAR(20) NULL',
        'current_country' => 'VARCHAR(100) NULL',
        'same_as_current_address' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'permanent_street' => 'VARCHAR(255) NULL',
        'permanent_city' => 'VARCHAR(100) NULL',
        'permanent_state' => 'VARCHAR(100) NULL',
        'permanent_pincode' => 'VARCHAR(20) NULL',
        'permanent_country' => 'VARCHAR(100) NULL',
        'date_of_birth' => 'DATE NULL',
        'uan_pf_no' => 'VARCHAR(64) NULL',
        'emergency_contact' => 'VARCHAR(255) NULL',
        'blood_group' => 'VARCHAR(20) NULL',
        'medical_conditions' => 'TEXT NULL',
        'bank_account_holder' => 'VARCHAR(150) NULL',
        'bank_account_type' => 'VARCHAR(50) NULL',
    ];
    $existingCols = [];
    if ($isMysql) {
        foreach ($db->query('SHOW COLUMNS FROM aitf_employee_payroll_info') as $colRow) {
            $existingCols[strtolower((string)$colRow['Field'])] = true;
        }
    } else {
        foreach ($db->query('PRAGMA table_info(aitf_employee_payroll_info)') as $colRow) {
            $existingCols[strtolower((string)$colRow['name'])] = true;
        }
    }
    foreach ($extraColumns as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $db->exec("ALTER TABLE aitf_employee_payroll_info ADD COLUMN {$colName} {$colDef}");
        }
    }

    $db->exec("CREATE TABLE IF NOT EXISTS aitf_employee_documents (
        id {$autoInc},
        user_id INT NOT NULL,
        document_type VARCHAR(50) NOT NULL,
        custom_name VARCHAR(150) NULL,
        document_label VARCHAR(180) NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        stored_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_ext VARCHAR(20) NOT NULL,
        mime_type VARCHAR(120) NULL,
        file_size INT NOT NULL DEFAULT 0,
        uploaded_by INT NOT NULL DEFAULT 0,
        uploaded_at DATETIME NOT NULL{$docIndex}
    )" . $engine);

    $db->exec("CREATE TABLE IF NOT EXISTS aitf_employee_payroll_components (
        id {$autoInc},
        user_id INT NOT NULL,
        payroll_month CHAR(7) NOT NULL,
        component_type VARCHAR(20) NOT NULL,
        title VARCHAR(255) NOT NULL,
        multi_factor DECIMAL(10,2) NOT NULL DEFAULT 1.00,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        sort_order INT NOT NULL DEFAULT 0,
        created_by INT NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL
    )" . $engine);

    $db->exec("CREATE TABLE IF NOT EXISTS aitf_attendance_payroll_overrides (
        user_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        override_status VARCHAR(20) NOT NULL,
        note VARCHAR(255) NULL,
        resolved_by INT NOT NULL,
        resolved_at DATETIME NOT NULL,
        PRIMARY KEY (user_id, attendance_date)
    )" . $engine);

    $ready[$key] = true;
}

function payroll_get_employee_info(PDO $db, int $userId, array $userRow = []): array {
    payroll_ensure_schema($db);
    $stmt = $db->prepare('SELECT * FROM aitf_employee_payroll_info WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'user_id' => $userId,
        'full_name' => (string)($row['full_name'] ?? ($userRow['user_name'] ?? '')),
        'employee_code' => (string)($row['employee_code'] ?? ($userRow['e_id'] ?? '')),
        'designation' => (string)($row['designation'] ?? ($userRow['designation_assigned'] ?? '')),
        'department' => (string)($row['department'] ?? ''),
        'joining_date' => (string)($row['joining_date'] ?? ''),
        'monthly_basic_salary' => isset($row['monthly_basic_salary']) ? (float)$row['monthly_basic_salary'] : 0.0,
        'payment_mode' => (string)($row['payment_mode'] ?? 'Bank Transfer'),
        'mobile_no' => (string)($row['mobile_no'] ?? ($userRow['contact_no'] ?? '')),
        'alternate_contact' => (string)($row['alternate_contact'] ?? ''),
        'email_addresses' => (string)($row['email_addresses'] ?? ($userRow['email_id'] ?? '')),
        'current_street' => (string)($row['current_street'] ?? ''),
        'current_city' => (string)($row['current_city'] ?? ''),
        'current_state' => (string)($row['current_state'] ?? ''),
        'current_pincode' => (string)($row['current_pincode'] ?? ''),
        'current_country' => (string)($row['current_country'] ?? ''),
        'same_as_current_address' => !empty($row['same_as_current_address']) ? 1 : 0,
        'permanent_street' => (string)($row['permanent_street'] ?? ''),
        'permanent_city' => (string)($row['permanent_city'] ?? ''),
        'permanent_state' => (string)($row['permanent_state'] ?? ''),
        'permanent_pincode' => (string)($row['permanent_pincode'] ?? ''),
        'permanent_country' => (string)($row['permanent_country'] ?? ''),
        'date_of_birth' => (string)($row['date_of_birth'] ?? ''),
        'pan_no' => (string)($row['pan_no'] ?? ''),
        'uan_pf_no' => (string)($row['uan_pf_no'] ?? ''),
        'emergency_contact' => (string)($row['emergency_contact'] ?? ''),
        'blood_group' => (string)($row['blood_group'] ?? ''),
        'medical_conditions' => (string)($row['medical_conditions'] ?? ''),
        'bank_account_holder' => (string)($row['bank_account_holder'] ?? ''),
        'bank_name' => (string)($row['bank_name'] ?? ''),
        'bank_account_no' => (string)($row['bank_account_no'] ?? ''),
        'bank_ifsc' => (string)($row['bank_ifsc'] ?? ''),
        'bank_account_type' => (string)($row['bank_account_type'] ?? ''),
        'updated_at' => (string)($row['updated_at'] ?? ''),
    ];
}

function payroll_save_employee_info(PDO $db, int $userId, array $input, int $actorId): array {
    payroll_ensure_schema($db);

    $existingStmt = $db->prepare('SELECT * FROM aitf_employee_payroll_info WHERE user_id = ? LIMIT 1');
    $existingStmt->execute([$userId]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

    $strSpec = [
        'full_name' => [150, null],
        'employee_code' => [64, null],
        'designation' => [150, null],
        'department' => [150, null],
        'payment_mode' => [50, null],
        'mobile_no' => [50, null],
        'alternate_contact' => [50, null],
        'email_addresses' => [255, null],
        'current_street' => [255, null],
        'current_city' => [100, null],
        'current_state' => [100, null],
        'current_pincode' => [20, null],
        'current_country' => [100, null],
        'permanent_street' => [255, null],
        'permanent_city' => [100, null],
        'permanent_state' => [100, null],
        'permanent_pincode' => [20, null],
        'permanent_country' => [100, null],
        'pan_no' => [32, 'upper'],
        'uan_pf_no' => [64, null],
        'emergency_contact' => [255, null],
        'blood_group' => [20, null],
        'medical_conditions' => [1000, null],
        'bank_account_holder' => [150, null],
        'bank_name' => [150, null],
        'bank_account_no' => [64, null],
        'bank_ifsc' => [32, 'upper'],
        'bank_account_type' => [50, null],
    ];

    $fields = [];
    foreach ($strSpec as $col => [$maxLen, $transform]) {
        if (array_key_exists($col, $input)) {
            $val = mb_substr(trim((string)$input[$col]), 0, $maxLen);
            if ($transform === 'upper') {
                $val = strtoupper($val);
            }
            $fields[$col] = $val;
        } elseif ($existing) {
            $fields[$col] = $existing[$col];
        } else {
            $fields[$col] = ($col === 'payment_mode') ? 'Bank Transfer' : null;
        }
    }

    if (array_key_exists('monthly_basic_salary', $input)) {
        $fields['monthly_basic_salary'] = round(max(0.0, (float)$input['monthly_basic_salary']), 2);
    } elseif ($existing) {
        $fields['monthly_basic_salary'] = round(max(0.0, (float)$existing['monthly_basic_salary']), 2);
    } else {
        $fields['monthly_basic_salary'] = 0.0;
    }

    foreach (['joining_date' => 'joining date', 'date_of_birth' => 'date of birth'] as $dateCol => $dateLabel) {
        if (array_key_exists($dateCol, $input)) {
            $dVal = trim((string)$input[$dateCol]);
            if ($dVal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dVal)) {
                throw new InvalidArgumentException("Invalid {$dateLabel} format (YYYY-MM-DD).");
            }
            $fields[$dateCol] = $dVal !== '' ? $dVal : null;
        } elseif ($existing) {
            $fields[$dateCol] = $existing[$dateCol];
        } else {
            $fields[$dateCol] = null;
        }
    }

    if (array_key_exists('same_as_current_address', $input)) {
        $rawFlag = strtolower(trim((string)$input['same_as_current_address']));
        $fields['same_as_current_address'] = in_array($rawFlag, ['1', 'true', 'on', 'yes'], true) ? 1 : 0;
    } elseif ($existing) {
        $fields['same_as_current_address'] = !empty($existing['same_as_current_address']) ? 1 : 0;
    } else {
        $fields['same_as_current_address'] = 0;
    }

    if ($fields['same_as_current_address'] === 1) {
        $fields['permanent_street'] = $fields['current_street'];
        $fields['permanent_city'] = $fields['current_city'];
        $fields['permanent_state'] = $fields['current_state'];
        $fields['permanent_pincode'] = $fields['current_pincode'];
        $fields['permanent_country'] = $fields['current_country'];
    }

    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
    $cols = array_keys($fields);

    if ($existing) {
        $setSql = implode(', ', array_map(fn($c) => "{$c} = ?", $cols));
        $stmt = $db->prepare("UPDATE aitf_employee_payroll_info SET {$setSql}, updated_by = ?, updated_at = ? WHERE user_id = ?");
        $params = array_values($fields);
        $params[] = $actorId;
        $params[] = $now;
        $params[] = $userId;
        $stmt->execute($params);
    } else {
        $colSql = implode(', ', $cols);
        $phSql = implode(', ', array_fill(0, count($cols), '?'));
        $stmt = $db->prepare("INSERT INTO aitf_employee_payroll_info (user_id, {$colSql}, updated_by, updated_at) VALUES (?, {$phSql}, ?, ?)");
        $params = array_merge([$userId], array_values($fields), [$actorId, $now]);
        $stmt->execute($params);
    }

    return payroll_get_employee_info($db, $userId);
}

function payroll_document_types(): array {
    return [
        'aadhaar_card' => 'Aadhaar Card',
        'pan_card' => 'PAN Card',
        'bank_account' => 'Bank Account',
        'basic_document' => 'Basic Document',
        'other' => 'Other',
    ];
}

function payroll_resolve_document_label(string $docType, string $customName = ''): array {
    $types = payroll_document_types();
    $cleanType = strtolower(trim($docType));
    if (!isset($types[$cleanType])) {
        throw new InvalidArgumentException('Invalid document type selected.');
    }
    $cleanCustom = mb_substr(trim($customName), 0, 150);
    if ($cleanType === 'other') {
        if ($cleanCustom === '') {
            throw new InvalidArgumentException('Please enter a document name for "Other" document type.');
        }
        return ['type' => $cleanType, 'custom_name' => $cleanCustom, 'label' => $cleanCustom];
    }
    return ['type' => $cleanType, 'custom_name' => '', 'label' => $types[$cleanType]];
}

function payroll_get_documents(PDO $db, int $userId): array {
    payroll_ensure_schema($db);
    $stmt = $db->prepare('SELECT id, user_id, document_type, custom_name, document_label, original_name, stored_name, file_path, file_ext, mime_type, file_size, uploaded_by, uploaded_at
        FROM aitf_employee_documents
        WHERE user_id = ?
        ORDER BY id DESC');
    $stmt->execute([$userId]);
    $rows = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $rows[] = [
            'id' => (int)$r['id'],
            'user_id' => (int)$r['user_id'],
            'document_type' => (string)$r['document_type'],
            'custom_name' => (string)($r['custom_name'] ?? ''),
            'document_label' => (string)$r['document_label'],
            'original_name' => (string)$r['original_name'],
            'stored_name' => (string)$r['stored_name'],
            'file_path' => (string)$r['file_path'],
            'file_ext' => (string)$r['file_ext'],
            'mime_type' => (string)($r['mime_type'] ?? ''),
            'file_size' => (int)$r['file_size'],
            'uploaded_by' => (int)$r['uploaded_by'],
            'uploaded_at' => (string)$r['uploaded_at'],
        ];
    }
    return $rows;
}

function payroll_get_document_by_id(PDO $db, int $userId, int $docId): ?array {
    payroll_ensure_schema($db);
    $stmt = $db->prepare('SELECT * FROM aitf_employee_documents WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$docId, $userId]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function payroll_save_document_record(PDO $db, int $userId, array $docData, int $actorId): array {
    payroll_ensure_schema($db);
    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
    $stmt = $db->prepare('INSERT INTO aitf_employee_documents
        (user_id, document_type, custom_name, document_label, original_name, stored_name, file_path, file_ext, mime_type, file_size, uploaded_by, uploaded_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $userId,
        $docData['document_type'],
        $docData['custom_name'] !== '' ? $docData['custom_name'] : null,
        $docData['document_label'],
        $docData['original_name'],
        $docData['stored_name'],
        $docData['file_path'],
        $docData['file_ext'],
        $docData['mime_type'],
        (int)$docData['file_size'],
        $actorId,
        $now,
    ]);
    $newId = (int)$db->lastInsertId();
    return payroll_get_document_by_id($db, $userId, $newId) ?: [];
}

function payroll_upload_employee_document(PDO $db, int $userId, string $docType, string $customName, array $file, int $actorId, ?string $projectRoot = null): array {
    $resolved = payroll_resolve_document_label($docType, $customName);

    if (empty($file) || !isset($file['error'])) {
        throw new InvalidArgumentException('Please select a file to attach.');
    }
    if ((int)$file['error'] === UPLOAD_ERR_INI_SIZE || (int)$file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException('File exceeds maximum allowed upload size.');
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        throw new InvalidArgumentException('File upload failed. Please try again.');
    }

    $maxBytes = 15 * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        throw new InvalidArgumentException('Uploaded file is empty.');
    }
    if ($size > $maxBytes) {
        throw new InvalidArgumentException('File size must not exceed 15 MB.');
    }

    $origName = basename((string)($file['name'] ?? 'document'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt'];
    if ($ext === '' || !in_array($ext, $allowedExts, true)) {
        throw new InvalidArgumentException('Allowed file types: PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, XLSX, TXT.');
    }

    $mimeType = (string)($file['type'] ?? 'application/octet-stream');
    if (function_exists('finfo_open') && is_file($file['tmp_name'])) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if ($detected) {
                $mimeType = $detected;
            }
        }
    }

    $root = $projectRoot ? rtrim($projectRoot, "/\\") : dirname(__DIR__);
    $relDir = 'uploads/employee_docs/' . $userId . '/';
    $absDir = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'employee_docs' . DIRECTORY_SEPARATOR . $userId . DIRECTORY_SEPARATOR;
    if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
        throw new RuntimeException('Unable to create document upload directory.');
    }

    // Protect upload directory from direct web execution/listing
    $htaccessPath = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'employee_docs' . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccessPath)) {
        @file_put_contents($htaccessPath, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
    }

    $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    if ($safeBase === '' || $safeBase === null) {
        $safeBase = 'document';
    }
    $safeBase = substr($safeBase, 0, 80);
    $storedName = time() . '_' . substr(md5(uniqid('', true)), 0, 8) . '_' . $safeBase . '.' . $ext;
    $absTarget = $absDir . $storedName;

    $moved = is_uploaded_file($file['tmp_name'])
        ? move_uploaded_file($file['tmp_name'], $absTarget)
        : (defined('PHPUNIT_TEST_ALLOW_LOCAL_FILE_MOVE') && copy($file['tmp_name'], $absTarget));
    if (!$moved) {
        throw new RuntimeException('Could not save uploaded document to disk.');
    }

    return payroll_save_document_record($db, $userId, [
        'document_type' => $resolved['type'],
        'custom_name' => $resolved['custom_name'],
        'document_label' => $resolved['label'],
        'original_name' => mb_substr($origName, 0, 255),
        'stored_name' => $storedName,
        'file_path' => $relDir . $storedName,
        'file_ext' => $ext,
        'mime_type' => mb_substr($mimeType, 0, 120),
        'file_size' => $size,
    ], $actorId);
}

function payroll_delete_document(PDO $db, int $userId, int $docId, ?string $projectRoot = null): bool {
    payroll_ensure_schema($db);
    $row = payroll_get_document_by_id($db, $userId, $docId);
    if (!$row) {
        return false;
    }
    $del = $db->prepare('DELETE FROM aitf_employee_documents WHERE id = ? AND user_id = ?');
    $del->execute([$docId, $userId]);

    $relPath = (string)($row['file_path'] ?? '');
    if (strpos($relPath, 'uploads/employee_docs/' . $userId . '/') === 0) {
        $root = $projectRoot ? rtrim($projectRoot, "/\\") : dirname(__DIR__);
        $absPath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (is_file($absPath)) {
            @unlink($absPath);
        }
    }
    return true;
}

function payroll_get_components(PDO $db, int $userId, string $monthYm): array {
    payroll_ensure_schema($db);
    $stmt = $db->prepare('SELECT id, component_type, title, multi_factor, amount, total_amount, sort_order
        FROM aitf_employee_payroll_components
        WHERE user_id = ? AND payroll_month = ?
        ORDER BY component_type ASC, sort_order ASC, id ASC');
    $stmt->execute([$userId, $monthYm]);

    $incentives = [];
    $allowances = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $item = [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'multi_factor' => (float)$row['multi_factor'],
            'amount' => (float)$row['amount'],
            'total_amount' => round((float)$row['multi_factor'] * (float)$row['amount'], 2),
        ];
        if ($row['component_type'] === 'allowance') {
            $allowances[] = $item;
        } else {
            $incentives[] = $item;
        }
    }

    return [
        'incentives' => $incentives,
        'allowances' => $allowances,
        'total_incentives' => round(array_sum(array_column($incentives, 'total_amount')), 2),
        'total_allowances' => round(array_sum(array_column($allowances, 'total_amount')), 2),
    ];
}

function payroll_save_components(PDO $db, int $userId, string $monthYm, array $incentives, array $allowances, int $actorId): array {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthYm)) {
        throw new InvalidArgumentException('Invalid payroll month (YYYY-MM).');
    }
    payroll_ensure_schema($db);

    $normalizeRows = function (array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $title = mb_substr(trim((string)($r['title'] ?? '')), 0, 255);
            $factor = (float)($r['multi_factor'] ?? 0);
            $amount = (float)($r['amount'] ?? 0);
            if ($title === '' && $amount == 0.0) {
                continue;
            }
            if ($title === '') {
                throw new InvalidArgumentException('Please enter a title/type for every incentive and allowance row.');
            }
            if ($factor < 0 || $amount < 0) {
                throw new InvalidArgumentException('Multi factor and amount cannot be negative.');
            }
            $out[] = [
                'title' => $title,
                'multi_factor' => round($factor, 2),
                'amount' => round($amount, 2),
                'total_amount' => round($factor * $amount, 2),
            ];
        }
        return $out;
    };

    $cleanIncentives = $normalizeRows($incentives);
    $cleanAllowances = $normalizeRows($allowances);
    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');

    $db->beginTransaction();
    try {
        $del = $db->prepare('DELETE FROM aitf_employee_payroll_components WHERE user_id = ? AND payroll_month = ?');
        $del->execute([$userId, $monthYm]);

        $ins = $db->prepare('INSERT INTO aitf_employee_payroll_components
            (user_id, payroll_month, component_type, title, multi_factor, amount, total_amount, sort_order, created_by, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

        foreach (['incentive' => $cleanIncentives, 'allowance' => $cleanAllowances] as $type => $list) {
            foreach ($list as $idx => $item) {
                $ins->execute([
                    $userId,
                    $monthYm,
                    $type,
                    $item['title'],
                    $item['multi_factor'],
                    $item['amount'],
                    $item['total_amount'],
                    $idx + 1,
                    $actorId,
                    $now,
                ]);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    return payroll_get_components($db, $userId, $monthYm);
}

function payroll_save_attendance_override(PDO $db, int $userId, string $dateStr, string $status, string $note, int $actorId): void {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        throw new InvalidArgumentException('Invalid attendance date.');
    }
    $cleanStatus = strtolower(trim($status));
    if (!in_array($cleanStatus, ['present', 'absent', 'clear'], true)) {
        throw new InvalidArgumentException('Status must be present, absent, or clear.');
    }
    payroll_ensure_schema($db);

    if ($cleanStatus === 'clear') {
        $del = $db->prepare('DELETE FROM aitf_attendance_payroll_overrides WHERE user_id = ? AND attendance_date = ?');
        $del->execute([$userId, $dateStr]);
        return;
    }

    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
    $cleanNote = mb_substr(trim($note), 0, 255);

    $exists = $db->prepare('SELECT 1 FROM aitf_attendance_payroll_overrides WHERE user_id = ? AND attendance_date = ?');
    $exists->execute([$userId, $dateStr]);
    if ($exists->fetchColumn()) {
        $upd = $db->prepare('UPDATE aitf_attendance_payroll_overrides
            SET override_status = ?, note = ?, resolved_by = ?, resolved_at = ?
            WHERE user_id = ? AND attendance_date = ?');
        $upd->execute([$cleanStatus, $cleanNote, $actorId, $now, $userId, $dateStr]);
    } else {
        $ins = $db->prepare('INSERT INTO aitf_attendance_payroll_overrides
            (user_id, attendance_date, override_status, note, resolved_by, resolved_at)
            VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$userId, $dateStr, $cleanStatus, $cleanNote, $actorId, $now]);
    }
}

function payroll_normalize_time_str(?string $rawTime): string {
    $t = trim((string)$rawTime);
    if ($t === '') {
        return '';
    }
    if (preg_match('/^\d{2}:\d{2}$/', $t)) {
        return $t . ':00';
    }
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) {
        return $t;
    }
    $ts = strtotime($t);
    return $ts !== false ? date('H:i:s', $ts) : '';
}

function payroll_classify_late_time(string $inTime): array {
    // Late-mark monitoring starts after 9:45 AM:
    // <= 09:45:59 : On time (0 penalty)
    // 09:46:00 - 10:00:00 : Rs 200 (after 4 late arrivals in 9:45-10:30)
    // 10:00:01 - 10:30:00 : Rs 300 (after 4 late arrivals in 9:45-10:30)
    // 10:30:01 - 11:00:00 : Rs 500 (always imposed even on single day)
    // > 11:00:00 : Half-day marking (always imposed even on single day)
    if ($inTime === '' || $inTime < '09:46:00') {
        return ['tier' => 'on_time', 'grace_eligible' => false, 'applicable_penalty' => 0.0, 'is_halfday' => false];
    }
    if ($inTime <= '10:00:00') {
        return ['tier' => 'late_200', 'grace_eligible' => true, 'applicable_penalty' => 200.0, 'is_halfday' => false];
    }
    if ($inTime <= '10:30:00') {
        return ['tier' => 'late_300', 'grace_eligible' => true, 'applicable_penalty' => 300.0, 'is_halfday' => false];
    }
    if ($inTime <= '11:00:00') {
        return ['tier' => 'late_500', 'grace_eligible' => false, 'applicable_penalty' => 500.0, 'is_halfday' => false];
    }
    return ['tier' => 'halfday_late', 'grace_eligible' => false, 'applicable_penalty' => 0.0, 'is_halfday' => true];
}

function payroll_calculate_month(PDO $db, int $userId, int $year, int $month, array $userRow = [], ?string $todayOverride = null): array {
    payroll_ensure_schema($db);

    $tz = new DateTimeZone('Asia/Kolkata');
    $todayStr = $todayOverride ?: (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    $monthStart = sprintf('%04d-%02d-01', $year, $month);
    $monthDt = new DateTimeImmutable($monthStart, $tz);
    $daysInMonth = (int)$monthDt->format('t');
    $monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
    $monthYm = sprintf('%04d-%02d', $year, $month);
    $monthLabel = $monthDt->format('F Y');

    if ($monthStart > $todayStr) {
        $cutoffDay = 0;
    } elseif ($monthEnd <= $todayStr) {
        $cutoffDay = $daysInMonth;
    } else {
        $cutoffDay = (int)substr($todayStr, 8, 2);
    }

    $empInfo = payroll_get_employee_info($db, $userId, $userRow);
    $components = payroll_get_components($db, $userId, $monthYm);

    $basicSalary = (float)$empInfo['monthly_basic_salary'];
    $perDaySalary = $basicSalary > 0 ? ($basicSalary / 26.0) : 0.0;

    $weekoffDay = function_exists('hrms_weekoff_day') ? hrms_weekoff_day($db) : 0;
    $orgHolidays = function_exists('hrms_month_holidays') ? hrms_month_holidays($db, $year, $month) : [];

    $attByDate = [];
    try {
        try {
            $attStmt = $db->prepare('SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks, is_manual_override
                FROM aitf_attendance
                WHERE user_id = ? AND attendance_date BETWEEN ? AND ?
                ORDER BY attendance_date ASC');
            $attStmt->execute([$userId, $monthStart, $monthEnd]);
        } catch (PDOException $colErr) {
            $attStmt = $db->prepare('SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks, 0 AS is_manual_override
                FROM aitf_attendance
                WHERE user_id = ? AND attendance_date BETWEEN ? AND ?
                ORDER BY attendance_date ASC');
            $attStmt->execute([$userId, $monthStart, $monthEnd]);
        }
        while ($r = $attStmt->fetch(PDO::FETCH_ASSOC)) {
            $attByDate[(string)$r['attendance_date']] = $r;
        }
    } catch (PDOException $e) {
        if (!in_array((string)$e->getCode(), ['42S02', '42S22'], true) && strpos($e->getMessage(), 'no such table') === false) {
            throw $e;
        }
    }

    $ovrByDate = [];
    $ovrStmt = $db->prepare('SELECT attendance_date, override_status, note, resolved_by, resolved_at
        FROM aitf_attendance_payroll_overrides
        WHERE user_id = ? AND attendance_date BETWEEN ? AND ?');
    $ovrStmt->execute([$userId, $monthStart, $monthEnd]);
    while ($r = $ovrStmt->fetch(PDO::FETCH_ASSOC)) {
        $ovrByDate[(string)$r['attendance_date']] = $r;
    }

    $dailyRows = [];
    $graceIndices = [];
    $summaryCounts = [
        'present_days' => 0,
        'half_days' => 0,
        'holiday_days' => 0,
        'leave_days' => 0,
        'absent_days' => 0,
        'incomplete_days' => 0,
        'weekoff_days' => 0,
        'grace_late_count' => 0,
        'immediate_500_count' => 0,
    ];

    for ($day = 1; $day <= $cutoffDay; $day++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $dayTs = strtotime($dateStr);
        $dayOfWeek = (int)date('w', $dayTs);
        $dayName = date('D', $dayTs);
        $isWeekoff = ($dayOfWeek === $weekoffDay);

        $att = $attByDate[$dateStr] ?? null;
        $ovr = $ovrByDate[$dateStr] ?? null;

        $inTime = $att ? payroll_normalize_time_str($att['in_time'] ?? '') : '';
        $outTime = $att ? payroll_normalize_time_str($att['out_time'] ?? '') : '';
        $rawStatus = $att ? strtolower(trim((string)($att['status'] ?? ''))) : '';
        $isManualOverride = $att ? !empty($att['is_manual_override']) : false;
        $ovrStatus = $ovr ? strtolower(trim((string)$ovr['override_status'])) : '';

        $dayStatus = 'absent';
        $dayLabel = 'Absent';
        $paidFactor = 0.0;
        $unpaidFactor = 1.0;
        $lateTier = 'none';
        $graceEligible = false;
        $applicablePenalty = 0.0;
        $imposedPenalty = 0.0;
        $needsResolution = false;
        $isPendingOut = false;
        $ruleNote = '';

        if ($ovrStatus === 'absent') {
            $dayStatus = 'absent';
            $dayLabel = 'Absent (Marked)';
            $paidFactor = 0.0;
            $unpaidFactor = 1.0;
            $summaryCounts['absent_days']++;
            $ruleNote = $inTime !== '' ? 'Incomplete punch-out marked Absent' : 'Marked Absent';
        } elseif ($ovrStatus === 'present') {
            $lateInfo = $inTime !== '' ? payroll_classify_late_time($inTime) : ['tier' => 'on_time', 'grace_eligible' => false, 'applicable_penalty' => 0.0, 'is_halfday' => false];
            $paidFactor = 1.0;
            $unpaidFactor = 0.0;
            $dayStatus = 'present';
            $dayLabel = 'Present (Approved)';
            $summaryCounts['present_days']++;
            $lateTier = $lateInfo['tier'];
            $graceEligible = $lateInfo['grace_eligible'];
            $applicablePenalty = $lateInfo['applicable_penalty'];
            if ($lateTier === 'late_500') {
                $imposedPenalty = 500.0;
                $summaryCounts['immediate_500_count']++;
            }
            $ruleNote = 'Incomplete punch-out approved as Present';
        } elseif (isset($orgHolidays[$dateStr]) && !$isWeekoff && ($att === null || !in_array($rawStatus, ['leave', 'absent'], true))) {
            $dayStatus = 'holiday';
            $dayLabel = 'Holiday (' . $orgHolidays[$dateStr] . ')';
            $paidFactor = 1.0;
            $unpaidFactor = 0.0;
            $summaryCounts['holiday_days']++;
            $ruleNote = 'Paid holiday: ' . $orgHolidays[$dateStr];
        } elseif ($att !== null) {
            if ($rawStatus === 'holiday') {
                $dayStatus = 'holiday';
                $dayLabel = 'Holiday (Paid)';
                $paidFactor = 1.0;
                $unpaidFactor = 0.0;
                $summaryCounts['holiday_days']++;
                $ruleNote = 'Paid holiday';
            } elseif ($rawStatus === 'leave') {
                $dayStatus = 'leave';
                $dayLabel = 'Leave';
                $paidFactor = 0.0;
                $unpaidFactor = 1.0;
                $summaryCounts['leave_days']++;
                $ruleNote = 'Per-day basic deducted';
            } elseif ($rawStatus === 'absent') {
                $dayStatus = 'absent';
                $dayLabel = 'Absent';
                $paidFactor = 0.0;
                $unpaidFactor = 1.0;
                $summaryCounts['absent_days']++;
                $ruleNote = 'Per-day basic deducted';
            } elseif ($inTime !== '' && $outTime === '' && $dateStr < $todayStr && !$isManualOverride) {
                $dayStatus = 'incomplete';
                $dayLabel = 'Incomplete (No Punch Out)';
                $paidFactor = 0.0;
                $unpaidFactor = 1.0;
                $needsResolution = true;
                $summaryCounts['incomplete_days']++;
                $ruleNote = 'Action needed: Mark Present or Absent';
            } elseif ($isManualOverride && $rawStatus === 'present') {
                $lateInfo = $inTime !== '' ? payroll_classify_late_time($inTime) : ['tier' => 'on_time', 'grace_eligible' => false, 'applicable_penalty' => 0.0, 'is_halfday' => false];
                $paidFactor = 1.0;
                $unpaidFactor = 0.0;
                $dayStatus = 'present';
                $dayLabel = 'Present (Approved)';
                $summaryCounts['present_days']++;
                $lateTier = $lateInfo['tier'];
                $graceEligible = $lateInfo['grace_eligible'];
                $applicablePenalty = $lateInfo['applicable_penalty'];
                if ($lateTier === 'late_500') {
                    $imposedPenalty = 500.0;
                    $summaryCounts['immediate_500_count']++;
                }
                $ruleNote = 'Incomplete punch-out approved as Present';
            } else {
                $isPendingOut = ($inTime !== '' && $outTime === '' && $dateStr === $todayStr);
                if ($inTime !== '') {
                    $lateInfo = payroll_classify_late_time($inTime);
                    $lateTier = $lateInfo['tier'];
                    $graceEligible = $lateInfo['grace_eligible'];
                    $applicablePenalty = $lateInfo['applicable_penalty'];
                    if ($lateInfo['is_halfday'] || $rawStatus === 'halfday') {
                        $dayStatus = 'halfday';
                        $dayLabel = 'Half Day';
                        $paidFactor = 0.5;
                        $unpaidFactor = 0.5;
                        $summaryCounts['half_days']++;
                        $ruleNote = $inTime > '11:00:00' ? 'Arrival after 11:00 AM (Half-day)' : 'Half-day attendance';
                    } elseif ($lateTier === 'late_500') {
                        $dayStatus = 'late';
                        $dayLabel = 'Late (10:30-11:00)';
                        $paidFactor = 1.0;
                        $unpaidFactor = 0.0;
                        $imposedPenalty = 500.0;
                        $summaryCounts['present_days']++;
                        $summaryCounts['immediate_500_count']++;
                        $ruleNote = 'Arrival 10:30-11:00 AM: Rs 500 penalty';
                    } elseif ($graceEligible) {
                        $dayStatus = 'late';
                        $dayLabel = $lateTier === 'late_200' ? 'Late (9:45-10:00)' : 'Late (10:00-10:30)';
                        $paidFactor = 1.0;
                        $unpaidFactor = 0.0;
                        $summaryCounts['present_days']++;
                    } else {
                        $dayStatus = 'present';
                        $dayLabel = $isPendingOut ? 'Present (Clocked In)' : 'Present';
                        $paidFactor = 1.0;
                        $unpaidFactor = 0.0;
                        $summaryCounts['present_days']++;
                        $ruleNote = $isPendingOut ? 'Active shift today (pending punch out)' : 'On time';
                    }
                } elseif ($rawStatus === 'halfday') {
                    $dayStatus = 'halfday';
                    $dayLabel = 'Half Day';
                    $paidFactor = 0.5;
                    $unpaidFactor = 0.5;
                    $summaryCounts['half_days']++;
                    $ruleNote = 'Half-day attendance';
                } else {
                    $dayStatus = 'present';
                    $dayLabel = 'Present';
                    $paidFactor = 1.0;
                    $unpaidFactor = 0.0;
                    $summaryCounts['present_days']++;
                    $ruleNote = 'On time';
                }
            }
        } elseif ($isWeekoff) {
            $dayStatus = 'weekoff';
            $dayLabel = 'Weekoff';
            $paidFactor = 0.0;
            $unpaidFactor = 0.0;
            $summaryCounts['weekoff_days']++;
            $ruleNote = 'Weekly off (excluded in 26-day base)';
        } else {
            $dayStatus = 'absent';
            $dayLabel = $dateStr === $todayStr ? 'Not Marked Yet' : 'Absent';
            $paidFactor = 0.0;
            $unpaidFactor = 1.0;
            $summaryCounts['absent_days']++;
            $ruleNote = $dateStr === $todayStr ? 'No punch-in recorded today' : 'No punch-in (per-day deducted)';
        }

        $rowIndex = count($dailyRows);
        if ($graceEligible) {
            $graceIndices[] = $rowIndex;
        }

        $dailyRows[] = [
            'date' => $dateStr,
            'day_num' => $day,
            'day_name' => $dayName,
            'is_weekoff' => $isWeekoff,
            'in_time' => $inTime,
            'out_time' => $outTime,
            'in_time_fmt' => $inTime !== '' ? date('h:i A', strtotime($inTime)) : '--',
            'out_time_fmt' => $outTime !== '' ? date('h:i A', strtotime($outTime)) : '--',
            'status' => $dayStatus,
            'label' => $dayLabel,
            'override_status' => $ovrStatus,
            'needs_resolution' => $needsResolution,
            'can_override' => ($inTime !== '' && $outTime === '' && $dateStr < $todayStr) || $ovrStatus !== '',
            'is_pending_out' => $isPendingOut,
            'paid_factor' => $paidFactor,
            'unpaid_factor' => $unpaidFactor,
            'late_tier' => $lateTier,
            'grace_eligible' => $graceEligible,
            'applicable_penalty' => $applicablePenalty,
            'imposed_penalty' => $imposedPenalty,
            'rule_note' => $ruleNote,
        ];
    }

    // Apply 4-late-arrival grace rule across the month (9:45 AM - 10:30 AM):
    // <= 4 late arrivals in 9:45-10:30 => Rs 0 penalty.
    // >= 5 late arrivals in 9:45-10:30 => ALL 1..N late arrivals incur their day's penalty (Rs 200 or Rs 300).
    $graceLateCount = count($graceIndices);
    $summaryCounts['grace_late_count'] = $graceLateCount;
    $graceThresholdExceeded = ($graceLateCount >= 5);

    foreach ($graceIndices as $seq => $rIdx) {
        $n = $seq + 1;
        $appPen = $dailyRows[$rIdx]['applicable_penalty'];
        if ($graceThresholdExceeded) {
            $dailyRows[$rIdx]['imposed_penalty'] = $appPen;
            $dailyRows[$rIdx]['rule_note'] = "Late #{$n} (5+ rule triggered): Rs " . number_format($appPen, 0) . ' penalty';
        } else {
            $dailyRows[$rIdx]['imposed_penalty'] = 0.0;
            $dailyRows[$rIdx]['rule_note'] = "Late #{$n} of 4 (Grace: Rs 0; Rs " . number_format($appPen, 0) . ' if 5+ lates)';
        }
    }

    $rawPaidDays = 0.0;
    $unpaidLeaveDays = 0.0;
    $totalLatePenalty = 0.0;
    $incompleteRows = [];

    foreach ($dailyRows as &$dRow) {
        $rawPaidDays += $dRow['paid_factor'];
        $unpaidLeaveDays += $dRow['unpaid_factor'];
        $totalLatePenalty += $dRow['imposed_penalty'];
        $dRow['day_basic_earned'] = round($dRow['paid_factor'] * $perDaySalary, 2);
        $dRow['day_net_impact'] = round($dRow['day_basic_earned'] - $dRow['imposed_penalty'], 2);
        if ($dRow['needs_resolution']) {
            $incompleteRows[] = $dRow;
        }
    }
    unset($dRow);

    // Month payable basic days capped at 26 minus unpaid leaves/absences so full attendance in a 31-day month equals 26 days.
    $payableDays = min($rawPaidDays, max(0.0, 26.0 - $unpaidLeaveDays));
    $earnedBasic = round($payableDays * $perDaySalary, 2);
    $totalIncentives = (float)$components['total_incentives'];
    $totalAllowances = (float)$components['total_allowances'];
    $grossEarnings = round($earnedBasic + $totalIncentives + $totalAllowances, 2);
    $rawNetSalary = round($grossEarnings - $totalLatePenalty, 2);
    $netPayableSalary = round(max(0.0, $rawNetSalary), 2);

    return [
        'user_id' => $userId,
        'year' => $year,
        'month' => $month,
        'month_ym' => $monthYm,
        'month_label' => $monthLabel,
        'cutoff_day' => $cutoffDay,
        'days_in_month' => $daysInMonth,
        'is_current_month' => ($monthYm === substr($todayStr, 0, 7)),
        'employee_info' => $empInfo,
        'components' => $components,
        'summary' => array_merge($summaryCounts, [
            'monthly_basic_salary' => round($basicSalary, 2),
            'per_day_salary' => round($perDaySalary, 2),
            'raw_paid_days' => round($rawPaidDays, 2),
            'unpaid_leave_days' => round($unpaidLeaveDays, 2),
            'payable_days' => round($payableDays, 2),
            'earned_basic' => $earnedBasic,
            'total_incentives' => round($totalIncentives, 2),
            'total_allowances' => round($totalAllowances, 2),
            'gross_earnings' => $grossEarnings,
            'grace_threshold_exceeded' => $graceThresholdExceeded,
            'total_late_penalty' => round($totalLatePenalty, 2),
            'raw_net_salary' => $rawNetSalary,
            'net_payable_salary' => $netPayableSalary,
            'pending_incomplete_count' => count($incompleteRows),
        ]),
        'incomplete_days' => $incompleteRows,
        'daily_breakdown' => $dailyRows,
    ];
}

function payroll_calculate_all_employees(PDO $db, int $year, int $month, ?string $todayOverride = null): array {
    payroll_ensure_schema($db);
    $tz = new DateTimeZone('Asia/Kolkata');
    $todayStr = $todayOverride ?: (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    $monthDt = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
    $monthLabel = $monthDt->format('F Y');
    $monthName = $monthDt->format('F');

    $users = function_exists('hrms_active_users') ? hrms_active_users($db) : [];
    $rows = [];
    $totals = [
        'employee_count' => 0,
        'total_monthly_basic' => 0.0,
        'total_working_days' => 0.0,
        'total_leaves' => 0.0,
        'total_half_days' => 0,
        'total_late_marks' => 0,
        'total_late_penalty' => 0.0,
        'total_earned_basic' => 0.0,
        'total_incentives' => 0.0,
        'total_allowances' => 0.0,
        'total_net_salary' => 0.0,
        'total_incomplete_days' => 0,
    ];

    foreach ($users as $u) {
        $uid = (int)$u['user_id'];
        $calc = payroll_calculate_month($db, $uid, $year, $month, $u, $todayStr);
        $s = $calc['summary'];
        $leavesAndAbsent = round((float)$s['leave_days'] + (float)$s['absent_days'] + (float)$s['incomplete_days'], 2);
        $lateMarkCount = (int)$s['grace_late_count'] + (int)$s['immediate_500_count'];

        $row = [
            'user_id' => $uid,
            'user_name' => (string)($u['user_name'] ?? ''),
            'role' => (string)($u['role'] ?? ''),
            'employee_code' => (string)($calc['employee_info']['employee_code'] ?? ''),
            'designation' => (string)($calc['employee_info']['designation'] ?? ''),
            'monthly_basic_salary' => (float)$s['monthly_basic_salary'],
            'per_day_salary' => (float)$s['per_day_salary'],
            'working_days' => (float)$s['payable_days'],
            'present_days' => (int)$s['present_days'],
            'holiday_days' => (int)$s['holiday_days'],
            'leaves_absent' => $leavesAndAbsent,
            'leave_days' => (int)$s['leave_days'],
            'absent_days' => (int)$s['absent_days'],
            'incomplete_days' => (int)$s['incomplete_days'],
            'half_days' => (int)$s['half_days'],
            'late_mark_count' => $lateMarkCount,
            'grace_late_count' => (int)$s['grace_late_count'],
            'grace_threshold_exceeded' => (bool)$s['grace_threshold_exceeded'],
            'immediate_500_count' => (int)$s['immediate_500_count'],
            'total_late_penalty' => (float)$s['total_late_penalty'],
            'earned_basic' => (float)$s['earned_basic'],
            'total_incentives' => (float)$s['total_incentives'],
            'total_allowances' => (float)$s['total_allowances'],
            'net_payable_salary' => (float)$s['net_payable_salary'],
            'payroll' => $calc,
        ];
        $rows[] = $row;

        $totals['employee_count']++;
        $totals['total_monthly_basic'] += $row['monthly_basic_salary'];
        $totals['total_working_days'] += $row['working_days'];
        $totals['total_leaves'] += $row['leaves_absent'];
        $totals['total_half_days'] += $row['half_days'];
        $totals['total_late_marks'] += $row['late_mark_count'];
        $totals['total_late_penalty'] += $row['total_late_penalty'];
        $totals['total_earned_basic'] += $row['earned_basic'];
        $totals['total_incentives'] += $row['total_incentives'];
        $totals['total_allowances'] += $row['total_allowances'];
        $totals['total_net_salary'] += $row['net_payable_salary'];
        $totals['total_incomplete_days'] += $row['incomplete_days'];
    }

    foreach (['total_monthly_basic', 'total_working_days', 'total_leaves', 'total_late_penalty', 'total_earned_basic', 'total_incentives', 'total_allowances', 'total_net_salary'] as $k) {
        $totals[$k] = round($totals[$k], 2);
    }

    return [
        'year' => $year,
        'month' => $month,
        'month_ym' => sprintf('%04d-%02d', $year, $month),
        'month_label' => $monthLabel,
        'month_name' => $monthName,
        'totals' => $totals,
        'employees' => $rows,
    ];
}
