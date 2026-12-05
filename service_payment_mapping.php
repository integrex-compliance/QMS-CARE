<?php
/**
 * Service-wise payment mapping.
 *
 * The rule the business asked for:
 *   1. Take a service and its audit date. The invoice whose date is nearest to
 *      that audit date belongs to the service.
 *   2. Take a receipt and its received date. The invoice whose date is nearest
 *      to that received date is the invoice the receipt settles.
 *   3. Whatever is left over stays visible instead of silently disappearing.
 *
 * Invoice wording only ranks and explains a decision, it never blocks a
 * mapping on its own: the ledger wording is inconsistent ("certification
 * audit" on a re-certification service, "surveillance audit" on a certification
 * service) so a hard text filter would strand real receivables.
 */
require_once __DIR__ . '/legacy_invoice_reconciliation.php';
require_once __DIR__ . '/payment_schema.php';

// Days between an invoice date and a service audit date that still counts as
// the same piece of work, and the same window for a receipt and its invoice.
const PAYMENT_AUDIT_MAX_GAP = 365;
const PAYMENT_RECEIPT_MAX_GAP = 365;

const PAYMENT_AUDIT_STAGES = ['CA', 'SA-1', 'SA-2', 'RC'];

/** Normalised service stage, or null when the service is not an audit stage. */
function paymentAuditStage($type) {
    $stage = legacyInvoiceStage((string)$type);
    return in_array($stage, PAYMENT_AUDIT_STAGES, true) ? $stage : null;
}

/** Certification audits and re-certifications share their wording. */
function paymentStageFamily($stage) {
    if ($stage === 'CA' || $stage === 'RC') return 'certification';
    if ($stage === 'SA-1' || $stage === 'SA-2') return 'surveillance';
    return null;
}

/** True when the invoice wording marks it as cancelled, void or a test row. */
function paymentInvoiceIsVoid($description) {
    $text = legacyInvoiceText($description);
    return $text !== '' && (bool)preg_match('/\b(?:cancel|cancelled|canceled|void|voided|dummy|test)\b/', $text);
}

/** True for the soft-delete flag used by services, receipts and clients. */
function paymentIsDeleted($flag) {
    return in_array(strtolower(trim((string)$flag)), ['y', 'yes', '1', 'true'], true);
}

/**
 * A day number for a date that is a real calendar date. Placeholder dates such
 * as 1970-01-01 mean "not recorded" and must not act as a date.
 */
function paymentRealDay($value) {
    $day = legacyInvoiceDay($value);
    if ($day === null) return null;
    return $day >= legacyInvoiceDay('1980-01-01') ? $day : null;
}

/** Signals taken from an invoice description. Missing wording is not a signal. */
function paymentInvoiceSignals($description) {
    $hints = legacyInvoiceHints($description);
    return ['stages' => $hints['stages'], 'products' => $hints['products'],
        'mixed' => $hints['mixed'], 'void' => paymentInvoiceIsVoid($description)];
}

/** Signals taken from a service: its audit stage and the product line it serves. */
function paymentServiceSignals(array $service) {
    $stage = paymentAuditStage($service['service_type'] ?? '');
    $products = legacyInvoiceHints(trim(($service['service_name'] ?? '') . ' ' . ($service['service_type'] ?? '')))['products'];
    return ['stage' => $stage, 'family' => paymentStageFamily($stage), 'products' => $products];
}

/**
 * Rank penalty when the invoice wording and the service stage disagree.
 * 0 agrees, 1 the wording says nothing, 2 the wording contradicts.
 */
function paymentStagePenalty(array $invoiceSignals, array $serviceSignals) {
    $stages = $invoiceSignals['stages'];
    if (!$stages || !$serviceSignals['stage']) return 1;
    if (in_array($serviceSignals['stage'], $stages, true)) return 0;
    $family = $serviceSignals['family'];
    if ($family && array_filter($stages, function ($stage) use ($family) {
        return paymentStageFamily($stage) === $family;
    })) return 0;
    return 2;
}

