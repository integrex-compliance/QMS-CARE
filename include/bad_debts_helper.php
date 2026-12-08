<?php
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
require_once __DIR__ . '/../payment_schema.php';

/**
 * Helper library for managing Bad Debts (Loss Payments) in QMS Care.
 */

function aitf_bad_debts_schema(PDO $db) {
    static $schemaEnsured = false;
    if ($schemaEnsured || $db->inTransaction()) {
        return;
    }

    try {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $db->exec("CREATE TABLE IF NOT EXISTS `bad_debts` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `customer_id` INT NOT NULL,
                `service_id` INT NULL,
                `consulting_id` INT NULL,
                `service_type` VARCHAR(100) NOT NULL,
                `invoice_id` INT NULL,
                `invoice_no` VARCHAR(100) NULL,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `note` TEXT NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `approval_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                `approved_by` VARCHAR(100) NULL,
                `approved_at` DATETIME NULL,
                `created_by` VARCHAR(100) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `reverted_by` VARCHAR(100) NULL,
                `reverted_at` DATETIME NULL,
                `client_row_key` VARCHAR(100) NULL
            )");
            $schemaEnsured = true;
            return;
        }

        $db->exec("CREATE TABLE IF NOT EXISTS `bad_debts` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `customer_id` INT NOT NULL,
            `service_id` INT NULL,
            `consulting_id` INT NULL,
            `service_type` VARCHAR(100) NOT NULL,
            `invoice_id` INT NULL,
            `invoice_no` VARCHAR(100) NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `note` TEXT NOT NULL,
            `status` ENUM('active', 'reverted') NOT NULL DEFAULT 'active',
            `approval_status` ENUM('pending', 'approved') NOT NULL DEFAULT 'pending',
            `approved_by` VARCHAR(100) NULL,
            `approved_at` DATETIME NULL,
            `created_by` VARCHAR(100) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `reverted_by` VARCHAR(100) NULL,
            `reverted_at` DATETIME NULL,
            `client_row_key` VARCHAR(100) NULL,
            INDEX `idx_cust` (`customer_id`),
            INDEX `idx_service` (`service_id`),
            INDEX `idx_consulting` (`consulting_id`),
            INDEX `idx_status` (`status`),
            INDEX `idx_approval` (`approval_status`),
            INDEX `idx_client_row_key` (`client_row_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Ensure incremental columns exist if table pre-existed
        $colsToEnsure = [
            'service_id' => "INT NULL AFTER `customer_id`",
            'consulting_id' => "INT NULL AFTER `service_id`",
            'approval_status' => "ENUM('pending', 'approved') NOT NULL DEFAULT 'pending' AFTER `status`",
            'approved_by' => "VARCHAR(100) NULL AFTER `approval_status`",
            'approved_at' => "DATETIME NULL AFTER `approved_by`",
            'client_row_key' => "VARCHAR(100) NULL AFTER `reverted_at`"
        ];
        foreach ($colsToEnsure as $col => $def) {
            try {
                $stmtCol = $db->query("SHOW COLUMNS FROM `bad_debts` LIKE '" . $col . "'");
                if (!$stmtCol || !$stmtCol->fetch()) {
                    $db->exec("ALTER TABLE `bad_debts` ADD COLUMN `$col` $def");
                }
            } catch (Throwable $e) {
            }
        }

        ensurePaymentSchema($db);
        $schemaEnsured = true;
    } catch (Throwable $e) {
        error_log("Bad debts schema error: " . $e->getMessage());
    }
}

/**
 * Access check for Bad Debts page view:
 * Accessible to all logged-in internal staff except Consultant, Auditor, client, external.
 */
function aitf_can_view_bad_debts($role = null) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['username']) && empty($_SESSION['role'])) {
        return false;
    }
    $role = $role === null ? ($_SESSION['role'] ?? '') : $role;
    $cleanRole = strtolower(trim((string)$role));
    $cleanRoleNoSpace = str_replace(array(' ', '-', '_'), '', $cleanRole);

    if (in_array($cleanRoleNoSpace, array('auditor', 'auditors', 'consultant', 'client', 'external'), true)) {
        return false;
    }

    return true;
}

