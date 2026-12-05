<?php
require_once __DIR__ . '/legacy_invoice_reconciliation.php';

// Return only new links. Saved assignments reserve their invoice balance.
// Unassigned invoices participate as competitors but cannot receive a link
// until their service has been established.
function planReceiptInvoiceLinks(array $data, array $serviceLinks = []) {
    $firms = array_column($data['firms'], 'firm_abbrevation', 'consulting_firm_id');
    $banks = [];
    foreach ($data['banks'] as $bank) {
        if (!empty($bank['firm_ids'])) $banks[legacyInvoiceText($bank['bank_abbr'])][(int)$bank['firm_ids']] = true;
    }
    $owners = [];
    foreach ($data['services'] as $s) {
        if (strtoupper($s['is_delete'] ?? 'N') !== 'Y' && (int)($s['flow_active'] ?? 1)) $owners[$s['service_id']] = $s['customer_id'];
    }
    $invoices = []; $remaining = [];
    foreach ($data['invoices'] as $inv) {
        if (strcasecmp($inv['is_deleted'] ?? 'No', 'No') !== 0) continue;
        $id = (int)$inv['invoice_id'];
        $inv['service_id'] = (int)($serviceLinks[$id] ?? $inv['service_id']);
        $inv['day'] = legacyInvoiceDay($inv['invoice_date']);
        $hints = legacyInvoiceHints($inv['svc_desc']);
        $inv['assignable'] = !$hints['invalid'] && !$hints['mixed'] && isset($owners[$inv['service_id']])
            && (string)$owners[$inv['service_id']] === (string)$inv['customer_id'];
        $invoices[$inv['customer_id']][$id] = $inv;
        $remaining[$id] = legacyInvoiceMoney($inv['total_amount']) ?? 0;
    }
    $open = [];
    foreach ($data['payments'] as $row) {
        $service = $row['service_id'];
        if (!isset($owners[$service]) || strtoupper($row['is_delete'] ?? 'N') === 'Y') continue;
        $p = legacyInvoicePayment($row);
        $saved = $row['invoice_id'] ?? null;
        if ($saved !== null) {
            if (isset($remaining[$saved])) $remaining[$saved] -= $p['cleared'];
            continue;
        }
        if ($p['cleared'] <= 0) continue;
        $open[$p['id']] = $p + ['service' => $service, 'customer' => $owners[$service],
            'memo' => trim(($row['consulting_fees'] ?? '') . ' ' . ($row['consulting_comment'] ?? ''))];
    }
    $groups = []; $links = [];
    foreach ($open as $rid => $p) {
        $candidates = []; $references = []; $near = [];
        $mapped = $banks[$p['bank']] ?? [];
        $clientInvoices = $invoices[$p['customer']] ?? [];
        foreach ($clientInvoices as $id => $inv) {
            $prefix = trim($firms[$inv['firm_id']] ?? '');
            $number = trim($inv['invoice_no']);
            if ($prefix !== '' && $number !== '' && preg_match('~(?<![a-z0-9])' . preg_quote($prefix, '~') . '\s*/\s*' . preg_quote($number, '~') . '(?![a-z0-9])~i', $p['memo'])) $references[] = $id;
            if (count($mapped) !== 1 || !isset($mapped[$inv['firm_id']]) || $p['day'] === null || $inv['day'] === null) continue;
            $gap = $p['day'] - $inv['day'];
            // Another service's close, equal-value invoice contradicts an
            // assignment based solely on the old receipt's service block.
            if ($inv['service_id'] && (string)$inv['service_id'] !== (string)$p['service']
                && !(abs($gap) <= 30 && $remaining[$id] === $p['cleared'])) continue;
            if ($gap < -180 || $gap > 240 || $remaining[$id] < $p['cleared']) continue;
            $candidates[] = $id;
            if ($remaining[$id] === $p['cleared'] && abs($gap) <= 7) $near[] = $id;
        }
        if ($references) {
            if (count($references) !== 1) continue;
            $id = $references[0];
            $inv = $clientInvoices[$id];
            if ($mapped && !isset($mapped[$inv['firm_id']])) continue;
        } else {
            // Unstructured or combined invoice references need review.
            if (preg_match('/\b(?:inv(?:oice)?|bill)\s*(?:no\.?|#)?\s*\d/i', $p['memo'])) continue;
            if (count($near) === 1) {
                $id = $near[0];
                foreach ($candidates as $other) {
                    if ($other !== $id && abs($clientInvoices[$other]['day'] - $p['day']) <= 30) continue 2;
                }
            } elseif (count($candidates) === 1) $id = $candidates[0];
            else continue;
            $inv = $clientInvoices[$id];
        }
        if (!$inv['assignable'] || (string)$inv['service_id'] !== (string)$p['service']) continue;
        $groups[$id][$rid] = (bool)$references;
    }
    foreach ($groups as $id => $receipts) {
        $sum = 0;
        foreach ($receipts as $rid => $referenced) $sum += $open[$rid]['cleared'];
        if ($sum > $remaining[$id]) continue;
        foreach ($receipts as $rid => $referenced) {
            if ($referenced || $sum === $remaining[$id]) $links[$rid] = $id;
        }
    }
    ksort($links);
    return $links;
}
