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
            'created_at' => (string)($service['created_at'] ?? ''),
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
        $depositDate = substr((string)($row['consulting_deposit_date'] ?? ''), 0, 10);
        paymentServiceBucket($services, $sid);
        $agreementDate = substr((string)($services[$sid]['created_at'] ?? ''), 0, 10);
        if (paymentRecordedDecision($row, $money) !== null && ($today === null || $agreementDate <= $today)) {
            $services[$sid]['decided'] = ($services[$sid]['decided'] ?? 0) + $money['decided'];
            if (paymentRealDay($agreementDate) !== null && $agreementDate < DUE_PAYMENT_START) {
                $services[$sid]['older_decided'] = ($services[$sid]['older_decided'] ?? 0) + $money['decided'];
            }
        }
        if ($today !== null && $depositDate > $today) continue;
        $services[$sid]['received'] += $money['cash'];
        if ($money['cleared'] <= 0) continue;
        // A receipt that already names its invoice keeps that invoice. The
        // suggested link is only used when nothing was chosen yet.
        $linkedInvoice = (int)($row['invoice_id'] ?? 0);
        if (!$linkedInvoice) $linkedInvoice = (int)($receiptInvoice[(int)$row['consulting_id']] ?? 0);
        $services[$sid]['receipts'][] = ['receipt_id' => (int)$row['consulting_id'],
            'day' => $money['day'], 'cash' => $money['cash'], 'tds' => $money['tds'],
            'short' => $money['short'], 'loss' => $money['loss'], 'cleared' => $money['cleared'],
            'invoice_id' => $linkedInvoice ?: null,
            'deposit_date' => (string)($row['consulting_deposit_date'] ?? ''),
            'instrument' => (string)($row['consulting_chque_details'] ?? '')];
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
        // first. Money paid beyond one invoice is carried to the invoices that
        // are still open. Money that no invoice can take stays with the receipt
        // that brought it in: that part is an excess payment.
        $spare = [];
        foreach ($service['receipts'] as $ri => $receipt) {
            $service['receipts'][$ri]['applied'] = 0;
            $service['receipts'][$ri]['invoices'] = [];
            $iid = $receipt['invoice_id'];
            if ($iid && isset($service['invoices'][$iid])) {
                $adjustments = $receipt['tds'] + $receipt['short'] + $receipt['loss'];
                $service['invoices'][$iid]['cash'] += $receipt['cash'];
                $service['invoices'][$iid]['adjustments'] += $adjustments;
                // Remember whose money sits on the invoice so that the surplus
                // can be handed back to the right receipt.
                $service['invoices'][$iid]['sources'][$ri] = ['cash' => $receipt['cash'],
                    'adjustments' => $adjustments];
            } else {
                $spare[] = $ri;
            }
        }
        // An invoice that is over paid gives the surplus back. The money keeps
        // the name of the receipt that brought it in.
        $carry = [];
        $carryOrder = [];
        $spill = function (&$sources, $kind, $amount) use (&$carry, &$carryOrder) {
            foreach (array_reverse(array_keys($sources)) as $ri) {
                if ($amount <= 0) break;
                $have = (int)($sources[$ri][$kind] ?? 0);
                if ($have <= 0) continue;
                $take = min($have, $amount);
                $sources[$ri][$kind] -= $take;
                $amount -= $take;
                if (!isset($carry[$ri])) { $carry[$ri] = ['cash' => 0, 'adjustments' => 0]; $carryOrder[] = $ri; }
                $carry[$ri][$kind] += $take;
            }
        };
        foreach ($service['invoices'] as $iid => &$invoice) {
            $applied = $invoice['cash'] + $invoice['adjustments'];
            if ($applied <= $invoice['gross']) { unset($invoice); continue; }
            // The invoice is over paid. Take the surplus back and carry it to
            // the invoices that are still open.
            $excess = $applied - $invoice['gross'];
            $take = min($invoice['adjustments'], $excess);
            $invoice['adjustments'] -= $take;
            $excess -= $take;
            $spill($invoice['sources'], 'adjustments', $take);
            $take = min($invoice['cash'], $excess);
            $invoice['cash'] -= $take;
            $excess -= $take;
            $spill($invoice['sources'], 'cash', $take);
            unset($invoice);
        }
        // Money that stayed on its invoice belongs to the receipt that put it
        // there.
        foreach ($service['invoices'] as $iid => &$invoice) {
            foreach (($invoice['sources'] ?? []) as $ri => $parts) {
                $amount = $parts['cash'] + $parts['adjustments'];
                $service['receipts'][$ri]['applied'] += $amount;
                $service['receipts'][$ri]['invoices'][$iid] = ($service['receipts'][$ri]['invoices'][$iid] ?? 0) + $amount;
            }
            unset($invoice['sources']);
            unset($invoice);
        }
        usort($spare, function ($a, $b) use ($service) {
            $dayA = $service['receipts'][$a]['day'] ?? PHP_INT_MAX;
            $dayB = $service['receipts'][$b]['day'] ?? PHP_INT_MAX;
            return ($dayA <=> $dayB) ?: ($service['receipts'][$a]['receipt_id'] <=> $service['receipts'][$b]['receipt_id']);
        });
        $book = function (&$service, $cash, $adjustments) {
            $applied = 0;
            $placed = [];
            $placedCash = [];
            $placedAdjustments = [];
            foreach ($service['invoices'] as $iid => &$invoice) {
                if ($cash <= 0 && $adjustments <= 0) break;
                $need = $invoice['gross'] - $invoice['cash'] - $invoice['adjustments'];
                if ($need <= 0) continue;
                $take = min($cash, $need);
                $invoice['cash'] += $take;
                $cash -= $take;
                $need -= $take;
                $applied += $take;
                $placed[$iid] = ($placed[$iid] ?? 0) + $take;
                $placedCash[$iid] = ($placedCash[$iid] ?? 0) + $take;
                if ($need > 0 && $adjustments > 0) {
                    $takeAdjustments = min($adjustments, $need);
                    $invoice['adjustments'] += $takeAdjustments;
                    $adjustments -= $takeAdjustments;
                    $applied += $takeAdjustments;
                    $placed[$iid] += $takeAdjustments;
                    $placedAdjustments[$iid] = ($placedAdjustments[$iid] ?? 0) + $takeAdjustments;
                }
            }
            unset($invoice);
            return ['applied' => $applied, 'placed' => $placed,
                'cash' => $placedCash, 'adjustments' => $placedAdjustments];
        };
        foreach ($spare as $ri) {
            $receipt = $service['receipts'][$ri];
            $booked = $book($service, $receipt['cash'], $receipt['tds'] + $receipt['short'] + $receipt['loss']);
            $service['receipts'][$ri]['applied'] += $booked['applied'];
            foreach ($booked['placed'] as $iid => $amount) {
                $service['receipts'][$ri]['invoices'][$iid] = ($service['receipts'][$ri]['invoices'][$iid] ?? 0) + $amount;
            }
        }
        // The surplus of the over paid invoices is placed last, as it always
        // was. It is placed as one pool so the order the money lands in does
        // not change, and every rupee of it is then given back to the receipt
        // that brought it in.
        if ($carry) {
            $poolCash = 0;
            $poolAdjustments = 0;
            foreach ($carry as $parts) { $poolCash += $parts['cash']; $poolAdjustments += $parts['adjustments']; }
            $booked = $book($service, $poolCash, $poolAdjustments);
            // The money is handed back in the order the receipts brought it in,
            // oldest first, so that the oldest money is the money that settles
            // an invoice.
            $cashQueue = [];
            $adjustmentQueue = [];
            foreach ($carryOrder as $ri) {
                if ($carry[$ri]['cash'] > 0) $cashQueue[] = ['ri' => $ri, 'amount' => $carry[$ri]['cash']];
                if ($carry[$ri]['adjustments'] > 0) $adjustmentQueue[] = ['ri' => $ri, 'amount' => $carry[$ri]['adjustments']];
            }
            $credit = function (array &$queue, $amount, $iid) use (&$service) {
                foreach ($queue as $index => $entry) {
                    if ($amount <= 0) break;
                    $take = min($entry['amount'], $amount);
                    $queue[$index]['amount'] -= $take;
                    $amount -= $take;
                    $ri = $entry['ri'];
                    $service['receipts'][$ri]['applied'] += $take;
                    $service['receipts'][$ri]['invoices'][$iid] = ($service['receipts'][$ri]['invoices'][$iid] ?? 0) + $take;
                }
            };
            foreach ($service['invoices'] as $iid => $invoice) {
                if (!empty($booked['cash'][$iid])) $credit($cashQueue, $booked['cash'][$iid], $iid);
                if (!empty($booked['adjustments'][$iid])) $credit($adjustmentQueue, $booked['adjustments'][$iid], $iid);
            }
        }
        foreach ($service['receipts'] as $ri => &$receipt) {
            // What no invoice took is money in hand against this client.
            $receipt['leftover'] = max(0, $receipt['cleared'] - $receipt['applied']);
            unset($receipt);
        }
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
        // Money in hand: received but no invoice of this service can take it.
        $service['excess'] = $service['credit'];
    }
    unset($service);
    return $services;
}

