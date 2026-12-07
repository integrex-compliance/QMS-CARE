<?php
require_once __DIR__ . '/legacy_invoice_reconciliation.php';
// Read-only client ledger.
//
// Money is kept in two streams that are never added together by accident:
//   - consultancy payments, recorded against a service in the consulting table
//   - external party payments, recorded in the certification body table
// Client invoices are settled by consultancy receipts and adjustments.
function clientLedgerMoney($value) {
    return is_numeric($value) ? (int) round((float) $value * 100) : 0;
}

/** Label of a service, e.g. "ISO 9001 · CA". */
function clientLedgerServiceLabel(array $service) {
    $type = trim((string) ($service['service_type'] ?? ''));
    $name = trim((string) ($service['service_name'] ?? ''));
    if ($name !== '' && $type !== '' && strcasecmp($name, $type) !== 0) return $name . ' · ' . $type;
    return $name !== '' ? $name : $type;
}

function buildClientLedger(array $services, array $consulting, array $certification, array $invoices, array $invoiceServices = []) {
    $totals = ['amount' => 0, 'received' => 0, 'tds' => 0, 'short' => 0, 'loss' => 0, 'invoiced' => 0];
    // The two payment streams, each measured on its own.
    $consultingTotals = ['amount' => 0, 'received' => 0, 'tds' => 0, 'short' => 0, 'loss' => 0];
    $externalTotals = ['amount' => 0, 'received' => 0];
    $groups = [];
    $entries = [];
    $missingAmounts = 0;
    foreach ($services as $service) {
        if (strtoupper($service['is_delete'] ?? 'N') === 'Y') continue;
        $groups[(string) $service['service_id']] = array_merge($totals, [
            'id' => $service['service_id'], 'label' => clientLedgerServiceLabel($service),
            'created' => $service['created_at'] ?? '', 'consulting' => 0, 'cb' => 0,
            'consulting_received' => 0, 'cb_received' => 0,
            'invoice_count' => 0, 'invoice_total' => 0,
        ]);
    }
    foreach (['Consulting' => $consulting, 'CB' => $certification] as $kind => $rows) {
        foreach ($rows as $row) {
            $id = (string) $row['service_id'];
            if (!isset($groups[$id]) || strtoupper($row['is_delete'] ?? 'N') === 'Y') continue;
            $isConsulting = $kind === 'Consulting';
            $label = trim($row[$isConsulting ? 'consulting_fees' : 'contract_details'] ?? '');
            $amountValue = $row[$isConsulting ? 'consulting_amount_decided' : 'amount_decided'] ?? '';
            $amount = clientLedgerMoney($amountValue);
            $received = clientLedgerMoney($row[$isConsulting ? 'consulting_payment_received' : 'payment_received'] ?? 0);
            $tds = $short = $loss = 0;
            $legacyAdjustment = false;
            if ($isConsulting) {
                $payment = legacyInvoicePayment($row);
                $received = $payment['cash'];
                $tds = $payment['tds'];
                $short = $payment['short'];
                $loss = $payment['loss'];
                $amount = $payment['decided'];
                $legacyAdjustment = !$received && ($tds || $short || $loss) && !$amount;
            }
            if (!$legacyAdjustment && !is_numeric($amountValue) && ($label !== '' || $received !== 0)) $missingAmounts++;
            $group = &$groups[$id];
            $group[$isConsulting ? 'consulting' : 'cb'] += $amount;
            if ($isConsulting) {
                foreach (['amount' => $amount, 'received' => $received, 'tds' => $tds, 'short' => $short, 'loss' => $loss] as $key => $value) $group[$key] += $value;
                $consultingTotals['amount'] += $amount;
                $consultingTotals['received'] += $received;
                $consultingTotals['tds'] += $tds;
                $consultingTotals['short'] += $short;
                $consultingTotals['loss'] += $loss;
                $group['consulting_received'] += $received;
            } else {
                $externalTotals['amount'] += $amount;
                $externalTotals['received'] += $received;
                $group['cb_received'] += $received;
            }
            $base = ['service' => $group['label'] . ' #' . $id, 'category' => $kind, 'description' => $label];
            if ($amount !== 0) {
                $entries[] = array_merge($base, ['date' => substr($group['created'], 0, 10), 'type' => 'Amount decided', 'debit' => $amount, 'credit' => 0, 'instrument' => '']);
            }
            $date = $row[$isConsulting ? 'consulting_deposit_date' : 'deposit_date'] ?? '';
            $instrument = trim(($row[$isConsulting ? 'consulting_chque_details' : 'check_details'] ?? '') . ' ' . ($row[$isConsulting ? 'bank_ac' : 'bank_account'] ?? ''));
            foreach (['Payment received' => $received, 'TDS deducted' => $tds, 'Short settlement' => $short, 'Bad debt / loss' => $loss] as $type => $value) {
                if ($value !== 0) $entries[] = array_merge($base, ['date' => $date, 'type' => $type, 'debit' => 0, 'credit' => $value, 'instrument' => $instrument]);
            }
            unset($group);
        }
    }
    foreach ($groups as &$group) {
        $group['balance'] = $group['amount'] - $group['received'] - $group['tds'] - $group['short'] - $group['loss'];
    }
    unset($group);
    $activeInvoices = [];
    $unallocated = ['count' => 0, 'amount' => 0];
    foreach ($invoices as $invoice) {
        if (isset($invoice['is_deleted']) && strcasecmp($invoice['is_deleted'], 'No') !== 0) continue;
        $totals['invoiced'] += clientLedgerMoney($invoice['total_amount']);
        $invoiceId = (int)($invoice['invoice_id'] ?? 0);
        $service = $invoiceServices[$invoiceId] ?? null;
        $savedId = (int) ($invoice['service_id'] ?? 0);
        if ($savedId && isset($groups[(string) $savedId]) && (!$service || !empty($service['suggested']) || (int) $service['service_id'] !== $savedId)) {
            $service = ['service_id' => $savedId, 'label' => $groups[(string) $savedId]['label']];
        }
        if ($service && !isset($groups[(string) ($service['service_id'] ?? '')])) {
            $service = null;
        }
        $invoice['service_id'] = $service['service_id'] ?? null;
        $invoice['service_label'] = $service['label'] ?? '';
        $invoice['service_suggested'] = (bool) ($service['suggested'] ?? false);
        $activeInvoices[] = $invoice;
        if ($service && isset($groups[(string) $service['service_id']])) {
            $groups[(string) $service['service_id']]['invoice_count']++;
            $groups[(string) $service['service_id']]['invoice_total'] += clientLedgerMoney($invoice['total_amount']);
        } else {
            $unallocated['count']++;
            $unallocated['amount'] += clientLedgerMoney($invoice['total_amount']);
        }
    }
    foreach ($groups as &$group) {
        $group['net'] = $group['invoice_total'] - $group['received'] - $group['tds'] - $group['short'] - $group['loss'];
        $group['due'] = max(0, $group['net']);
    }
    unset($group);
    foreach ($entries as $index => &$entry) {
        $date = substr((string) $entry['date'], 0, 10);
        $parts = explode('-', $date);
        $entry['date'] = count($parts) === 3 && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]) ? $date : '';
        $entry['order'] = $index;
    }
    unset($entry);
    usort($entries, function ($a, $b) {
        return strcmp($a['date'] ?: '9999-12-31', $b['date'] ?: '9999-12-31') ?: ($a['order'] <=> $b['order']);
    });
    $balances = ['Consulting' => 0, 'CB' => 0];
    foreach ($entries as &$entry) {
        $balances[$entry['category']] += $entry['debit'] - $entry['credit'];
        $entry['balance'] = $balances[$entry['category']];
    }
    unset($entry);

    // Each stream on its own.
    $consultingTotals['balance'] = $consultingTotals['amount'] - $consultingTotals['received']
        - $consultingTotals['tds'] - $consultingTotals['short'] - $consultingTotals['loss'];
    $externalTotals['balance'] = $externalTotals['amount'] - $externalTotals['received'];

    $totals = $consultingTotals + ['invoiced' => $totals['invoiced']];
    $clientBalance = $totals['invoiced'] - $totals['received'] - $totals['tds'] - $totals['short'] - $totals['loss'];
    $totals['pending'] = max(0, $clientBalance);
    $totals['advance'] = max(0, -$clientBalance);
    $consultingTotals['pending'] = max(0, $consultingTotals['balance']);
    $consultingTotals['advance'] = max(0, -$consultingTotals['balance']);
    $externalTotals['pending'] = max(0, $externalTotals['balance']);
    $externalTotals['advance'] = max(0, -$externalTotals['balance']);

    return ['totals' => $totals, 'consulting_totals' => $consultingTotals, 'external_totals' => $externalTotals,
        'unallocated' => $unallocated, 'services' => $groups, 'entries' => $entries, 'invoices' => $activeInvoices, 'missingAmounts' => $missingAmounts];
}

function loadClientLedger(PDO $db, $customerId, array $invoices, array $invoiceServices = []) {
    $stmt = $db->prepare("SELECT * FROM services WHERE customer_id = ? AND COALESCE(is_delete, 'N') <> 'Y'");
    $stmt->execute([$customerId]);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $rows = [];
    foreach (['consulting', 'certification_body'] as $table) {
        $stmt = $db->prepare("SELECT c.* FROM $table c INNER JOIN services s ON s.service_id = c.service_id WHERE s.customer_id = ? AND COALESCE(s.is_delete, 'N') <> 'Y' AND COALESCE(c.is_delete, 'N') <> 'Y'");
        $stmt->execute([$customerId]);
        $rows[$table] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return buildClientLedger($services, $rows['consulting'], $rows['certification_body'], $invoices, $invoiceServices);
}