/**
 * Access check for Action Buttons (Approve / Accept and Revert):
 * Strictly restricted to Main Admin, Finance, and Admin (plus Top Management aliases).
 */
function aitf_can_manage_bad_debts($role = null) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['username']) && empty($_SESSION['role'])) {
        return false;
    }
    $role = $role === null ? ($_SESSION['role'] ?? '') : $role;
    $cleanRole = strtolower(trim((string)$role));
    $cleanRoleNoSpace = str_replace(array(' ', '-', '_'), '', $cleanRole);

    $allowedRoles = array(
        'main admin', 'mainadmin',
        'finance',
        'admin',
        'top mgmt', 'topmgmt', 'director', 'mgmt', 'top management', 'topmanagement', 'management'
    );

    if (in_array($cleanRole, $allowedRoles, true) || in_array($cleanRoleNoSpace, $allowedRoles, true)) {
        return true;
    }

    if (class_exists('Utitlity')) {
        if (Utitlity::checkForMainAdmin() || Utitlity::checkForUserFinance() || Utitlity::checkForUserAdmin()) {
            return true;
        }
    }

    return false;
}

/**
 * Access check to mark Bad Debt from customer account payment section.
 */
function aitf_can_mark_bad_debts($role = null) {
    return aitf_can_view_bad_debts($role);
}

/**
 * Backwards compatibility alias.
 */
function aitf_can_access_bad_debts($role = null) {
    return aitf_can_view_bad_debts($role);
}

/**
 * Compute remaining due balance and linked invoices for a customer's service.
 */