/**
 * Build the report the due payment page shows.
 *
 * @return array{due: array, review: array, unmapped: array, unallocated: array,
 *               excess: array, conflicts: array,
 *               old_invoices: array, old_payments: array, total: int, service_totals: array, suggestions: array}
 */
function buildDuePaymentReport(array $ledger, array $invoiceMap, array $receiptMap, $today) {
    $report = ['due' => [], 'older' => [], 'review' => [], 'unmapped' => [], 'unallocated' => [],
        'excess' => [], 'conflicts' => [], 'old_invoices' => [], 'old_payments' => [],
        'total' => 0, 'older_total' => 0, 'unmapped_total' => 0, 'unmapped_older_total' => 0,
        'unallocated_total' => 0, 'excess_total' => 0,
        'attached_by_engine' => 0,
        'service_totals' => [], 'suggestions' => ['invoices' => 0, 'receipts' => 0]];

    $balances = paymentServiceBalances($ledger, paymentEffectiveServices($ledger, $invoiceMap), $receiptMap['links'], $today);
    // Keep invoice allocation details for the unattached receipts view.
    $receiptState = [];
    $invoiceRows = [];
    foreach ($ledger['invoices'] as $invoice) {
        $invoiceRows[(int)$invoice['invoice_id']] = $invoice;
    }
    foreach ($balances as $balance) {
        foreach ($balance['receipts'] as $receipt) {
            $placed = [];
            foreach ($receipt['invoices'] as $iid => $amount) {
                $placed[] = ['invoice_id' => (int)$iid, 'amount' => (int)$amount,
                    'reference' => paymentInvoiceReference($invoiceRows[(int)$iid] ?? [], $ledger['firms']),
                    'invoice_date' => (string)($invoiceRows[(int)$iid]['invoice_date'] ?? '')];
            }
            $receiptState[(int)$receipt['receipt_id']] = ['applied' => $receipt['applied'], 'placed' => $placed];
        }
    }

    foreach ($balances as $sid => $balance) {
        if ($balance['invoiced'] <= 0) {
            // Without an invoice on the service, there is no due; payments above any agreed fee are excess.
            $balance['due'] = 0;
            $balance['current_due'] = 0;
            $balance['older_due'] = 0;
            $unbilledExcess = max(0, $balance['received'] - ($balance['decided'] ?? 0));
            if ($unbilledExcess > 0) {
                $instruments = array_filter(array_column($balance['receipts'], 'instrument'), 'strlen');
                $report['excess'][] = [
                    'service_id' => $sid, 'customer_id' => $balance['customer_id'],
                    'company_name' => $balance['company_name'], 'service_name' => $balance['service_name'],
                    'service_type' => $balance['service_type'], 'decided' => $balance['decided'] ?? 0,
                    'received' => $balance['received'], 'excess' => $unbilledExcess,
                    'instrument' => implode(', ', array_unique($instruments)),
                ];
                $report['excess_total'] += $unbilledExcess;
            }
            continue;
        }
        if ($balance['credit'] > 0) {
            $instruments = array_filter(array_column($balance['receipts'], 'instrument'), 'strlen');
            $report['excess'][] = [
                'service_id' => $sid, 'customer_id' => $balance['customer_id'],
                'company_name' => $balance['company_name'], 'service_name' => $balance['service_name'],
                'service_type' => $balance['service_type'], 'decided' => $balance['invoiced'],
                'received' => $balance['received'], 'excess' => $balance['credit'],
                'instrument' => implode(', ', array_unique($instruments)),
            ];
            $report['excess_total'] += $balance['credit'];
        }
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
            'linked' => false,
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

    // Every invoice raised before the cut-off, mapped or not. An unlinked
    // invoice of that period was already listed above, so it is not listed
    // twice.
    $oldInvoiceIds = [];
    foreach ($report['old_invoices'] as $entry) $oldInvoiceIds[(int)$entry['invoice_id']] = true;
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        if ($invoice['invoice_date'] >= DUE_PAYMENT_START) continue;
        $iid = (int)$invoice['invoice_id'];
        if (isset($oldInvoiceIds[$iid])) continue;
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

    // Receipts without invoice links remain available for reconciliation.
    foreach ($ledger['receipts'] as $row) {
        if (paymentIsDeleted($row['is_delete'] ?? 'N')) continue;
        $money = legacyInvoicePayment($row);
        if ($money['cleared'] <= 0) continue;
        $rid = (int)$row['consulting_id'];
        $date = (string)($row['consulting_deposit_date'] ?? '');
        $future = $date !== '' && $date > $today;
        $databaseLink = (int)($row['invoice_id'] ?? 0);
        $decision = $receiptMap['rows'][$rid] ?? null;
        $engineLink = $decision && $decision['status'] === 'auto_link';
        $state = $receiptState[$rid] ?? null;
        $entry = ['receipt_id' => $rid, 'service_id' => (int)$row['service_id'],
            'customer_id' => (string)($row['customer_id'] ?? ''),
            'company_name' => (string)($row['company_name'] ?? ''),
            'deposit_date' => $date, 'cleared' => $money['cleared'], 'cash' => $money['cash'],
            'decided' => (int)$money['decided'],
            'adjustments' => $money['tds'] + $money['short'] + $money['loss'],
            'instrument' => (string)($row['consulting_chque_details'] ?? ''),
            'suggestion' => null, 'reason' => $future ? 'Payment date is in the future' : ''];

        if ($databaseLink) continue;    // attached to an invoice in the database
        if ($engineLink) {
            // The engine settled this payment against an invoice of its own
            // service, so the money is already on that invoice. It is not a
            // loose payment and it is not listed as one.
            $report['attached_by_engine']++;
            continue;
        }
        if ($future) {
            // It has not arrived yet, so it is not part of the balance, but it
            // is still shown so the row is never lost.
            $report['unallocated'][] = $entry;
            continue;
        }
        if ($decision) $entry['reason'] = ($decision['reasons'][0] ?? '');
        // Where the money was provisionally placed. It is shown so a payment
        // that is already on an invoice is never taken for a loose one.
        $entry['applied'] = (int)($state['applied'] ?? 0);
        $entry['placed'] = $state['placed'] ?? [];
        $report['unallocated'][] = $entry;
        $report['unallocated_total'] += $money['cleared'];
        if ($date !== '' && $date < DUE_PAYMENT_START) {
            $report['old_payments'][] = $entry + ['invoice_id' => null, 'reference' => ''];
        }
    }
    usort($report['unallocated'], function ($a, $b) { return strcmp($b['deposit_date'], $a['deposit_date']); });
    usort($report['excess'], function ($a, $b) { return ($b['excess'] <=> $a['excess']) ?: ($a['service_id'] <=> $b['service_id']); });

    // Invoices whose service could not be decided on its own, and invoices
    // dated in the future. These three lists never overlap: an invoice that is
    // already linked is never listed as unlinked.
    $unmappedIds = [];
    foreach ($report['unmapped'] as $entry) $unmappedIds[(int)$entry['invoice_id']] = true;
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        $iid = (int)$invoice['invoice_id'];
        if (isset($unmappedIds[$iid])) continue;   // already listed as unlinked
        $row = $invoiceMap['rows'][$iid] ?? null;
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '');
        if ($gross === null || $gross <= 0) continue;
        if (paymentRealDay($invoice['invoice_date'] ?? '') === null) continue;
        $future = (string)$invoice['invoice_date'] > $today;
        $status = $row['status'] ?? '';
        // An invoice that is already linked is never listed as unlinked. When
        // the evidence points at a different service it is listed apart, so
        // the link can be checked without pretending the invoice has none.
        $conflict = !$future && $status === 'linked_review';
        if (!$future && !$conflict) continue;
        $suggestion = null;
        if ($row && !empty($row['candidates'])) {
            $best = $row['candidates'][0];
            $suggestion = ['service_id' => $best['service_id'], 'gap' => $best['gap']];
        }
        $entry = ['invoice_id' => $iid, 'customer_id' => (string)$invoice['customer_id'],
            'company_name' => (string)($invoice['company_name'] ?? ''),
            'service_id' => (int)($invoice['service_id'] ?? 0) ?: null,
            'invoice_date' => (string)$invoice['invoice_date'], 'gross' => $gross,
            'reference' => paymentInvoiceReference($invoice, $ledger['firms']),
            'description' => (string)($invoice['svc_desc'] ?? ''),
            'reason' => $future ? 'Invoice date is in the future' : ($row['reasons'][0] ?? 'Needs a decision'),
            'suggestion' => $suggestion];
        if ($conflict) $report['conflicts'][] = $entry;
        else $report['review'][] = $entry;
    }
    usort($report['review'], function ($a, $b) { return strcmp($b['invoice_date'], $a['invoice_date']); });
    usort($report['conflicts'], function ($a, $b) { return strcmp($b['invoice_date'], $a['invoice_date']); });

    $report['suggestions']['invoices'] = count($invoiceMap['links']);
    $report['suggestions']['receipts'] = count($receiptMap['links']);
    return $report;
}

