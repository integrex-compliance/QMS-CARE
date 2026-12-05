<?php
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
require_once __DIR__ . '/../payment_schema.php';
require_once __DIR__ . '/../service_payment_mapping.php';

const DUE_PAYMENT_START = '2024-01-01';

/**
 * Read the ledger and work out what every client owes.
 *
 * The money is judged per service: a service that has been invoiced and only
 * partly paid shows what is still outstanding, and money received but not yet
 * attached to an invoice still reduces that balance.
 */
function loadDuePaymentReport(PDO $db, $today) {
    $ledger = paymentLedgerSnapshot($db);
    $invoiceMap = paymentMapInvoiceServices($ledger);
    $services = paymentEffectiveServices($ledger, $invoiceMap);
    $receiptMap = paymentMapReceiptInvoices($ledger, $services);
    return buildDuePaymentReport($ledger, $invoiceMap, $receiptMap, $today);
}

/** Firm and number shown as the invoice reference. */
function paymentInvoiceReference(array $invoice, array $firms) {
    $prefix = '';
    foreach ($firms as $firm) {
        if ((string)($firm['consulting_firm_id'] ?? '') !== (string)($invoice['firm_id'] ?? '')) continue;
        $prefix = trim((string)($firm['firm_abbrevation'] ?? ''));
        break;
    }
    $number = trim((string)($invoice['invoice_no'] ?? ''));
    if ($prefix === '' && $number === '') return '';
    return $prefix === '' ? $number : $prefix . '/' . $number;
}

/**
 * Make sure a service has a balance row. An invoice or receipt can point at a
 * service that was deleted later; the money still has to be shown.
 */
function paymentServiceBucket(array &$services, $sid) {
    if (isset($services[$sid])) return;
    $services[$sid] = ['service_id' => $sid, 'customer_id' => '', 'company_name' => '',
        'service_type' => '', 'service_name' => '', 'audit_date' => '',
        'invoices' => [], 'receipts' => [], 'invoiced' => 0, 'received' => 0,
        'adjustments' => 0, 'due' => 0, 'credit' => 0, 'oldest_invoice' => null,
        'newest_invoice' => null, 'inactive' => true];
}

/**
 * Book every receipt against the service it belongs to and spread it over the
 * invoices of that service, oldest invoice first. Receipts already attached to
 * an invoice stay on that invoice.
 *
 * @return array<int,array> service id => balance row
 */