/** Rank penalty when the invoice names a product the service does not serve. */
function paymentProductPenalty(array $invoiceSignals, array $serviceSignals) {
    if (!$invoiceSignals['products'] || !$serviceSignals['products']) return 1;
    return array_intersect($invoiceSignals['products'], $serviceSignals['products']) ? 0 : 2;
}

/** How close the wording is to the service, used to break ties and explain. */
function paymentMappingConfidence($gap, $stagePenalty, $productPenalty) {
    if ($stagePenalty === 2 || $productPenalty === 2) return 'check';
    if ($gap === 0) return 'exact';
    if ($gap <= 7) return 'same_week';
    if ($gap <= 45) return 'near';
    if ($gap <= 180) return 'cycle';
    return 'distant';
}

/**
 * Read the whole ledger once. Both the mapping engine and the due report work
 * from this snapshot so they can never disagree about the same row.
 *
 * @param string|null $customerId only read this client's rows when given
 */
function paymentLedgerSnapshot(PDO $db, $customerId = null) {
    $hasFlow = paymentHasServiceFlow($db);
    $flowJoin = $hasFlow ? ' LEFT JOIN customer_service_flow f ON f.service_id=s.service_id AND f.customer_id=s.customer_id' : '';
    $name = $hasFlow ? 'f.service_name' : 'NULL';
    $active = $hasFlow ? 'f.active' : 'NULL';
    $clientFilter = $customerId === null ? '' : ' AND i.customer_id = :client';
    $serviceFilter = $customerId === null ? '' : ' AND s.customer_id = :client';

    $invoiceStmt = $db->prepare("SELECT i.*, c.company_name, cf.firm_abbrevation, cf.firm_name,
            s.service_type AS linked_service_type, $name AS service_name
        FROM invoice_details i
        JOIN customer_details c ON c.customer_id = i.customer_id
        LEFT JOIN consulting_firm cf ON cf.consulting_firm_id = i.firm_id
        LEFT JOIN services s ON s.service_id = i.service_id AND s.customer_id = i.customer_id
        $flowJoin
        WHERE COALESCE(LOWER(TRIM(i.is_deleted)), 'no') <> 'yes'
          AND COALESCE(LOWER(TRIM(c.is_delete)), 'n') <> 'y'
          $clientFilter
        ORDER BY i.invoice_date, i.invoice_id");
    $invoiceStmt->execute($customerId === null ? [] : [':client' => (string)$customerId]);
    $invoices = $invoiceStmt->fetchAll(PDO::FETCH_ASSOC);

    $receiptStmt = $db->prepare("SELECT p.*, s.customer_id, s.service_type, c.company_name, $name AS service_name
        FROM consulting p
        JOIN services s ON s.service_id = p.service_id
        JOIN customer_details c ON c.customer_id = s.customer_id
        $flowJoin
        WHERE COALESCE(LOWER(TRIM(c.is_delete)), 'n') <> 'y'
          AND COALESCE(LOWER(TRIM(s.is_delete)), 'n') <> 'y'
          AND COALESCE(LOWER(TRIM(p.is_delete)), 'n') <> 'y'
          $serviceFilter
        ORDER BY p.consulting_id");
    $receiptStmt->execute($customerId === null ? [] : [':client' => (string)$customerId]);
    $receipts = $receiptStmt->fetchAll(PDO::FETCH_ASSOC);

    $serviceStmt = $db->prepare("SELECT s.*, c.company_name, $name AS service_name, $active AS flow_active
        FROM services s
        JOIN customer_details c ON c.customer_id = s.customer_id
        $flowJoin
        WHERE COALESCE(LOWER(TRIM(s.is_delete)), 'n') <> 'y'
          AND COALESCE(LOWER(TRIM(c.is_delete)), 'n') <> 'y'
          $serviceFilter
        ORDER BY s.service_id");
    $serviceStmt->execute($customerId === null ? [] : [':client' => (string)$customerId]);
    $services = $serviceStmt->fetchAll(PDO::FETCH_ASSOC);

    return ['invoices' => $invoices, 'receipts' => $receipts, 'services' => $services,
        'firms' => $db->query('SELECT consulting_firm_id, firm_abbrevation, firm_name FROM consulting_firm')->fetchAll(PDO::FETCH_ASSOC),
        'banks' => $db->query('SELECT bank_abbr, firm_ids FROM consulting_abbrevation')->fetchAll(PDO::FETCH_ASSOC)];
}

/**
 * The service every invoice belongs to: the link already in the database, or
 * the mapping the engine suggests for an invoice that is still unlinked.
 */
function paymentEffectiveServices(array $ledger, array $invoiceMap) {
    $services = [];
    foreach ($ledger['invoices'] as $invoice) {
        $iid = (int)$invoice['invoice_id'];
        $sid = (int)($invoice['service_id'] ?? 0);
        if (!$sid) $sid = (int)($invoiceMap['links'][$iid] ?? 0);
        if ($sid) $services[$iid] = $sid;
    }
    return $services;
}

/**
 * Decide which service every invoice belongs to.
 *
 * Each invoice is given to the service whose audit date sits closest to the
 * invoice date, so an invoice raised on the audit date itself always lands on
 * that service. A tie between two services is left for a human.
 *
 * @return array{links: array<int,int>, rows: array<int,array>, summary: array<string,int>}
 */
function paymentMapInvoiceServices(array $ledger) {
    $services = [];
    foreach ($ledger['services'] as $service) {
        if (paymentIsDeleted($service['is_delete'] ?? 'N')) continue;
        if (isset($service['flow_active']) && (int)$service['flow_active'] === 0) continue;
        $sid = (int)$service['service_id'];
        $service['audit_day'] = paymentRealDay($service['audit_date'] ?? '');
        $service['signals'] = paymentServiceSignals($service);
        $services[$sid] = $service;
    }
    $byCustomer = [];
    foreach ($services as $sid => $service) $byCustomer[(string)$service['customer_id']][$sid] = $service;

    $rows = [];
    $pending = [];
    foreach ($ledger['invoices'] as $invoice) {
        $iid = (int)$invoice['invoice_id'];
        $linked = (int)($invoice['service_id'] ?? 0);
        $day = paymentRealDay($invoice['invoice_date'] ?? '');
        $gross = legacyInvoiceMoney($invoice['total_amount'] ?? '');
        $signals = paymentInvoiceSignals($invoice['svc_desc'] ?? '');
        $row = ['invoice_id' => $iid, 'customer_id' => (string)$invoice['customer_id'],
            'invoice_date' => $invoice['invoice_date'], 'gross_cents' => $gross,
            'description' => (string)($invoice['svc_desc'] ?? ''),
            'firm_id' => (string)($invoice['firm_id'] ?? ''),
            'old_service_id' => $linked ?: null, 'service_id' => null,
            'gap' => null, 'confidence' => null, 'status' => 'review', 'reasons' => [], 'candidates' => []];

        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) {
            $row['status'] = 'excluded';
            $row['reasons'][] = 'Invoice is marked as deleted';
            $rows[$iid] = $row;
            continue;
        }
        if ($signals['void']) {
            $row['status'] = 'excluded';
            $row['reasons'][] = 'Cancelled or void invoice, excluded from receivables';
            $rows[$iid] = $row;
            continue;
        }
        if ($gross === null || $gross <= 0) {
            $row['status'] = 'excluded';
            $row['reasons'][] = 'Invoice amount is missing or not positive';
            $rows[$iid] = $row;
            continue;
        }
        if ($day === null) {
            $row['status'] = 'excluded';
            $row['reasons'][] = 'Invoice date is missing or invalid';
            $rows[$iid] = $row;
            continue;
        }

        $ownServices = $byCustomer[(string)$invoice['customer_id']] ?? [];
        $candidates = [];
        $timelineStart = null;
        $timelineEnd = null;

        // The wording names a product such as MPCB or ISI Mark. When the client
        // has exactly one service that delivers it, the invoice belongs there
        // whatever the dates say, because a date can coincide by accident but
        // a product cannot.
        $productMatch = [];
        if ($signals['products']) {
            foreach ($ownServices as $sid => $service) {
                if (array_intersect($signals['products'], $service['signals']['products'])) $productMatch[$sid] = $service;
            }
        }
        $productLocked = count($productMatch) === 1;
        if ($productLocked) {
            $sid = (int)array_key_first($productMatch);
            $service = $productMatch[$sid];
            $gap = $service['audit_day'] === null ? null : abs($service['audit_day'] - $day);
            $candidates[$sid] = ['service_id' => $sid, 'gap' => $gap,
                'stage_penalty' => paymentStagePenalty($signals, $service['signals']),
                'product_penalty' => 0, 'rank' => [0, 0, 0, $sid]];
            $row['reasons'][] = 'Invoice wording names a product only this service delivers';
        }
        foreach ($ownServices as $sid => $service) {
            if ($service['audit_day'] === null) continue;
            $timelineStart = $timelineStart === null ? $service['audit_day'] : min($timelineStart, $service['audit_day']);
            $timelineEnd = $timelineEnd === null ? $service['audit_day'] : max($timelineEnd, $service['audit_day']);
            if ($productLocked) continue;
            $gap = abs($service['audit_day'] - $day);
            $stagePenalty = paymentStagePenalty($signals, $service['signals']);
            $productPenalty = paymentProductPenalty($signals, $service['signals']);
            $candidates[$sid] = ['service_id' => $sid, 'gap' => $gap, 'stage_penalty' => $stagePenalty,
                'product_penalty' => $productPenalty, 'rank' => [$gap, $stagePenalty, $productPenalty, $sid]];
        }
        if ($candidates) {
            uasort($candidates, function ($a, $b) { return $a['rank'] <=> $b['rank']; });
            $nearest = reset($candidates);
            if ($nearest['gap'] > PAYMENT_AUDIT_MAX_GAP) {
                // Outside the cycle window. The invoice still belongs to this
                // client when it falls inside their own timeline, otherwise it
                // is left for a person to place.
                $insideTimeline = $timelineStart !== null
                    && $day >= $timelineStart - PAYMENT_AUDIT_MAX_GAP
                    && $day <= $timelineEnd + PAYMENT_AUDIT_MAX_GAP;
                $candidates = $insideTimeline ? [$nearest['service_id'] => $nearest] : [];
                if ($insideTimeline) $row['reasons'][] = 'Nearest service audit date is ' . $nearest['gap'] . ' days away';
            }
        }
        // The client has no dated service at all. A client with a single
        // service still has one obvious home for the invoice, and where the
        // wording names the stage, that service is named too. When the client
        // does have dated services, their dates speak even when they contradict
        // the invoice, and the invoice is left for a person.
        if (!$candidates && $timelineStart === null) {
            $undated = array_filter($ownServices, function ($service) { return $service['audit_day'] === null; });
            $fallback = paymentFallbackService($undated, $signals);
            if ($fallback) {
                $candidates[$fallback['service_id']] = ['service_id' => $fallback['service_id'], 'gap' => null,
                    'stage_penalty' => $fallback['stage_penalty'], 'product_penalty' => 1,
                    'rank' => [0, $fallback['stage_penalty'], 1, $fallback['service_id']]];
                $row['reasons'][] = $fallback['reason'];
            }
        }
        uasort($candidates, function ($a, $b) { return $a['rank'] <=> $b['rank']; });
        $row['candidates'] = array_values(array_map(function ($candidate) {
            return ['service_id' => $candidate['service_id'], 'gap' => $candidate['gap'],
                'stage_penalty' => $candidate['stage_penalty'], 'product_penalty' => $candidate['product_penalty']];
        }, $candidates));

        if ($linked) {
            // An existing link is never moved silently. It is only flagged when
            // another service is clearly nearer to the invoice date.
            $row['service_id'] = $linked;
            $own = $candidates[$linked] ?? null;
            $row['gap'] = $own['gap'] ?? null;
            $row['confidence'] = $own ? paymentMappingConfidence($own['gap'], $own['stage_penalty'], $own['product_penalty']) : 'linked';
            $row['status'] = 'already_linked';
            $row['reasons'][] = 'Existing link retained';
            $better = null;
            foreach ($candidates as $sid => $candidate) {
                if ($sid === $linked || $candidate['gap'] === null) continue;
                if ($better === null || $candidate['gap'] < $better['gap']) $better = $candidate;
            }
            if ($better && $row['gap'] !== null && $better['gap'] + 30 < $row['gap']) {
                $row['status'] = 'linked_review';
                $row['reasons'][] = 'Service #' . $better['service_id'] . ' is ' . $better['gap']
                    . ' days from the invoice date and ' . $row['gap'] . ' days away from the linked service';
            }
            $rows[$iid] = $row;
            continue;
        }

        if (!$candidates) {
            $row['status'] = 'no_candidate';
            $nearest = null;
            foreach ($ownServices as $service) {
                if ($service['audit_day'] === null) continue;
                $gap = abs($service['audit_day'] - $day);
                if ($nearest === null || $gap < $nearest) $nearest = $gap;
            }
            $row['reasons'][] = $nearest === null
                ? 'This client has no service with an audit date on record'
                : 'Nearest client service audit date is ' . $nearest . ' days away, outside the '
                    . PAYMENT_AUDIT_MAX_GAP . ' day window';
            $rows[$iid] = $row;
            continue;
        }
        $pending[] = ['invoice_id' => $iid, 'candidates' => $candidates];
        $rows[$iid] = $row;
    }

    // Assign each invoice to the service nearest to its date. A service may end
    // up with several invoices, that is normal for staged billing.
    $links = [];
    foreach ($pending as $entry) {
        $iid = $entry['invoice_id'];
        $candidates = $entry['candidates'];
        $best = reset($candidates);
        $second = next($candidates);
        $row = &$rows[$iid];
        if ($second && $second['gap'] === $best['gap'] && $best['gap'] !== null
            && $second['stage_penalty'] === $best['stage_penalty']) {
            $row['status'] = 'review';
            $row['reasons'][] = 'Two services are ' . $best['gap'] . ' days from this invoice, choose one';
            unset($row);
            continue;
        }
        $row['service_id'] = $best['service_id'];
        $row['gap'] = $best['gap'];
        $row['confidence'] = $best['gap'] === null
            ? 'only_service'
            : paymentMappingConfidence($best['gap'], $best['stage_penalty'], $best['product_penalty']);
        $row['status'] = 'auto_link';
        if ($best['gap'] === null) {
            $row['reasons'][] = 'Only audit service of this client, so the invoice is mapped to it';
        } else {
            $row['reasons'][] = 'Nearest service audit date: ' . $best['gap'] . ' days from the invoice date';
        }
        if ($best['stage_penalty'] === 2) $row['reasons'][] = 'Invoice wording names a different audit stage, check the link';
        if ($best['product_penalty'] === 2) $row['reasons'][] = 'Invoice wording names a different product, check the link';
        $links[$iid] = $best['service_id'];
        unset($row);
    }

    $summary = [];
    foreach ($rows as $row) $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
    return ['links' => $links, 'rows' => $rows, 'summary' => $summary];
}

/**
 * Choose a service for an invoice when no audit date can speak.
 *
 * Only unambiguous choices are made: a client with a single service, or a
 * wording that names the one service of that stage the client has.
 */
function paymentFallbackService(array $ownServices, array $invoiceSignals) {
    if (!$ownServices) return null;
    if (count($ownServices) === 1) {
        $sid = (int)array_key_first($ownServices);
        return ['service_id' => $sid, 'stage_penalty' => 1,
            'reason' => 'Client has one service and no audit date on record'];
    }
    $stages = $invoiceSignals['stages'];
    if (count($stages) === 1) {
        $matching = [];
        foreach ($ownServices as $sid => $service) {
            if ($service['signals']['stage'] === $stages[0]) $matching[$sid] = $service;
        }
        if (count($matching) === 1) {
            $sid = (int)array_key_first($matching);
            return ['service_id' => $sid, 'stage_penalty' => 0,
                'reason' => 'Invoice wording names ' . $stages[0] . ' and it is the only one of that stage'];
        }
    }
    return null;
}

/**
 * Decide which invoice every receipt settles.
 *
 * A receipt is matched to the invoice of the same service whose date is nearest
 * to the received date. An exact amount match wins over a closer date, and a
 * written invoice reference wins over both.
 *
 * @return array{links: array<int,int>, rows: array<int,array>, summary: array<string,int>}
 */
function paymentMapReceiptInvoices(array $ledger, array $invoiceService) {
    $invoicesByService = [];
    foreach ($ledger['invoices'] as $invoice) {
        if (paymentIsDeleted($invoice['is_deleted'] ?? 'No')) continue;
        $iid = (int)$invoice['invoice_id'];
        $sid = (int)($invoiceService[$iid] ?? 0);
        if (!$sid) continue;
        $invoicesByService[$sid][$iid] = [
            'invoice_id' => $iid,
            'day' => paymentRealDay($invoice['invoice_date'] ?? ''),
            'gross' => legacyInvoiceMoney($invoice['total_amount'] ?? '') ?? 0,
            'invoice_date' => $invoice['invoice_date'],
            'firm_id' => (string)($invoice['firm_id'] ?? ''),
            'invoice_no' => trim((string)($invoice['invoice_no'] ?? '')),
        ];
    }
    $firms = [];
    foreach ($ledger['firms'] as $firm) $firms[(string)$firm['consulting_firm_id']] = $firm;

    $rows = [];
    $links = [];
    $settled = [];   // invoice id => amount already booked against it
    $byService = [];
    foreach ($ledger['receipts'] as $row) {
        if (paymentIsDeleted($row['is_delete'] ?? 'N')) continue;
        $rid = (int)$row['consulting_id'];
        $money = legacyInvoicePayment($row);
        $money['day'] = paymentRealDay($row['consulting_deposit_date'] ?? '');
        $sid = (int)$row['service_id'];
        $linked = (int)($row['invoice_id'] ?? 0);
        $entry = ['receipt_id' => $rid, 'service_id' => $sid, 'customer_id' => (string)($row['customer_id'] ?? ''),
            'day' => $money['day'], 'cleared' => $money['cleared'], 'cash' => $money['cash'],
            'invoice_id' => $linked ?: null, 'status' => 'review', 'reasons' => [], 'gap' => null,
            'memo' => trim(($row['consulting_fees'] ?? '') . ' ' . ($row['consulting_comment'] ?? ''))];
        if ($linked) {
            $entry['status'] = 'already_linked';
            $entry['reasons'][] = 'Existing link retained';
            $settled[$linked] = ($settled[$linked] ?? 0) + $money['cleared'];
        }
        $rows[$rid] = $entry;
        $byService[$sid][] = $rid;
    }

    foreach ($byService as $sid => $receiptIds) {
        $invoices = $invoicesByService[$sid] ?? [];
        // Oldest receipt first so an advance is booked before later receipts.
        usort($receiptIds, function ($a, $b) use ($rows) {
            $dayA = $rows[$a]['day'] ?? PHP_INT_MAX;
            $dayB = $rows[$b]['day'] ?? PHP_INT_MAX;
            return ($dayA <=> $dayB) ?: ($a <=> $b);
        });
        foreach ($receiptIds as $rid) {
            $entry = &$rows[$rid];
            if ($entry['status'] === 'already_linked') { unset($entry); continue; }
            if ($entry['cleared'] <= 0) {
                $entry['status'] = 'empty';
                $entry['reasons'][] = 'No amount recorded on this receipt';
                unset($entry);
                continue;
            }
            if (!$invoices) {
                $entry['status'] = 'no_candidate';
                $entry['reasons'][] = 'This service has no invoice to settle';
                unset($entry);
                continue;
            }
            // A written invoice reference is the strongest evidence available.
            $referenced = paymentMatchInvoiceReference($entry['memo'], $invoices, $firms);
            if ($referenced !== null) {
                $entry['invoice_id'] = $referenced;
                $entry['status'] = 'auto_link';
                $entry['reasons'][] = 'Receipt mentions this invoice number';
                $settled[$referenced] = ($settled[$referenced] ?? 0) + $entry['cleared'];
                $links[$rid] = $referenced;
                unset($entry);
                continue;
            }
            $candidates = [];
            foreach ($invoices as $iid => $invoice) {
                $remaining = $invoice['gross'] - ($settled[$iid] ?? 0);
                if ($remaining <= 0 && count($invoices) > 1) continue;
                $exact = $entry['cleared'] === $invoice['gross'] ? 0 : 1;
                if ($entry['day'] === null || $invoice['day'] === null) {
                    $gap = null;
                    $fit = abs($remaining - $entry['cleared']);
                    $rank = [$exact, 0, $fit, $iid];
                } else {
                    $gap = abs($entry['day'] - $invoice['day']);
                    if ($gap > PAYMENT_RECEIPT_MAX_GAP) continue;
                    // Two invoices can share a date. The one whose open balance
                    // fits the receipt best is the likelier one.
                    $fit = abs($remaining - $entry['cleared']);
                    $rank = [$exact, $gap, $fit, $iid];
                }
                $candidates[$iid] = ['invoice_id' => $iid, 'gap' => $gap, 'rank' => $rank,
                    'remaining' => $remaining, 'gross' => $invoice['gross']];
            }
            if (!$candidates) {
                $entry['status'] = 'no_candidate';
                $entry['reasons'][] = 'No invoice of this service is still open for settlement';
                unset($entry);
                continue;
            }
            uasort($candidates, function ($a, $b) { return $a['rank'] <=> $b['rank']; });
            $best = reset($candidates);
            $second = next($candidates);
            if ($second && $second['rank'][0] === $best['rank'][0] && $second['rank'][1] === $best['rank'][1]) {
                $entry['status'] = 'review';
                $entry['reasons'][] = 'Two invoices of this service match equally well, choose one';
                unset($entry);
                continue;
            }            if ($best['gap'] === null && count($invoices) > 1) {
                $entry['status'] = 'review';
                $entry['reasons'][] = 'Receipt has no date and this service has several invoices';
                unset($entry);
                continue;
            }
            $entry['invoice_id'] = $best['invoice_id'];
            $entry['gap'] = $best['gap'];
            $entry['status'] = 'auto_link';
            $entry['reasons'][] = $best['gap'] === null
                ? 'Only invoice of this service'
                : 'Nearest invoice date: ' . $best['gap'] . ' days from the received date';
            if ($best['remaining'] < $entry['cleared']) {
                $entry['reasons'][] = 'Receipt is larger than the invoice balance';
            }
            $settled[$best['invoice_id']] = ($settled[$best['invoice_id']] ?? 0) + $entry['cleared'];
            $links[$rid] = $best['invoice_id'];
            unset($entry);
        }
    }

    $summary = [];
    foreach ($rows as $row) $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
    return ['links' => $links, 'rows' => $rows, 'summary' => $summary];
}

/**
 * Write the proposed links.
 *
 * Only rows that are still unlinked are touched, so nothing a person linked by
 * hand is moved or overwritten. Every write is recorded in the audit tables so
 * a batch can be undone.
 */
function applyPaymentMapping(PDO $db, array $invoiceMap, array $receiptMap, array $invoiceServices) {
    $db->beginTransaction();
    try {
        $batch = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $invoices = 0; $receipts = 0;
        $audit = $db->prepare('INSERT INTO legacy_invoice_link_audit (batch_id,invoice_id,customer_id,old_service_id,new_service_id,evidence,invoice_snapshot) VALUES (?,?,?,?,?,?,?)');
        foreach ($invoiceMap['links'] as $invoiceId => $serviceId) {
            $stmt = $db->prepare('SELECT * FROM invoice_details WHERE invoice_id = ? AND is_deleted = \'No\'');
            $stmt->execute([$invoiceId]);
            $snapshot = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$snapshot) continue;
            if ((int)($snapshot['service_id'] ?? 0)) continue;   // a person already linked it
            $service = $db->prepare('SELECT service_id, customer_id, is_delete FROM services WHERE service_id = ?');
            $service->execute([$serviceId]);
            $serviceRow = $service->fetch(PDO::FETCH_ASSOC);
            if (!$serviceRow || paymentIsDeleted($serviceRow['is_delete'] ?? 'N')) continue;
            if ((string)$serviceRow['customer_id'] !== (string)$snapshot['customer_id']) continue;
            $update = $db->prepare('UPDATE invoice_details SET service_id = ? WHERE invoice_id = ? AND COALESCE(service_id,0) = 0');
            $update->execute([$serviceId, $invoiceId]);
            if ($update->rowCount() !== 1) throw new RuntimeException('Invoice ' . $invoiceId . ' changed; nothing was linked.');
            $audit->execute([$batch, $invoiceId, $snapshot['customer_id'], null, $serviceId,
                json_encode($invoiceMap['rows'][$invoiceId] ?? []), json_encode($snapshot)]);
            $invoices++;
        }
        $receiptAudit = $db->prepare('INSERT INTO legacy_receipt_link_audit (batch_id,consulting_id,invoice_id) VALUES (?,?,?)');
        foreach ($receiptMap['links'] as $receiptId => $invoiceId) {
            $stmt = $db->prepare('SELECT * FROM consulting WHERE consulting_id = ?');
            $stmt->execute([$receiptId]);
            $receipt = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$receipt) continue;
            if ((int)($receipt['invoice_id'] ?? 0)) continue;   // a person already linked it
            $serviceId = (int)$receipt['service_id'];
            $invoiceService = (int)($invoiceServices[$invoiceId] ?? 0);
            if (!$invoiceService || $invoiceService !== $serviceId) continue;
            $update = $db->prepare('UPDATE consulting SET invoice_id = ? WHERE consulting_id = ? AND invoice_id IS NULL');
            $update->execute([$invoiceId, $receiptId]);
            if ($update->rowCount() !== 1) throw new RuntimeException('Receipt ' . $receiptId . ' changed; nothing was linked.');
            $receiptAudit->execute([$batch, $receiptId, $invoiceId]);
            $receipts++;
        }
        $db->commit();
        return ['batch_id' => $batch, 'invoices_linked' => $invoices, 'receipts_linked' => $receipts];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/**
 * Find an invoice whose written reference appears in the receipt memo.
 * Returns null when the memo names no invoice or names more than one.
 */
function paymentMatchInvoiceReference($memo, array $invoices, array $firms) {
    $memo = (string)$memo;
    if ($memo === '') return null;
    $found = [];
    foreach ($invoices as $iid => $invoice) {
        $number = trim($invoice['invoice_no']);
        if ($number === '') continue;
        $prefix = trim($firms[$invoice['firm_id']]['firm_abbrevation'] ?? '');
        if ($prefix !== '' && preg_match('~(?<![a-z0-9])' . preg_quote($prefix, '~') . '\s*/\s*' . preg_quote($number, '~') . '(?![a-z0-9])~i', $memo)) {
            $found[$iid] = true;
            continue;
        }
        if ($prefix === '' && preg_match('~(?<![a-z0-9])(?:inv(?:oice)?|bill)\s*(?:no\.?|#)?\s*' . preg_quote($number, '~') . '(?![a-z0-9])~i', $memo)) {
            $found[$iid] = true;
        }
    }
    return count($found) === 1 ? (int)array_key_first($found) : null;
}