/**
 * Work out the totals again from the rows that are on the page.
 *
 * The report carries its totals, but a page that filters the rows has to
 * carry the totals of the rows it shows, or the number at the top and the
 * table below would not agree.
 *
 * @param array $report The report, with its rows already filtered.
 * @return array The same report, with the totals worked out again.
 */
function paymentRecomputeTotals(array $report) {
    $report['total'] = 0;
    $report['older_total'] = 0;
    $report['unmapped_total'] = 0;
    $report['unmapped_older_total'] = 0;
    $report['unallocated_total'] = 0;
    $report['excess_total'] = 0;
    $report['service_totals'] = [];

    foreach ($report['due'] ?? [] as $row) {
        $report['total'] += (int)($row['current_due'] ?? 0);
        $report['service_totals'][(int)$row['service_id']] = (int)($row['current_due'] ?? 0);
    }
    foreach ($report['older'] ?? [] as $row) {
        $report['older_total'] += (int)($row['older_due'] ?? 0);
    }
    foreach ($report['unmapped'] ?? [] as $row) {
        $gross = (int)($row['gross'] ?? 0);
        if ((string)($row['invoice_date'] ?? '') < DUE_PAYMENT_START) {
            $report['unmapped_older_total'] += $gross;
        } else {
            $report['unmapped_total'] += $gross;
        }
    }
    foreach ($report['unallocated'] ?? [] as $row) {
        $report['unallocated_total'] += (int)($row['cleared'] ?? 0);
    }
    foreach ($report['excess'] ?? [] as $row) {
        $report['excess_total'] += (int)($row['excess'] ?? 0);
    }
    return $report;
}