function paymentServiceBalances(array $ledger, array $invoiceService, array $receiptInvoice, $today = null) {
    $services = [];
    foreach ($ledger['services'] as $service) {
        $sid = (int)$service['service_id'];
        $services[$sid] = ['service_id' => $sid, 'customer_id' => (string)$service['customer_id'],
            'company_name' => (string)($service['company_name'] ?? ''),
            'service_type' => (string)($service['service_type'] ?? ''),
            'service_name' => (string)($service['service_name'] ?? ''),
            'audit_date' => (string)($service['audit_date'] ?? ''),
            'invoices' => [], 'receipts' => [], 'invoiced' => 0, 'received' => 0,
            'adjustments' => 0, 'due' => 0, 'credit' => 0, 'oldest_invoice' => null, 'newest_invoice' => null];
    }
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        $iid = (int)$invoice['invoice_id'];
        $sid = (int)($invoiceService[$iid] ?? 0);
        if (!$sid) continue;
        // An invoice dated in the future has not been raised yet, so it is not
        // part of the balance. It is listed for verification instead.
        if ($today !== null && (string)$invoice['invoice_date'] > $today) continue;
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '') ?? 0;
        paymentServiceBucket($services, $sid);
        $services[$sid]['invoices'][$iid] = ['invoice_id' => $iid,
            'invoice_date' => (string)$invoice['invoice_date'],
            'day' => paymentRealDay($invoice['invoice_date'] ?? ''),
            'gross' => $gross, 'cash' => 0, 'adjustments' => 0, 'due' => 0, 'excess' => 0,
            'reference' => paymentInvoiceReference($invoice, $ledger['firms']),
            'description' => (string)($invoice['svc_desc'] ?? '')];
        $services[$sid]['invoiced'] += $gross;
    }
    foreach ($ledger['receipts'] as $row) {
        if (paymentIsDeleted($row['is_delete'] ?? 'N')) continue;
        $sid = (int)$row['service_id'];
        if (!$sid) continue;
        $money = legacyInvoicePayment($row);
        $money['day'] = paymentRealDay($row['consulting_deposit_date'] ?? '');
        if (!$money['cash'] && !$money['tds'] && !$money['short'] && !$money['loss']) continue;
        // A payment dated in the future has not arrived yet. It must not make a
        // balance look smaller, so it is left out of the balance.
        $depositDate = (string)($row['consulting_deposit_date'] ?? '');
        if ($today !== null && $depositDate !== '' && $depositDate > $today) continue;
        // A receipt that already names its invoice keeps that invoice. The
        // suggested link is only used when nothing was chosen yet.
        $linkedInvoice = (int)($row['invoice_id'] ?? 0);
        if (!$linkedInvoice) $linkedInvoice = (int)($receiptInvoice[(int)$row['consulting_id']] ?? 0);
        paymentServiceBucket($services, $sid);
        $services[$sid]['receipts'][] = ['receipt_id' => (int)$row['consulting_id'],
            'day' => $money['day'], 'cash' => $money['cash'], 'tds' => $money['tds'],
            'short' => $money['short'], 'loss' => $money['loss'], 'cleared' => $money['cleared'],
            'invoice_id' => $linkedInvoice ?: null,
            'deposit_date' => (string)($row['consulting_deposit_date'] ?? ''),
            'instrument' => (string)($row['consulting_chque_details'] ?? '')];
        $services[$sid]['received'] += $money['cash'];
        $services[$sid]['adjustments'] += $money['tds'] + $money['short'] + $money['loss'];
    }
    foreach ($services as $sid => &$service) {
        uksort($service['invoices'], function ($a, $b) use ($service) {
            $dayA = $service['invoices'][$a]['day'] ?? PHP_INT_MAX;
            $dayB = $service['invoices'][$b]['day'] ?? PHP_INT_MAX;
            return ($dayA <=> $dayB) ?: ($a <=> $b);
        });
        // A receipt that already names its invoice stays on that invoice. A
        // receipt without a link is spread over the service's invoices, oldest
        // first. Money paid beyond one invoice is carried to the next invoice
        // of the same service instead of being lost.
        $spare = [];
        foreach ($service['receipts'] as $receipt) {
            $iid = $receipt['invoice_id'];
            if ($iid && isset($service['invoices'][$iid])) {
                $service['invoices'][$iid]['cash'] += $receipt['cash'];
                $service['invoices'][$iid]['adjustments'] += $receipt['tds'] + $receipt['short'] + $receipt['loss'];
            } else {
                $spare[] = $receipt;
            }
        }
        $poolCash = 0; $poolAdjustments = 0;
        foreach ($service['invoices'] as $iid => &$invoice) {
            $applied = $invoice['cash'] + $invoice['adjustments'];
            if ($applied <= $invoice['gross']) { unset($invoice); continue; }
            // The invoice is over paid. Take the surplus back and carry it to
            // the invoices that are still open.
            $excess = $applied - $invoice['gross'];
            $take = min($invoice['adjustments'], $excess);
            $invoice['adjustments'] -= $take;
            $excess -= $take;
            $poolAdjustments += $take;
            $take = min($invoice['cash'], $excess);
            $invoice['cash'] -= $take;
            $excess -= $take;
            $poolCash += $take;
            unset($invoice);
        }
        usort($spare, function ($a, $b) {
            return (($a['day'] ?? PHP_INT_MAX) <=> ($b['day'] ?? PHP_INT_MAX)) ?: ($a['receipt_id'] <=> $b['receipt_id']);
        });
        $book = function (&$service, $cash, $adjustments) {
            foreach ($service['invoices'] as $iid => &$invoice) {
                if ($cash <= 0 && $adjustments <= 0) break;
                $need = $invoice['gross'] - $invoice['cash'] - $invoice['adjustments'];
                if ($need <= 0) continue;
                $take = min($cash, $need);
                $invoice['cash'] += $take;
                $cash -= $take;
                $need -= $take;
                if ($need > 0 && $adjustments > 0) {
                    $takeAdjustments = min($adjustments, $need);
                    $invoice['adjustments'] += $takeAdjustments;
                    $adjustments -= $takeAdjustments;
                }
            }
            unset($invoice);
        };
        foreach ($spare as $receipt) {
            $book($service, $receipt['cash'], $receipt['tds'] + $receipt['short'] + $receipt['loss']);
        }
        if ($poolCash > 0 || $poolAdjustments > 0) $book($service, $poolCash, $poolAdjustments);
        foreach ($service['invoices'] as $iid => &$invoice) {
            $invoice['due'] = max(0, $invoice['gross'] - $invoice['cash'] - $invoice['adjustments']);
            $invoice['excess'] = max(0, $invoice['cash'] + $invoice['adjustments'] - $invoice['gross']);
            $invoice['period'] = $invoice['invoice_date'] !== '' && $invoice['invoice_date'] < DUE_PAYMENT_START ? 'older' : 'current';
            if ($invoice['invoice_date'] !== '') {
                if ($service['oldest_invoice'] === null || $invoice['invoice_date'] < $service['oldest_invoice']) $service['oldest_invoice'] = $invoice['invoice_date'];
                if ($service['newest_invoice'] === null || $invoice['invoice_date'] > $service['newest_invoice']) $service['newest_invoice'] = $invoice['invoice_date'];
            }
            unset($invoice);
        }
        $service['due'] = 0;
        $service['credit'] = max(0, $service['received'] + $service['adjustments'] - $service['invoiced']);
        // Money still owed on today's invoices and money still owed on the
        // pre-2024 books are kept apart so neither hides the other.
        $service['current_due'] = 0;
        $service['older_due'] = 0;
        foreach ($service['invoices'] as $invoice) {
            if ($invoice['period'] === 'older') $service['older_due'] += $invoice['due'];
            else $service['current_due'] += $invoice['due'];
        }
        $service['due'] = $service['current_due'] + $service['older_due'];
        $service['invoice_count'] = count($service['invoices']);
        $service['receipt_count'] = count($service['receipts']);
    }
    unset($service);
    return $services;
}

