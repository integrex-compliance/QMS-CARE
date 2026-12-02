<?php
// Additive upgrades for installations predating the payment system.
// Run before payment transactions: MySQL ALTER TABLE implicitly commits.
function paymentTableColumns(PDO $db, $table) {
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $rows = $db->query('PRAGMA table_info(`' . $table . '`)')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) throw new RuntimeException('Missing payment table: ' . $table);
        return array_column($rows, 'name');
    }
    return $db->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN);
}

function receiptInvoiceSelect(array $invoices, $selected, $access, array $otherInvoices = []) {
    $html = '<select class="receipt-invoice-select" data-saved="' . (int)$selected . '" aria-label="Invoice for receipt"' . ($access === 'readonly' ? ' disabled' : '') . '>';
    $html .= '<option value="0">Choose invoice</option>';
    foreach ($invoices as $invoice) {
        $id = (int)$invoice['invoice_id'];
        $label = ($invoice['firm_abbrevation'] ?: $invoice['firm_name']) . '/' . $invoice['invoice_no'];
        $html .= '<option value="' . $id . '"' . ((int)$selected === $id ? ' selected' : '') . '>'
            . htmlspecialchars($label . ' · ' . $invoice['invoice_date'], ENT_QUOTES, 'UTF-8') . '</option>';
    }
    if ($otherInvoices && $access !== 'readonly') {
        $html .= '<optgroup label="Move receipt to another service">';
        foreach ($otherInvoices as $invoice) {
            $label = $invoice['linked_service_type'] . ' · ' . $invoice['firm_abbrevation'] . '/' . $invoice['invoice_no'] . ' · ' . $invoice['invoice_date'];
            $html .= '<option value="move-' . (int)$invoice['invoice_id'] . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
}

function paymentCanManageLinks() {
    return !empty($_SESSION['username']) && in_array($_SESSION['role'] ?? '', ['Admin','Main Admin','Finance','Office Staff','Marketing','Office BDM'], true);
}

function ensurePaymentSchema(PDO $db) {
    if ($db->inTransaction()) throw new LogicException('Payment schema must be checked before starting a transaction.');
    $required = [
        'consulting' => [
            'invoice_id' => 'INT NULL',
            'tds_deducted' => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
            'short_settle' => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
            'bad_debt' => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
        ],
        'services' => ['service_notes' => 'TEXT NULL'],
        'invoice_details' => ['service_id' => 'INT NULL'],
    ];
    foreach ($required as $table => $columns) {
        $existing = paymentTableColumns($db, $table);
        foreach ($columns as $column => $definition) {
            if (in_array($column, $existing, true)) continue;
            try {
                $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            } catch (PDOException $e) {
                // Another request may have added the same column concurrently.
                if (!in_array($column, paymentTableColumns($db, $table), true)) throw $e;
            }
        }
    }
}

function paymentHasServiceFlow(PDO $db) {
    try {
        $db->query('SELECT service_id, customer_id FROM customer_service_flow WHERE 1 = 0');
        return true;
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02' || ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && strpos($e->getMessage(), 'no such table: customer_service_flow') !== false)) return false;
        throw $e;
    }
}

function paymentInvoiceServices(PDO $db, $customerId) {
    $hasFlow = paymentHasServiceFlow($db);
    $name = $hasFlow ? 'f.service_name' : "''";
    $join = $hasFlow ? 'LEFT JOIN customer_service_flow f ON f.service_id=s.service_id AND f.customer_id=s.customer_id' : '';
    $active = $hasFlow ? ' AND COALESCE(f.active,1)=1' : '';
    $stmt = $db->prepare("SELECT s.service_id, s.service_type, s.audit_date, $name AS service_name FROM services s $join WHERE s.customer_id=? AND COALESCE(s.is_delete,'N') <> 'Y' $active ORDER BY s.service_id");
    $stmt->execute([$customerId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function paymentSchemaFailureMessage(Throwable $error) {
    if ($error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1142, 1143], true)) {
        return 'Payment database upgrade needs ALTER permission. Ask the hosting administrator to grant it, then retry. No payment was saved.';
    }
    return 'Payment database upgrade could not finish. Ask the administrator to check the server error log, then retry. No payment was saved.';
}

function paymentMoveReceipt(PDO $db, array $request, $paymentHasFlow) {
    $activeFlow = $paymentHasFlow ? ' AND NOT EXISTS (SELECT 1 FROM customer_service_flow f WHERE f.service_id = dest.service_id AND f.active = 0)' : '';
    $move = $db->prepare("UPDATE consulting c JOIN services src ON src.service_id = c.service_id
        JOIN invoice_details inv ON inv.invoice_id = ? AND inv.customer_id = src.customer_id AND inv.is_deleted = 'No'
        JOIN services dest ON dest.service_id = inv.service_id AND dest.customer_id = src.customer_id
        SET c.invoice_id = inv.invoice_id, c.service_id = dest.service_id
        WHERE c.consulting_id = ? AND src.service_id = ? AND src.customer_id = ? AND dest.service_id <> src.service_id
        AND COALESCE(c.invoice_id,0) = ? AND COALESCE(c.is_delete,'N') <> 'Y' AND COALESCE(dest.is_delete,'N') <> 'Y'" . $activeFlow);
    $move->execute([$request['invoice_id'], $request['receipt_id'], $request['service_id'], $request['customer_id'], $request['previous_invoice']]);
    if (!$move->rowCount()) throw new InvalidArgumentException('Receipt or invoice changed. Refresh the account.');
}