function aitf_service_bad_debt_snapshot(PDO $db, int $customerId, int $serviceId) {
    $hasFlow = paymentHasServiceFlow($db);
    $flowJoin = $hasFlow
        ? "LEFT JOIN customer_service_flow f ON f.service_id = s.service_id AND f.customer_id = s.customer_id"
        : "";
    $flowCol = $hasFlow ? "f.service_name" : "'' AS service_name";

    $stmtSvc = $db->prepare("SELECT s.service_id, s.customer_id, s.service_type, $flowCol
                             FROM services s
                             $flowJoin
                             WHERE s.service_id = ? AND s.customer_id = ? AND COALESCE(s.is_delete, 'N') <> 'Y'
                             LIMIT 1");
    $stmtSvc->execute([$serviceId, $customerId]);
    $svc = $stmtSvc->fetch(PDO::FETCH_ASSOC);
    if (!$svc) {
        throw new RuntimeException('Service not found for this customer.');
    }

    $stmtInv = $db->prepare("SELECT inv.invoice_id, inv.invoice_no, inv.invoice_date, inv.total_amount, cf.firm_abbrevation, cf.firm_name
                             FROM invoice_details inv
                             LEFT JOIN consulting_firm cf ON cf.consulting_firm_id = inv.firm_id
                             WHERE inv.customer_id = ? AND inv.service_id = ? AND inv.is_deleted = 'No'
                             ORDER BY inv.invoice_date ASC, inv.invoice_id ASC");
    $stmtInv->execute([$customerId, $serviceId]);
    $invRows = $stmtInv->fetchAll(PDO::FETCH_ASSOC);

    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $stmtPay = $db->prepare("SELECT * FROM consulting WHERE service_id = ? AND COALESCE(is_delete, 'N') <> 'Y' ORDER BY consulting_id ASC");
    $stmtPay->execute([$serviceId]);
    $payRows = $stmtPay->fetchAll(PDO::FETCH_ASSOC);

    $invoicedCents = 0;
    $invoiceDueCents = [];
    $invoices = [];
    foreach ($invRows as $inv) {
        $grossCents = legacyInvoiceMoney($inv['total_amount'] ?? '') ?? 0;
        $invoicedCents += $grossCents;
        $invId = (int)$inv['invoice_id'];
        $abbr = trim((string)($inv['firm_abbrevation'] ?? ''));
        $num = trim((string)($inv['invoice_no'] ?? ''));
        $ref = ($abbr !== '' && $num !== '') ? ($abbr . '/' . $num) : ($num !== '' ? $num : ('#' . $invId));
        $invoiceDueCents[$invId] = $grossCents;
        $invoices[] = [
            'id' => $invId,
            'number' => $ref,
            'date' => (string)($inv['invoice_date'] ?? ''),
            'amount' => number_format($grossCents / 100, 2, '.', ''),
            'amount_cents' => $grossCents,
        ];
    }

    $clearedCents = 0;
    foreach ($payRows as $pRow) {
        $payment = legacyInvoicePayment($pRow);
        $clearedCents += $payment['cleared'];
        $linkedInvId = (int)($pRow['invoice_id'] ?? 0);
        if ($linkedInvId > 0 && isset($invoiceDueCents[$linkedInvId])) {
            $invoiceDueCents[$linkedInvId] -= $payment['cleared'];
        }
    }

    $remainingCents = ($invoicedCents > 0) ? max(0, $invoicedCents - $clearedCents) : 0;

    // Pick default target invoice: first invoice with remaining due > 0, else last invoice
    $defaultInvoiceId = 0;
    $defaultInvoiceNo = '';
    foreach ($invoices as $invItem) {
        if (($invoiceDueCents[$invItem['id']] ?? 0) > 0) {
            $defaultInvoiceId = $invItem['id'];
            $defaultInvoiceNo = $invItem['number'];
            break;
        }
    }
    if ($defaultInvoiceId === 0 && !empty($invoices)) {
        $lastInv = end($invoices);
        $defaultInvoiceId = (int)$lastInv['id'];
        $defaultInvoiceNo = (string)$lastInv['number'];
    }

    $svcType = trim((string)($svc['service_type'] ?? ''));
    $svcName = trim((string)($svc['service_name'] ?? ''));
    $serviceLabel = ($svcName !== '' && strcasecmp($svcName, $svcType) !== 0)
        ? ($svcName . ' · ' . $svcType)
        : ($svcType !== '' ? $svcType : ($svcName !== '' ? $svcName : 'Service'));

    return [
        'success' => true,
        'customer_id' => $customerId,
        'service_id' => $serviceId,
        'service_type' => $svcType !== '' ? $svcType : $serviceLabel,
        'service_name' => $svcName,
        'service_label' => $serviceLabel,
        'invoiced' => number_format($invoicedCents / 100, 2, '.', ''),
        'cleared' => number_format($clearedCents / 100, 2, '.', ''),
        'remaining' => number_format($remainingCents / 100, 2, '.', ''),
        'remaining_cents' => $remainingCents,
        'invoices' => $invoices,
        'default_invoice_id' => $defaultInvoiceId,
        'default_invoice_no' => $defaultInvoiceNo,
    ];
}

/**
 * Mark a service's remaining due balance (partial or full) as Bad Debt (Loss Payment).
 */
function aitf_mark_bad_debt(PDO $db, int $customerId, int $serviceId, array $req, string $username) {
    if (!aitf_can_mark_bad_debts()) {
        throw new RuntimeException('Unauthorized: Your account cannot mark Bad Debts.');
    }
    if ($customerId <= 0 || $serviceId <= 0) {
        throw new InvalidArgumentException('Invalid customer or service ID.');
    }

    aitf_bad_debts_schema($db);

    $amount = (float)($req['bad_debt_amount'] ?? 0);
    $amountCents = (int)round($amount * 100);
    if ($amountCents <= 0) {
        throw new InvalidArgumentException('Enter a bad debt amount greater than zero.');
    }

    $note = trim((string)($req['note'] ?? ''));
    if ($note === '') {
        throw new InvalidArgumentException('Please enter a note / reason for marking as bad debt.');
    }

    $key = trim((string)($req['settlement_key'] ?? ''));
    if ($key === '' || !preg_match('/^[a-zA-Z0-9_-]{8,80}$/D', $key)) {
        $key = 'bd_' . bin2hex(random_bytes(16));
    }

    $db->beginTransaction();
    try {
        // Lock service row to serialize concurrent bad-debt submissions on the same service
        $lockSql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "SELECT service_id FROM services WHERE service_id = ? AND customer_id = ? FOR UPDATE"
            : "SELECT service_id FROM services WHERE service_id = ? AND customer_id = ?";
        $stmtLock = $db->prepare($lockSql);
        $stmtLock->execute([$serviceId, $customerId]);
        if (!$stmtLock->fetchColumn()) {
            throw new RuntimeException('Service not found for this customer.');
        }

        // Idempotent replay check
        $stmtKey = $db->prepare("SELECT id, consulting_id, amount FROM bad_debts WHERE customer_id = ? AND client_row_key = ? LIMIT 1");
        $stmtKey->execute([$customerId, $key]);
        if ($existing = $stmtKey->fetch(PDO::FETCH_ASSOC)) {
            $db->commit();
            return [
                'success' => true,
                'bad_debt_id' => (int)$existing['id'],
                'consulting_id' => (int)$existing['consulting_id'],
                'amount' => $existing['amount'],
                'replayed' => true,
                'message' => 'Loss payment marked as Bad Debt successfully (Pending Approval).'
            ];
        }

        $snapshot = aitf_service_bad_debt_snapshot($db, $customerId, $serviceId);
        $remainingCents = (int)$snapshot['remaining_cents'];
        if ($remainingCents <= 0) {
            throw new RuntimeException('This service has no remaining due balance to mark as bad debt.');
        }
        if ($amountCents > $remainingCents) {
            throw new RuntimeException('Bad debt amount cannot exceed the remaining due balance (₹' . number_format($remainingCents / 100, 2) . ').');
        }

        $invoiceId = (int)($req['invoice_id'] ?? 0);
        $invoiceNo = trim((string)($req['invoice_no'] ?? ''));
        if ($invoiceId > 0) {
            $validInv = false;
            foreach ($snapshot['invoices'] as $invItem) {
                if ((int)$invItem['id'] === $invoiceId) {
                    $validInv = true;
                    if ($invoiceNo === '') {
                        $invoiceNo = $invItem['number'];
                    }
                    break;
                }
            }
            if (!$validInv) {
                $invoiceId = 0;
                $invoiceNo = '';
            }
        }
        if ($invoiceId <= 0) {
            $invoiceId = (int)$snapshot['default_invoice_id'];
            $invoiceNo = (string)$snapshot['default_invoice_no'];
        }

        $formattedAmt = number_format($amountCents / 100, 2, '.', '');
        $todayDate = date('Y-m-d');

        // 1. Insert settlement row into consulting table so due balance updates everywhere
        $stmtCon = $db->prepare("INSERT INTO consulting (
            service_id, consulting_fees, consulting_amount_decided, consulting_payment_received,
            tds_deducted, short_settle, bad_debt, consulting_deposit_date,
            consulting_chque_details, bank_ac, consulting_balance, consulting_comment,
            is_delete, invoice_id
        ) VALUES (?, 'Loss', '0', '0', '0', '0', ?, ?, 'Bad Debt / Loss', '', '0', ?, 'N', ?)");
        $stmtCon->execute([
            $serviceId,
            $formattedAmt,
            $todayDate,
            $note,
            $invoiceId > 0 ? $invoiceId : null
        ]);
        $consultingId = (int)$db->lastInsertId();

        // 2. Insert into bad_debts workflow table with approval_status = 'pending'
        $serviceType = $snapshot['service_type'] ?: 'Service';
        $nowIst = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmtBd = $db->prepare("INSERT INTO bad_debts (
            customer_id, service_id, consulting_id, service_type, invoice_id, invoice_no,
            amount, note, status, approval_status, created_by, created_at, client_row_key
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', 'pending', ?, ?, ?)");
        $stmtBd->execute([
            $customerId,
            $serviceId,
            $consultingId,
            $serviceType,
            $invoiceId > 0 ? $invoiceId : null,
            $invoiceNo !== '' ? $invoiceNo : null,
            $formattedAmt,
            $note,
            $username,
            $nowIst,
            $key
        ]);
        $badDebtId = (int)$db->lastInsertId();

        $db->commit();
        return [
            'success' => true,
            'bad_debt_id' => $badDebtId,
            'consulting_id' => $consultingId,
            'amount' => $formattedAmt,
            'message' => 'Loss payment marked as Bad Debt successfully (Pending Approval).'
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Approve / Accept a Bad Debt entry by Main Admin, Finance, or Admin.
 */
function aitf_approve_bad_debt(PDO $db, int $badDebtId, string $username) {
    if (!aitf_can_manage_bad_debts()) {
        throw new RuntimeException('Unauthorized: Only Main Admin, Finance, or Admin can approve Bad Debts.');
    }
    if ($badDebtId <= 0) {
        throw new InvalidArgumentException('Invalid Bad Debt ID.');
    }

    aitf_bad_debts_schema($db);

    $db->beginTransaction();
    try {
        $lockSql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "SELECT * FROM bad_debts WHERE id = ? FOR UPDATE"
            : "SELECT * FROM bad_debts WHERE id = ?";
        $stmt = $db->prepare($lockSql);
        $stmt->execute([$badDebtId]);
        $bd = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$bd) {
            throw new RuntimeException('Bad Debt record not found.');
        }
        if ($bd['status'] === 'reverted') {
            throw new RuntimeException('Cannot approve a reverted Bad Debt.');
        }
        if (($bd['approval_status'] ?? '') === 'approved') {
            $db->commit();
            return [
                'success' => true,
                'already_approved' => true,
                'approved_by' => $bd['approved_by'] ?? $username,
                'approved_at' => !empty($bd['approved_at']) ? date('d.m.Y H:i', strtotime($bd['approved_at'])) : date('d.m.Y H:i'),
                'message' => 'Bad Debt is already approved.'
            ];
        }

        $nowIst = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmtUpd = $db->prepare("UPDATE bad_debts SET approval_status = 'approved', approved_by = ?, approved_at = ? WHERE id = ?");
        $stmtUpd->execute([$username, $nowIst, $badDebtId]);

        $db->commit();
        return [
            'success' => true,
            'bad_debt_id' => $badDebtId,
            'approved_by' => $username,
            'approved_at' => date('d.m.Y H:i', strtotime($nowIst)),
            'amount' => $bd['amount'],
            'service_type' => $bd['service_type'],
            'message' => 'Bad Debt accepted and approved successfully.'
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Revert a Bad Debt entry back to due payment.
 */
function aitf_revert_bad_debt(PDO $db, int $badDebtId, string $username) {
    if (!aitf_can_manage_bad_debts()) {
        throw new RuntimeException('Unauthorized: Only Main Admin, Finance, or Admin can revert Bad Debts.');
    }
    if ($badDebtId <= 0) {
        throw new InvalidArgumentException('Invalid Bad Debt ID.');
    }

    aitf_bad_debts_schema($db);

    $db->beginTransaction();
    try {
        $lockSql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "SELECT * FROM bad_debts WHERE id = ? FOR UPDATE"
            : "SELECT * FROM bad_debts WHERE id = ?";
        $stmt = $db->prepare($lockSql);
        $stmt->execute([$badDebtId]);
        $bd = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$bd) {
            throw new RuntimeException('Bad Debt record not found.');
        }
        if ($bd['status'] === 'reverted') {
            $db->commit();
            return [
                'success' => true,
                'already_reverted' => true,
                'message' => 'Bad Debt has already been reverted.'
            ];
        }

        $customerId = (int)$bd['customer_id'];
        $consultingId = (int)($bd['consulting_id'] ?? 0);
        $serviceId = (int)($bd['service_id'] ?? 0);

        if ($consultingId > 0) {
            if ($serviceId > 0) {
                $stmtDel = $db->prepare("DELETE FROM consulting WHERE consulting_id = ? AND service_id = ?");
                $stmtDel->execute([$consultingId, $serviceId]);
            } else {
                $stmtDel = $db->prepare("DELETE FROM consulting WHERE consulting_id = ?");
                $stmtDel->execute([$consultingId]);
            }
        }

        $nowIst = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmtUpd = $db->prepare("UPDATE bad_debts SET status = 'reverted', reverted_by = ?, reverted_at = ? WHERE id = ?");
        $stmtUpd->execute([$username, $nowIst, $badDebtId]);

        $db->commit();
        return [
            'success' => true,
            'bad_debt_id' => $badDebtId,
            'customer_id' => $customerId,
            'amount' => $bd['amount'],
            'service_type' => $bd['service_type'],
            'message' => 'Bad Debt successfully reverted back to pending payment.'
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Mark active bad_debts row as reverted when its consulting row is deleted directly.
 */
function aitf_sync_bad_debt_on_consulting_delete(PDO $db, int $consultingId, string $username = 'staff') {
    if ($consultingId <= 0) {
        return;
    }
    try {
        aitf_bad_debts_schema($db);
        $nowIst = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        $stmt = $db->prepare("UPDATE bad_debts SET status = 'reverted', reverted_by = ?, reverted_at = ? WHERE consulting_id = ? AND status = 'active'");
        $stmt->execute([$username, $nowIst, $consultingId]);
    } catch (Throwable $e) {
        error_log("Sync bad debt on consulting delete failed: " . $e->getMessage());
    }
}

/**
 * Fetch list of active Bad Debts with optional filters.
 */
function aitf_get_bad_debts(PDO $db, array $filters = []) {
    aitf_bad_debts_schema($db);

    $hasFlow = paymentHasServiceFlow($db);
    $flowJoin = $hasFlow ? "LEFT JOIN customer_service_flow csf ON csf.service_id = bd.service_id AND csf.customer_id = bd.customer_id" : "";
    $flowSelect = $hasFlow ? ", csf.service_name" : ", '' AS service_name";

    $sql = "SELECT bd.*,
                   cd.company_name AS customer_name,
                   cd.contact_person,
                   cd.contact_no AS contact,
                   inv.invoice_no AS inv_no_raw,
                   inv.invoice_date,
                   inv.total_amount AS inv_amount,
                   cf.firm_abbrevation
                   $flowSelect
            FROM bad_debts bd
            JOIN customer_details cd ON cd.customer_id = bd.customer_id
            LEFT JOIN invoice_details inv ON inv.invoice_id = bd.invoice_id
            LEFT JOIN consulting_firm cf ON cf.consulting_firm_id = inv.firm_id
            $flowJoin
            WHERE bd.status = 'active'
              AND COALESCE(cd.is_delete, 'N') <> 'Y'";

    $params = [];

    if (!empty($filters['approval_status']) && $filters['approval_status'] !== 'all') {
        $sql .= " AND bd.approval_status = :approval_status";
        $params[':approval_status'] = $filters['approval_status'];
    }

    if (!empty($filters['clientSearch'])) {
        $searchWords = array_values(array_filter(explode(' ', trim($filters['clientSearch']))));
        if (!empty($searchWords)) {
            $wordConditions = [];
            foreach ($searchWords as $idx => $word) {
                $pName = ':search_' . $idx;
                $wordConditions[] = "(cd.company_name LIKE $pName OR cd.customer_id LIKE $pName OR bd.invoice_no LIKE $pName OR bd.note LIKE $pName OR bd.created_by LIKE $pName OR bd.approved_by LIKE $pName)";
                $params[$pName] = '%' . $word . '%';
            }
            $sql .= " AND (" . implode(' AND ', $wordConditions) . ")";
        }
    }

    if (!empty($filters['serviceFilter']) && $filters['serviceFilter'] !== 'all') {
        $sql .= " AND bd.service_type = :svcFilter";
        $params[':svcFilter'] = $filters['serviceFilter'];
    }

    $sql .= " ORDER BY bd.id DESC";

    try {
        $stmt = $db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error fetching bad debts: " . $e->getMessage());
        return [];
    }
}