/**
 * Build the report the due payment page shows.
 *
 * @return array{due: array, review: array, unmapped: array, unallocated: array,
 *               old_invoices: array, old_payments: array, total: int, service_totals: array, suggestions: array}
 */
function buildDuePaymentReport(array $ledger, array $invoiceMap, array $receiptMap, $today) {
    $report = ['due' => [], 'older' => [], 'review' => [], 'unmapped' => [], 'unallocated' => [],
        'old_invoices' => [], 'old_payments' => [], 'total' => 0, 'older_total' => 0,
        'unmapped_total' => 0, 'unmapped_older_total' => 0, 'unallocated_total' => 0,
        'service_totals' => [], 'suggestions' => ['invoices' => 0, 'receipts' => 0]];

    $balances = paymentServiceBalances($ledger, paymentEffectiveServices($ledger, $invoiceMap), $receiptMap['links'], $today);

    foreach ($balances as $sid => $balance) {
        if ($balance['current_due'] > 0) {
            $report['due'][] = $balance;
            $report['total'] += $balance['current_due'];
            $report['service_totals'][$sid] = $balance['current_due'];
        }
        if ($balance['older_due'] > 0) {
            $report['older'][] = $balance;
            $report['older_total'] += $balance['older_due'];
        }
    }
    usort($report['due'], function ($a, $b) {
        return ($b['current_due'] <=> $a['current_due']) ?: (strcmp((string)$a['company_name'], (string)$b['company_name']));
    });
    usort($report['older'], function ($a, $b) {
        return ($b['older_due'] <=> $a['older_due']) ?: (strcmp((string)$a['company_name'], (string)$b['company_name']));
    });

    // Invoices that no service owns yet. Their money is shown so it cannot go
    // missing, and the engine's suggestion is offered with them.
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        $iid = (int)$invoice['invoice_id'];
        if ((int)($invoice['service_id'] ?? 0)) continue;
        $row = $invoiceMap['rows'][$iid] ?? null;
        // A cancelled, empty or undated invoice is not money anyone owes.
        if ($row && in_array($row['status'], ['auto_link', 'excluded'], true)) continue;
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '');
        if ($gross === null || $gross <= 0) continue;
        $day = paymentRealDay($invoice['invoice_date'] ?? '');
        if ($day === null || $invoice['invoice_date'] > $today) continue;
        $suggestion = null;
        if ($row && !empty($row['candidates'])) {
            $best = $row['candidates'][0];
            $suggestion = ['service_id' => $best['service_id'], 'gap' => $best['gap']];
        }
        $entry = ['invoice_id' => $iid, 'customer_id' => (string)$invoice['customer_id'],
            'company_name' => (string)($invoice['company_name'] ?? ''), 'service_id' => null,
            'invoice_date' => (string)$invoice['invoice_date'], 'gross' => $gross, 'due' => $gross,
            'reference' => paymentInvoiceReference($invoice, $ledger['firms']),
            'description' => (string)($invoice['svc_desc'] ?? ''),
            'reason' => ($row['reasons'][0] ?? 'Service unlinked'),
            'suggestion' => $suggestion];
        $report['unmapped'][] = $entry;
        if ($invoice['invoice_date'] < DUE_PAYMENT_START) {
            $report['old_invoices'][] = $entry;
            $report['unmapped_older_total'] += $gross;
        } else {
            $report['unmapped_total'] += $gross;
        }
    }
    usort($report['unmapped'], function ($a, $b) { return strcmp($b['invoice_date'], $a['invoice_date']); });

    // Every invoice raised before the cut-off, mapped or not.
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        if ($invoice['invoice_date'] >= DUE_PAYMENT_START) continue;
        $iid = (int)$invoice['invoice_id'];
        $row = $invoiceMap['rows'][$iid] ?? null;
        if ($row && in_array($row['status'], ['auto_link', 'excluded'], true)) continue;
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '');
        if ($gross === null || $gross <= 0) continue;
        if (paymentRealDay($invoice['invoice_date'] ?? '') === null) continue;
        $report['old_invoices'][] = ['invoice_id' => $iid, 'customer_id' => (string)$invoice['customer_id'],
            'company_name' => (string)($invoice['company_name'] ?? ''),
            'service_id' => (int)($invoice['service_id'] ?? 0) ?: null,
            'invoice_date' => (string)$invoice['invoice_date'], 'gross' => $gross,
            'reference' => paymentInvoiceReference($invoice, $ledger['firms']),
            'description' => (string)($invoice['svc_desc'] ?? ''),
            'reason' => ($row['reasons'][0] ?? 'Service unlinked'), 'suggestion' => null];
    }

    // Receipts that carry money but are not attached to an invoice.
    foreach ($ledger['receipts'] as $row) {
        if (paymentIsDeleted($row['is_delete'] ?? 'N')) continue;
        $money = legacyInvoicePayment($row);
        if (!$money['cleared']) continue;
        $date = (string)($row['consulting_deposit_date'] ?? '');
        if ($date === '') continue;
        $rid = (int)$row['consulting_id'];
        $future = $date > $today;
        if ((int)($row['invoice_id'] ?? 0)) continue;
        $entry = ['receipt_id' => $rid, 'service_id' => (int)$row['service_id'],
            'customer_id' => (string)($row['customer_id'] ?? ''),
            'company_name' => (string)($row['company_name'] ?? ''),
            'deposit_date' => $date, 'cleared' => $money['cleared'], 'cash' => $money['cash'],
            'adjustments' => $money['tds'] + $money['short'] + $money['loss'],
            'instrument' => (string)($row['consulting_chque_details'] ?? ''),
            'suggestion' => null, 'reason' => $future ? 'Payment date is in the future' : ''];
        if ($future) {
            // It has not arrived yet, so it is not part of the balance, but it
            // is still shown so the row is never lost.
            $report['unallocated'][] = $entry;
            continue;
        }
        $decision = $receiptMap['rows'][$rid] ?? null;
        if ($decision) {
            $entry['reason'] = ($decision['reasons'][0] ?? '');
            if ($decision['status'] === 'auto_link') $entry['suggestion'] = ['invoice_id' => $decision['invoice_id'], 'gap' => $decision['gap']];
        }
        $report['unallocated'][] = $entry;
        $report['unallocated_total'] += $money['cleared'];
        if ($date < DUE_PAYMENT_START) {
            $report['old_payments'][] = $entry + ['invoice_id' => null, 'reference' => ''];
        }
    }
    usort($report['unallocated'], function ($a, $b) { return strcmp($b['deposit_date'], $a['deposit_date']); });

    // Invoices whose service could not be decided on its own, and invoices
    // dated in the future.
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        $iid = (int)$invoice['invoice_id'];
        $row = $invoiceMap['rows'][$iid] ?? null;
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '');
        if ($gross === null || $gross <= 0) continue;
        if (paymentRealDay($invoice['invoice_date'] ?? '') === null) continue;
        $future = (string)$invoice['invoice_date'] > $today;
        if (!$future && (!$row || !in_array($row['status'], ['review', 'linked_review'], true))) continue;
        $report['review'][] = ['invoice_id' => $iid, 'customer_id' => (string)$invoice['customer_id'],
            'company_name' => (string)($invoice['company_name'] ?? ''),
            'service_id' => (int)($invoice['service_id'] ?? 0) ?: null,
            'invoice_date' => (string)$invoice['invoice_date'], 'gross' => $gross,
            'reference' => paymentInvoiceReference($invoice, $ledger['firms']),
            'description' => (string)($invoice['svc_desc'] ?? ''),
            'reason' => $future ? 'Invoice date is in the future' : ($row['reasons'][0] ?? 'Needs a decision')];
    }
    usort($report['review'], function ($a, $b) { return strcmp($b['invoice_date'], $a['invoice_date']); });

    $report['suggestions']['invoices'] = count($invoiceMap['links']);
    $report['suggestions']['receipts'] = count($receiptMap['links']);
    return $report;
}
