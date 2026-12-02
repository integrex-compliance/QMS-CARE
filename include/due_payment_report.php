<?php
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
require_once __DIR__ . '/../payment_schema.php';

const DUE_PAYMENT_START = '2024-01-01';

function loadDuePaymentReport(PDO $db, $today) {
    $serviceId = in_array('service_id', paymentTableColumns($db, 'invoice_details'), true) ? 'i.service_id' : 'NULL';
    $hasFlow = paymentHasServiceFlow($db);
    $flowJoin = $hasFlow ? ' LEFT JOIN customer_service_flow f ON f.service_id=s.service_id AND f.customer_id=s.customer_id' : '';
    $name = $hasFlow ? 'f.service_name' : 'NULL';
    // Read both ledgers at the same point in time, including cross-period settlements.
    $db->beginTransaction();
    try {
        $q = $db->prepare("SELECT i.invoice_id, i.customer_id, i.firm_id, i.invoice_no, i.invoice_date, i.svc_desc, i.total_amount,
            c.company_name, cf.firm_abbrevation, s.service_id, s.service_type, $name AS service_name
            FROM invoice_details i JOIN customer_details c ON c.customer_id=i.customer_id
            LEFT JOIN consulting_firm cf ON cf.consulting_firm_id=i.firm_id
            LEFT JOIN services s ON s.service_id=$serviceId AND s.customer_id=i.customer_id
            $flowJoin WHERE i.is_deleted='No' AND COALESCE(c.is_delete,'N')<>'Y' AND COALESCE(s.is_delete,'N')<>'Y'
            AND i.invoice_date<=? ORDER BY i.invoice_date DESC, i.invoice_id DESC");
        $q->execute([$today]);
        $invoices = $q->fetchAll(PDO::FETCH_ASSOC);
        $q = $db->prepare("SELECT p.*, s.customer_id, c.company_name, s.service_type, $name AS service_name
            FROM consulting p JOIN services s ON s.service_id=p.service_id JOIN customer_details c ON c.customer_id=s.customer_id
            $flowJoin WHERE COALESCE(c.is_delete,'N')<>'Y' AND COALESCE(s.is_delete,'N')<>'Y' AND COALESCE(p.is_delete,'N')<>'Y'
            AND (p.consulting_deposit_date<=? OR p.consulting_deposit_date IS NULL)
            ORDER BY p.consulting_deposit_date DESC, p.consulting_id DESC");
        $q->execute([$today]);
        $receipts = $q->fetchAll(PDO::FETCH_ASSOC);
        $active = $hasFlow ? 'f.active' : 'NULL';
        $links = buildLegacyInvoicePlan([
            'invoices' => array_filter($invoices, function ($i) { return !empty($i['service_id']); }),
            'services' => $db->query("SELECT s.service_id,s.customer_id,s.service_type,s.audit_date,s.consulting_firm,$name AS service_name,$active AS flow_active FROM services s $flowJoin WHERE COALESCE(s.is_delete,'N')<>'Y'")->fetchAll(PDO::FETCH_ASSOC),
            'payments' => $receipts,
            'firms' => $db->query('SELECT consulting_firm_id, firm_abbrevation, firm_name FROM consulting_firm')->fetchAll(PDO::FETCH_ASSOC),
            'banks' => $db->query('SELECT bank_abbr, firm_ids FROM consulting_abbrevation')->fetchAll(PDO::FETCH_ASSOC),
        ]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return buildDuePaymentReport($invoices, $receipts, $today, array_column($links['rows'],'status','invoice_id'));
}

function buildDuePaymentReport(array $invoices, array $receipts, $today, array $serviceLinks) {
    $report = ['due'=>[], 'review'=>[], 'old_invoices'=>[], 'old_payments'=>[], 'total'=>0, 'service_totals'=>[]];
    $byId = [];
    foreach ($invoices as $i) {
        if (legacyInvoiceDay($i['invoice_date']) === null || $i['invoice_date'] > $today) continue;
        $i['gross'] = legacyInvoiceMoney($i['total_amount']);
        $i['cash'] = $i['adjustments'] = 0;
        $i['reference'] = trim((string)$i['firm_abbrevation']) === '' ? $i['invoice_no'] : $i['firm_abbrevation'] . '/' . $i['invoice_no'];
        $byId[$i['invoice_id']] = $i;
    }
    $unallocated = []; $conflicts = [];
    foreach ($receipts as $p) {
        $date = $p['consulting_deposit_date'];
        if ($date && $date > $today) continue;
        $money = legacyInvoicePayment($p);
        if (!$money['cash'] && !$money['tds'] && !$money['short'] && !$money['loss']) continue;
        $id = (int)($p['invoice_id'] ?? 0);
        $invoice = $byId[$id] ?? null;
        $valid = $invoice && (string)$invoice['customer_id'] === (string)$p['customer_id']
            && $invoice['service_id'] && (string)$invoice['service_id'] === (string)$p['service_id'];
        $adjustments = $money['tds'] + $money['short'] + $money['loss'];
        if ($valid) {
            $byId[$id]['cash'] += $money['cash'];
            $byId[$id]['adjustments'] += $adjustments;
        } else {
            $unallocated[$p['customer_id']][$p['service_id']] = true;
            if ($invoice) $conflicts[$id] = true;
        }
        if (legacyInvoiceDay($date) !== null && $date < DUE_PAYMENT_START) {
            $p['cash'] = $money['cash'];
            $p['adjustments'] = $adjustments;
            $p['invoice_id'] = $valid ? $id : null;
            $p['reference'] = $valid ? $invoice['reference'] : '';
            $report['old_payments'][] = $p;
        }
    }
    foreach ($byId as $i) {
        $i['due'] = $i['gross'] === null ? null : max(0, $i['gross'] - $i['cash'] - $i['adjustments']);
        $i['reason'] = '';
        $cancelled = preg_match('/\b(cancel(?:led|ed)?|void(?:ed)?|dummy|test invoice)\b/i', $i['svc_desc'] ?? '');
        if ($cancelled) $i['reason'] = 'Cancelled / void';
        elseif ($i['gross'] === null) $i['reason'] = 'Check invoice amount';
        elseif (!$i['service_id']) $i['reason'] = 'Service unlinked';
        elseif (($serviceLinks[$i['invoice_id']] ?? '') === 'linked_review' && $i['due'] > 0) $i['reason'] = 'Check service link';
        elseif (isset($conflicts[$i['invoice_id']])) $i['reason'] = 'Check receipt link';
        elseif (isset($unallocated[$i['customer_id']][$i['service_id']]) && $i['due'] > 0) $i['reason'] = 'Receipts to allocate';
        if ($i['invoice_date'] < DUE_PAYMENT_START) {
            $report['old_invoices'][] = $i;
        } elseif (!$cancelled && ($i['due'] === null || $i['due'] > 0)) {
            if ($i['reason'] !== '') {
                $report['review'][] = $i;
            } else {
                $report['due'][] = $i;
                $report['total'] += $i['due'];
                $sid = $i['service_id'];
                $report['service_totals'][$sid] = ($report['service_totals'][$sid] ?? 0) + $i['due'];
            }
        }
    }
    return $report;
}
