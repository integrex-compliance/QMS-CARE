<?php
// Reconcile historical invoices to EXISTING service IDs. Payments are evidence,
// never moved, recreated or treated as a new receipt by this module.
function legacyInvoiceMoney($value) {
    $value = str_replace(',', '', trim((string)$value));
    return preg_match('/^-?\d+(?:\.\d{1,2})?$/D', $value) ? (int)round((float)$value * 100) : null;
}

function legacyInvoiceText($value) {
    return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string)$value)));
}

function legacyInvoiceDay($value) {
    $date = substr((string)$value, 0, 10);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
    return $d && substr($date, 0, 4) !== '0000' && $d->format('Y-m-d') === $date ? (int)($d->getTimestamp() / 86400) : null;
}

function legacyInvoiceHints($description) {
    $text = legacyInvoiceText($description);
    $stages = [];
    foreach ([1 => 'SA-1', 2 => 'SA-2'] as $number => $stage) {
        $ordinal = $number === 1 ? '(?:1st|first)' : '(?:2nd|second)';
        if (preg_match('/\bsa ?' . $number . '\b|\b' . $ordinal . ' surveillance\b|\bsurveillance(?: audit)? (?:' . $number . '|' . ($number === 1 ? 'i' : 'ii') . ')\b/', $text)) $stages[] = $stage;
    }
    $rc = preg_match('/\brc\b|\bre ?certification\b/', $text);
    if ($rc) $stages[] = 'RC';
    $withoutRc = preg_replace('/\bre ?certification\b/', '', $text);
    if (preg_match('/\bca\b|\bcertification audit\b|\biso(?: \d+(?: \d+)?)? certification\b/', $withoutRc)) $stages[] = 'CA';
    $surveillance = strpos($text, 'surveillance') !== false;
    if (!$stages && $surveillance) $stages = ['SA-1', 'SA-2'];
    $products = [];
    foreach (['9001','14001','45001','22000','27001','13485','50001','16949'] as $standard) {
        if (preg_match('/\b' . $standard . '\b/', $text)) $products[] = $standard;
    }
    preg_match_all('/\biso(?: iec)? (\d{4,5})\b/', $text, $standards);
    foreach ($standards[1] as $standard) $products[] = $standard;
    foreach (['qms' => '9001', 'ems' => '14001', 'ohsas' => '18001', 'isms' => '27001'] as $alias => $standard) {
        if (preg_match('/\b' . $alias . '\b/', $text)) $products[] = $standard;
    }
    foreach (['mpcb','nsic','zed','haccp','fssai'] as $product) {
        if (preg_match('/\b' . $product . '\b/', $text)) $products[] = $product;
    }
    if (preg_match('/\bisi(?: mark)?\b/', $text)) $products[] = 'isi';
    if (preg_match('/\bce (?:mark|marking)\b/', $text)) $products[] = 'ce';
    if (preg_match('/\bfactory (?:licen[cs]e|act)\b/', $text)) $products[] = 'factory';
    $genericSurveillance = $surveillance && $stages === ['SA-1','SA-2'];
    return [
        'stages' => array_values(array_unique($stages)), 'products' => array_values(array_unique($products)),
        'generic_surveillance' => $genericSurveillance,
        'mixed' => (count(array_unique($stages)) > 1 && !$genericSurveillance) || count(array_unique($products)) > 1,
        'invalid' => $text === '' || preg_match('/\b(?:cancel|cancelled|canceled|void|dummy|test)\b|^array$|^jj$/', $text),
    ];
}

function legacyInvoiceStage($stage) {
    $stage = strtoupper(trim($stage));
    return preg_replace('/^SA[ -]?([12])$/', 'SA-$1', $stage);
}

function legacyInvoicePayment(array $row) {
    $cash = legacyInvoiceMoney($row['consulting_payment_received'] ?? '') ?? 0;
    $decided = legacyInvoiceMoney($row['consulting_amount_decided'] ?? '') ?? 0;
    $tds = legacyInvoiceMoney($row['tds_deducted'] ?? '') ?? 0;
    $short = legacyInvoiceMoney($row['short_settle'] ?? '') ?? 0;
    $loss = legacyInvoiceMoney($row['bad_debt'] ?? '') ?? 0;
    $label = legacyInvoiceText($row['consulting_fees'] ?? '');
    foreach (['tds' => &$tds, 'short' => &$short, 'loss|bad debt' => &$loss] as $word => &$value) {
        if (preg_match('/\b(?:' . $word . ')\b/', $label)) {
            // A modern row can contain both cash and a separate adjustment.
            // Old adjustment-only rows sometimes duplicate it in "received".
            if ($value && $cash && ($value !== $cash || !preg_match('/^(?:tds|short|loss|bad debt)\b/', $label))) break;
            if ($word === 'tds' && !$value && preg_match('/(?:after|less|net of|deducted from|\bas per invoice)\b|[=]/i', (string)($row['consulting_fees'] ?? ''))) break;
            if (!$value) $value = $cash ?: $decided;
            $cash = 0;
            $decided = 0;
            break;
        }
    }
    unset($value);
    return ['id' => (int)($row['consulting_id'] ?? 0), 'cash' => $cash, 'tds' => $tds, 'short' => $short, 'loss' => $loss, 'cleared' => $cash + $tds + $short + $loss,
        'decided' => $decided, 'day' => legacyInvoiceDay($row['consulting_deposit_date'] ?? ''),
        'bank' => legacyInvoiceText($row['bank_ac'] ?? ''), 'label' => $label];
}

function paymentRecordedDecision(array $row, array $payment) {
    if (!$payment['cash'] && !$payment['decided'] && $payment['cleared'] > 0) return null;
    return legacyInvoiceMoney($row['consulting_amount_decided'] ?? '') === null ? null : $payment['decided'];
}

function legacyInvoiceCandidate(array $invoice, array $service, array $payments, array $firm, array $bankFirms) {
    if ((string)$invoice['customer_id'] !== (string)$service['customer_id']) return null;
    if (strtoupper($service['is_delete'] ?? 'N') === 'Y' || (isset($service['flow_active']) && (int)$service['flow_active'] === 0)) return null;
    $hints = legacyInvoiceHints($invoice['svc_desc']);
    $stage = legacyInvoiceStage($service['service_type']);
    if ($hints['stages'] && !in_array($stage, $hints['stages'], true)) return null;
    $serviceProducts = legacyInvoiceHints(($service['service_name'] ?? '') . ' ' . $service['service_type'])['products'];
    if ($hints['products'] && $serviceProducts && !array_intersect($hints['products'], $serviceProducts)) return null;
    $gross = legacyInvoiceMoney($invoice['total_amount']);
    $day = legacyInvoiceDay($invoice['invoice_date']);
    if ($gross === null || $gross <= 0 || $day === null) return null;
    $auditDay = legacyInvoiceDay($service['audit_date'] ?? '');
    $auditGap = $auditDay === null ? null : abs($auditDay - $day);
    $firmName = legacyInvoiceText($firm['firm_name'] ?? '');
    $serviceFirm = legacyInvoiceText($service['consulting_firm'] ?? '');
    $firmMatch = $firmName !== '' && $firmName === $serviceFirm;
    $firmConflict = $serviceFirm !== '' && $firmName !== '' && !$firmMatch;
    $reasons = [];
    $score = 0;
    if ($hints['stages']) { $score += $hints['generic_surveillance'] ? 20 : 30; $reasons[] = 'Description agrees with ' . $stage; }
    if ($hints['products'] && array_intersect($hints['products'], $serviceProducts)) { $score += 12; $reasons[] = 'Named service agrees'; }
    if ($firmMatch) { $score += 10; $reasons[] = 'Consulting firm agrees'; }
    $cleared = 0; $decided = 0; $bankMatch = false; $eligible = []; $paymentGap = null;
    foreach ($payments as $row) {
        if ((string)$row['service_id'] !== (string)$service['service_id'] || strtoupper($row['is_delete'] ?? 'N') === 'Y') continue;
        if (!empty($row['invoice_id']) && (int)$row['invoice_id'] !== (int)$invoice['invoice_id']) continue;
        $p = legacyInvoicePayment($row);
        $mapped = $bankFirms[$p['bank']] ?? [];
        if ($mapped && !in_array((string)$invoice['firm_id'], $mapped, true)) continue;
        $p['firm_verified'] = count($mapped) === 1 && (string)$mapped[0] === (string)$invoice['firm_id'];
        if ($mapped && count($mapped) === 1 && $p['cleared'] > 0) $bankMatch = true;
        if ($p['cleared'] < 0 || $p['decided'] < 0) continue;
        $cleared += $p['cleared']; $decided += $p['decided'];
        if ($p['cleared'] > 0) {
            $eligible[] = $p;
            if ($p['day'] !== null && ($paymentGap === null || abs($p['day'] - $day) < abs($paymentGap))) $paymentGap = $p['day'] - $day;
        }
    }
    if ($bankMatch) { $score += 10; $reasons[] = 'Receipt bank code identifies invoice firm'; }
    // A historical firm may change; only a receipt explicitly identifying the
    // invoice firm can override a conflicting service-firm name.
    if ($firmConflict && !$bankMatch) return null;
    if ($firmConflict) $reasons[] = 'Service default firm differs; this receipt explicitly belongs to the invoice firm';
    $exact = [];
    foreach ($eligible as $p) if ($p['cleared'] === $gross) $exact[] = $p;
    usort($exact, function ($a, $b) use ($day) {
        return ($a['day'] === null ? PHP_INT_MAX : abs($a['day'] - $day)) <=> ($b['day'] === null ? PHP_INT_MAX : abs($b['day'] - $day));
    });
    $amountKind = 'none'; $evidenceIds = []; $amountGap = null;
    $receiptAnchor = false;
    if ($exact) {
        $amountKind = 'receipt'; $score += 45;
        $evidenceIds = [$exact[0]['id']];
        $amountGap = $exact[0]['day'] === null ? null : $exact[0]['day'] - $day;
        $receiptAnchor = $exact[0]['firm_verified'] && $amountGap !== null && abs($amountGap) <= 7;
        $reasons[] = 'Invoice gross equals recorded receipt plus explicit adjustments';
    } elseif ($cleared === $gross && $cleared > 0) {
        $amountKind = 'receipt_sum'; $score += 40;
        $evidenceIds = array_column($eligible, 'id');
        // Every dated instalment must be within the cycle window for auto-linking.
        foreach ($eligible as $p) {
            if ($p['day'] === null) { $amountGap = null; break; }
            $gap = $p['day'] - $day;
            if ($amountGap === null || abs($gap) > abs($amountGap)) $amountGap = $gap;
        }
        $receiptAnchor = count($eligible) >= 2 && $auditGap !== null && $auditGap <= 180;
        foreach ($eligible as $p) {
            if (!$p['firm_verified'] || $p['day'] === null || $p['day'] - $day < -180 || $p['day'] - $day > 240) $receiptAnchor = false;
        }
        $reasons[] = 'Invoice gross equals sum of receipts and explicit adjustments';
    } elseif ($decided === $gross && $decided > 0) {
        $amountKind = 'agreed'; $score += 20; $reasons[] = 'Invoice gross equals recorded agreed amount';
    }
    if ($auditGap !== null) {
        $score += $auditGap === 0 ? 40 : ($auditGap <= 7 ? 30 : ($auditGap <= 45 ? 22 : ($auditGap <= 120 ? 12 : 0)));
        $reasons[] = 'Invoice is ' . $auditGap . ' days from audit';
    }
    $timeGap = $amountGap ?? $paymentGap;
    if ($timeGap !== null) {
        $score += abs($timeGap) <= 30 ? 15 : (abs($timeGap) <= 120 ? 10 : (abs($timeGap) <= 240 ? 4 : -15));
        $reasons[] = 'Receipt timing: ' . $timeGap . ' days from invoice';
    }
    // Creation dates are deliberately not matching anchors: imported/renewal
    // cards can have a creation date years away from their actual audit.
    $firmEvidence = $firmMatch || $bankMatch;
    $receiptStrong = in_array($amountKind, ['receipt','receipt_sum'], true) && $amountGap !== null && $amountGap >= -90 && $amountGap <= 240;
    $auditStrong = $hints['stages'] && $auditGap !== null && $auditGap <= 7;
    $strong = $firmEvidence && (($receiptStrong && ($auditGap === null || $auditGap <= 180)) || $auditStrong || ($receiptAnchor && ($auditGap === null || $auditGap <= 180)));
    // Older records sometimes have neither firm name nor bank code. An exact
    // audit date AND exact dated receipt AND compatible stage can still prove
    // the service; missing firm data must not be confused with a firm conflict.
    if (!$firmEvidence && !$firmConflict && $auditGap === 0 && $hints['stages'] && $receiptStrong && abs($amountGap) <= 120) {
        $strong = true;
        $reasons[] = 'Firm metadata missing; exact audit date, stage and dated receipt independently agree';
    }
    if ($hints['products'] && !$serviceProducts) $strong = false; // Product cannot be established from stage alone.
    if ($receiptAnchor) $reasons[] = $amountKind === 'receipt' ? 'Exact amount and receipt-bank firm, within seven days of invoice' : 'Bank-verified instalments and recorded adjustments reconcile invoice within the audit cycle';
    if ($cleared === 0) $reasons[] = 'No receipt recorded for this service/firm; linking will not mark the invoice paid';
    return ['service_id' => (int)$service['service_id'], 'stage' => $stage, 'service_name' => $service['service_name'] ?? '',
        'score' => $score, 'strong' => (bool)$strong, 'audit_strong' => (bool)($auditStrong && $firmEvidence),
        'audit_gap' => $auditGap, 'payment_gap' => $timeGap, 'amount_kind' => $amountKind,
        'receipt_ids' => $evidenceIds, 'cleared_cents' => $cleared, 'agreed_cents' => $decided,
        'firm_evidence' => $firmEvidence, 'service_firm_match' => $firmMatch, 'receipt_anchor' => $receiptAnchor, 'product_verified' => !$hints['products'] || (bool)$serviceProducts, 'reasons' => $reasons];
}

function buildLegacyInvoicePlan(array $data) {
    $firms = []; $bankFirms = []; $services = []; $payments = [];
    foreach ($data['firms'] as $firm) $firms[(string)$firm['consulting_firm_id']] = $firm;
    foreach ($data['banks'] as $bank) {
        if (empty($bank['firm_ids'])) continue;
        $key = legacyInvoiceText($bank['bank_abbr']);
        $bankFirms[$key][] = (string)$bank['firm_ids'];
        $bankFirms[$key] = array_values(array_unique($bankFirms[$key]));
    }
    foreach ($data['services'] as $s) $services[(string)$s['customer_id']][] = $s;
    foreach ($data['payments'] as $p) $payments[(string)$p['service_id']][] = $p;
    $rows = []; $linkedTotals = [];
    foreach ($data['invoices'] as $inv) {
        if (strcasecmp($inv['is_deleted'] ?? 'No', 'No') !== 0) continue;
        $linked = (int)($inv['service_id'] ?? 0);
        $hints = legacyInvoiceHints($inv['svc_desc']);
        $row = ['invoice_id' => (int)$inv['invoice_id'], 'customer_id' => (string)$inv['customer_id'],
            'invoice_no' => ($firms[(string)$inv['firm_id']]['firm_abbrevation'] ?? $inv['firm_id']) . '/' . $inv['invoice_no'],
            'invoice_date' => $inv['invoice_date'], 'gross_cents' => legacyInvoiceMoney($inv['total_amount']),
            'description' => $inv['svc_desc'], 'firm_id' => (string)$inv['firm_id'],
            'old_service_id' => $linked ?: null, 'service_id' => null, 'status' => 'review', 'reasons' => [], 'candidates' => []];
        if ($linked) {
            $key = $linked . ':' . $inv['firm_id'];
            $linkedTotals[$key] = ($linkedTotals[$key] ?? 0) + ($row['gross_cents'] ?? 0);
        }
        if ($hints['invalid'] || $hints['mixed'] || $row['gross_cents'] === null || $row['gross_cents'] <= 0 || legacyInvoiceDay($inv['invoice_date']) === null) {
            $row['status'] = $linked ? 'linked_review' : 'excluded';
            $row['reasons'][] = 'Cancelled/invalid description, mixed services/stages, invalid date or non-positive amount; needs review';
            $rows[] = $row; continue;
        }
        foreach ($services[(string)$inv['customer_id']] ?? [] as $s) {
            $candidate = legacyInvoiceCandidate($inv, $s, $payments[(string)$s['service_id']] ?? [], $firms[(string)$inv['firm_id']] ?? [], $bankFirms);
            if ($candidate) $row['candidates'][] = $candidate;
        }
        usort($row['candidates'], function ($a, $b) { return ($b['score'] <=> $a['score']) ?: ($a['service_id'] <=> $b['service_id']); });
        $top = $row['candidates'][0] ?? null;
        $margin = $top ? $top['score'] - ($row['candidates'][1]['score'] ?? 0) : 0;
        if ($linked) {
            $existing = array_values(array_filter($row['candidates'], function ($c) use ($linked) { return $c['service_id'] === $linked; }));
            $row['status'] = !$existing || ($top && $top['strong'] && $margin >= 20 && $top['service_id'] !== $linked) ? 'linked_review' : 'already_linked';
            $row['reasons'][] = $row['status'] === 'linked_review' ? 'Existing link conflicts with evidence; never silently moved' : 'Existing link retained';
        } elseif ($top) {
            $row['service_id'] = $top['service_id'];
            $row['reasons'] = $top['reasons'];
            $threshold = $top['audit_strong'] && $top['audit_gap'] === 0 ? 70 : 80;
            if ($top['receipt_anchor']) $threshold = 60;
            if ($top['strong'] && $top['score'] >= $threshold && $margin >= 20) $row['status'] = 'auto_link';
            else $row['reasons'][] = $margin < 20 ? 'Competing service has similar evidence' : 'Evidence is insufficient for automatic linking';
            // An invoice may still be unpaid. Its stage, audit date and firm
            // can identify the service independently of receipt capacity.
            if ($top['audit_strong'] && $top['product_verified'] && $margin >= 20) {
                $row['status'] = 'auto_link';
                $row['reasons'] = $top['reasons'];
            }
            if (count($hints['stages']) === 1 && $top['service_firm_match'] && $top['product_verified']
                && $top['audit_gap'] !== null && $top['audit_gap'] <= 30 && $margin >= 20) {
                $otherCycles = array_filter(array_slice($row['candidates'], 1), function ($candidate) {
                    return $candidate['audit_gap'] === null || $candidate['audit_gap'] <= 120;
                });
                if (!$otherCycles) {
                    $row['status'] = 'auto_link';
                    $row['candidates'][0]['audit_strong'] = true;
                    $row['reasons'] = $top['reasons'];
                    $row['reasons'][] = 'Stage, issuing firm and a single nearby audit cycle identify this service independently of settlement';
                }
            }
        } else {
            $row['status'] = 'no_candidate';
            $row['reasons'][] = 'No compatible existing service for this client, stage and firm';
        }
        $rows[] = $row;
    }
    // Joint evaluation: several invoices may be instalments of one service.
    // Do not spend the same receipt again for every equal-amount invoice.
    $groups = [];
    foreach ($rows as $i => $row) {
        if (!$row['old_service_id'] && $row['service_id'] && in_array($row['status'], ['auto_link','review'], true)) $groups[$row['service_id'] . ':' . $row['firm_id']][] = $i;
    }
    foreach ($groups as $key => $indices) {
        $sum = $linkedTotals[$key] ?? 0; $joint = true; $duplicates = [];
        foreach ($indices as $i) {
            $r = $rows[$i]; $c = $r['candidates'][0];
            $sum += $r['gross_cents'];
            $margin = $c['score'] - ($r['candidates'][1]['score'] ?? 0);
            $joint = $joint && $margin >= 20 && $c['firm_evidence'] && $c['product_verified'] && $c['audit_gap'] !== null && $c['audit_gap'] <= 120
                && $c['payment_gap'] !== null && $c['payment_gap'] >= -90 && $c['payment_gap'] <= 240;
            $duplicateKey = $r['invoice_date'] . ':' . $r['gross_cents'] . ':' . legacyInvoiceText($r['description']);
            $duplicates[$duplicateKey][] = $i;
        }
        $capacity = $rows[$indices[0]]['candidates'][0]['cleared_cents'];
        // Resolve competition at receipt level rather than blocking every
        // invoice whose service total exceeds its receipts. A near-date exact
        // match can outrank a months-old same-amount invoice; ties stay open.
        $receiptContenders = []; $receiptWinners = [];
        foreach ($indices as $i) {
            $c = $rows[$i]['candidates'][0];
            if ($c['amount_kind'] === 'receipt' && count($c['receipt_ids']) === 1 && $c['payment_gap'] !== null) {
                $receiptContenders[$c['receipt_ids'][0]][] = $i;
            }
        }
        foreach ($receiptContenders as $receiptId => $contenders) {
            usort($contenders, function ($a, $b) use ($rows) {
                return abs($rows[$a]['candidates'][0]['payment_gap']) <=> abs($rows[$b]['candidates'][0]['payment_gap']);
            });
            $winner = $contenders[0]; $best = $rows[$winner]['candidates'][0];
            $runner = isset($contenders[1]) ? $rows[$contenders[1]]['candidates'][0] : null;
            if (abs($best['payment_gap']) <= 7 && (!$runner || (abs($runner['payment_gap']) - abs($best['payment_gap']) >= 30 && $best['score'] - $runner['score'] >= 20))) {
                $receiptWinners[$winner] = $rows[$winner]['gross_cents'];
            }
        }
        // Existing invoices reserve capacity too. Distinct receipt winners must
        // fit together; no greedy first-invoice-wins allocation is performed.
        $winnersFit = array_sum($receiptWinners) + ($linkedTotals[$key] ?? 0) <= $capacity;
        if (count($indices) > 1 && $joint && $capacity > 0 && $sum === $capacity) {
            foreach ($indices as $i) {
                $rows[$i]['status'] = 'auto_link';
                $rows[$i]['reasons'][] = 'Combined invoices (including existing links) equal service receipts; cycle and firm agree';
            }
        }
        foreach ($indices as $i) {
            $c = $rows[$i]['candidates'][0];
            if ($rows[$i]['status'] === 'auto_link' && !$c['audit_strong'] && $capacity > 0 && $sum > $capacity) {
                if ($winnersFit && isset($receiptWinners[$i])) {
                    $rows[$i]['reasons'][] = 'Exact receipt match wins on date proximity; competing invoices remain unallocated';
                } else {
                    $rows[$i]['status'] = 'review';
                    $rows[$i]['reasons'][] = 'Other invoices compete for these receipts; amount match cannot be reused';
                }
            }
        }
        foreach ($duplicates as $duplicateIndices) if (count($duplicateIndices) > 1) {
            foreach ($duplicateIndices as $i) {
                $rows[$i]['status'] = 'review';
                $rows[$i]['reasons'][] = 'Possible duplicate invoice: same date, amount, description, firm and service';
            }
        }
    }
    // Compare against already filed documents too, including after a retry.
    $duplicates = [];
    foreach ($rows as $row) {
        $key = json_encode([$row['customer_id'], $row['firm_id'], $row['invoice_date'], $row['gross_cents'], legacyInvoiceText($row['description'])]);
        $duplicates[$key] = ($duplicates[$key] ?? 0) + 1;
    }
    foreach ($rows as &$row) {
        if ($row['status'] !== 'auto_link') continue;
        $key = json_encode([$row['customer_id'], $row['firm_id'], $row['invoice_date'], $row['gross_cents'], legacyInvoiceText($row['description'])]);
        if ($duplicates[$key] > 1) {
            $row['status'] = 'review';
            $row['reasons'][] = 'Another active invoice has the same firm, date, amount and description';
        }
    }
    unset($row);
    $summary = [];
    foreach ($rows as $r) $summary[$r['status']] = ($summary[$r['status']] ?? 0) + 1;
    return ['version' => 1, 'summary' => $summary, 'rows' => $rows];
}

function loadLegacyInvoiceData(PDO $db, $customerId = null, $lock = false) {
    if ($lock && !$db->inTransaction()) throw new LogicException('Locking requires a transaction.');
    $suffix = $lock ? ' FOR UPDATE' : '';
    $where = $customerId === null ? '' : ' WHERE customer_id = ?';
    $args = $customerId === null ? [] : [(string)$customerId];
    $data = [];
    foreach (['invoices' => 'invoice_details', 'services' => 'services'] as $key => $table) {
        $stmt = $db->prepare('SELECT * FROM ' . $table . $where . ' ORDER BY ' . ($key === 'invoices' ? 'invoice_id' : 'service_id') . $suffix);
        $stmt->execute($args); $data[$key] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $stmt = $db->prepare('SELECT c.* FROM consulting c JOIN services s ON s.service_id = c.service_id' . ($customerId === null ? '' : ' WHERE s.customer_id = ?') . ' ORDER BY c.consulting_id' . $suffix);
    $stmt->execute($args); $data['payments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($data['payments'] as &$payment) $payment += ['invoice_id' => null];
    unset($payment);
    $data['firms'] = $db->query('SELECT consulting_firm_id, firm_name, firm_abbrevation FROM consulting_firm ORDER BY consulting_firm_id' . $suffix)->fetchAll(PDO::FETCH_ASSOC);
    $data['banks'] = $db->query('SELECT firm_ids, bank_abbr FROM consulting_abbrevation ORDER BY id' . $suffix)->fetchAll(PDO::FETCH_ASSOC);
    // Read only: do not invoke legacy assignment/schema migration during an audit.
    $flows = [];
    try {
        $stmt = $db->prepare('SELECT * FROM customer_service_flow' . $where . ' ORDER BY id' . $suffix);
        $stmt->execute($args);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $flow) $flows[(string)$flow['service_id']] = $flow;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
    foreach ($data['services'] as &$s) {
        $flow = $flows[(string)$s['service_id']] ?? null;
        if ($flow && (string)$flow['customer_id'] === (string)$s['customer_id']) {
            $s['service_name'] = $flow['service_name']; $s['flow_active'] = $flow['active'];
        }
    }
    unset($s);
    return $data;
}

function legacyReceiptPlanForInvoices(array $data, array $plan) {
    require_once __DIR__ . '/receipt_invoice_links.php';
    $services = [];
    foreach ($plan['rows'] as $row) {
        if ($row['status'] === 'auto_link') $services[$row['invoice_id']] = $row['service_id'];
        // A conflicting existing service must be reviewed before its receipts.
        if ($row['status'] === 'linked_review') $services[$row['invoice_id']] = 0;
    }
    return planReceiptInvoiceLinks($data, $services);
}

function applyLegacyInvoiceReport(PDO $db, array $report) {
    if (!in_array($report['version'] ?? 0, [1, 2], true) || !array_key_exists('customer_id', $report)) throw new RuntimeException('Invalid preview report.');
    $db->beginTransaction();
    try {
        $data = loadLegacyInvoiceData($db, $report['customer_id'], true);
        if (!hash_equals($report['snapshot_sha256'], hash('sha256', json_encode($data)))) throw new RuntimeException('Data changed since preview. Generate a fresh preview; nothing was linked.');
        $plan = buildLegacyInvoicePlan($data);
        if ($plan !== $report['plan']) throw new RuntimeException('Rules or report changed. Generate a fresh preview.');
        $receipts = [];
        if ($report['version'] === 2) {
            $receipts = legacyReceiptPlanForInvoices($data, $plan);
            if ($receipts !== $report['receipt_links']) throw new RuntimeException('Receipt assignments changed. Generate a fresh preview.');
        }
        $batch = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(6)); $count = 0;
        $originals = [];
        foreach ($data['invoices'] as $invoice) $originals[(int)$invoice['invoice_id']] = $invoice;
        foreach ($plan['rows'] as $row) {
            if ($row['status'] !== 'auto_link') continue;
            $stmt = $db->prepare("UPDATE invoice_details SET service_id = ? WHERE invoice_id = ? AND customer_id = ? AND COALESCE(service_id,0) = 0 AND is_deleted = 'No'");
            $stmt->execute([$row['service_id'], $row['invoice_id'], $row['customer_id']]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Invoice changed; aborting entire batch.');
            $stmt = $db->prepare('SELECT * FROM invoice_details WHERE invoice_id = ?');
            $stmt->execute([$row['invoice_id']]); $snapshot = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt = $db->prepare('INSERT INTO legacy_invoice_link_audit (batch_id,invoice_id,customer_id,old_service_id,new_service_id,evidence,invoice_snapshot) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$batch, $row['invoice_id'], $row['customer_id'], $originals[$row['invoice_id']]['service_id'], $row['service_id'], json_encode($row), json_encode($snapshot)]);
            $count++;
        }
        foreach ($receipts as $rid => $invoiceId) {
            $stmt = $db->prepare('UPDATE consulting SET invoice_id = ? WHERE consulting_id = ? AND invoice_id IS NULL');
            $stmt->execute([$invoiceId, $rid]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Receipt changed. Generate a fresh preview.');
            $stmt = $db->prepare('INSERT INTO legacy_receipt_link_audit (batch_id,consulting_id,invoice_id) VALUES (?,?,?)');
            $stmt->execute([$batch, $rid, $invoiceId]);
        }
        $db->commit();
        return ['batch_id' => $batch, 'linked' => $count, 'receipt_links' => count($receipts)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function rollbackLegacyInvoiceBatch(PDO $db, $batch, $includeReceipts = false) {
    $db->beginTransaction();
    try {
        // Lock invoices before audit rows, matching the apply lock order.
        $stmt = $db->prepare('SELECT invoice_id FROM legacy_invoice_link_audit WHERE batch_id = ? AND rolled_back_at IS NULL ORDER BY invoice_id');
        $stmt->execute([$batch]); $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $receiptCount = 0;
        $current = [];
        foreach ($ids as $id) {
            $stmt = $db->prepare('SELECT * FROM invoice_details WHERE invoice_id = ? FOR UPDATE');
            $stmt->execute([$id]); $current[$id] = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        $stmt = $db->prepare('SELECT * FROM legacy_invoice_link_audit WHERE batch_id = ? AND rolled_back_at IS NULL ORDER BY invoice_id FOR UPDATE');
        $stmt->execute([$batch]); $auditRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($auditRows) !== count($ids)) throw new RuntimeException('Batch changed; retry rollback.');
        if ($includeReceipts) {
            $stmt = $db->prepare('SELECT consulting_id, invoice_id FROM legacy_receipt_link_audit WHERE batch_id = ? AND rolled_back_at IS NULL ORDER BY consulting_id FOR UPDATE');
            $stmt->execute([$batch]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $link) {
                $undo = $db->prepare('UPDATE consulting SET invoice_id = NULL WHERE consulting_id = ? AND invoice_id = ?');
                $undo->execute([$link['consulting_id'], $link['invoice_id']]);
                if ($undo->rowCount() !== 1) throw new RuntimeException('Receipt assignment changed since reconciliation.');
                $receiptCount++;
            }
            $stmt = $db->prepare('UPDATE legacy_receipt_link_audit SET rolled_back_at = CURRENT_TIMESTAMP WHERE batch_id = ? AND rolled_back_at IS NULL');
            $stmt->execute([$batch]);
        }
        if (!$ids && !$receiptCount) throw new RuntimeException('No active entries in that batch.');
        foreach ($auditRows as $audit) {
            if ($includeReceipts) {
                $attached = $db->prepare('SELECT consulting_id FROM consulting WHERE invoice_id = ? LIMIT 1 FOR UPDATE');
                $attached->execute([$audit['invoice_id']]);
                if ($attached->fetchColumn()) throw new RuntimeException('Other receipts now use this invoice. Review its assignments first.');
            }
            if ($current[$audit['invoice_id']] !== json_decode($audit['invoice_snapshot'], true)) throw new RuntimeException('Invoice changed since reconciliation: ' . $audit['invoice_id'] . '. No links reverted.');
            $stmt = $db->prepare('UPDATE invoice_details SET service_id = ? WHERE invoice_id = ?');
            $stmt->execute([$audit['old_service_id'], $audit['invoice_id']]);
            $stmt = $db->prepare('UPDATE legacy_invoice_link_audit SET rolled_back_at = CURRENT_TIMESTAMP WHERE id = ?');
            $stmt->execute([$audit['id']]);
        }
        $db->commit(); return count($auditRows) + $receiptCount;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function ensureLegacyLinkAudit(PDO $db) {
    $engines = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('invoice_details','services','consulting','consulting_firm','consulting_abbrevation','customer_service_flow','legacy_invoice_link_audit','legacy_receipt_link_audit')")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($engines as $table) if (strcasecmp($table['ENGINE'], 'InnoDB') !== 0) throw new RuntimeException('Transactional reconciliation requires InnoDB: ' . $table['TABLE_NAME']);
    // DDL must be outside the transaction; invoice updates + audit are atomic.
    $db->exec("CREATE TABLE IF NOT EXISTS legacy_invoice_link_audit (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, batch_id VARCHAR(64) NOT NULL,
        invoice_id INT NOT NULL, customer_id VARCHAR(100) NOT NULL,
        old_service_id INT NULL, new_service_id INT NOT NULL,
        evidence LONGTEXT NOT NULL, invoice_snapshot LONGTEXT NOT NULL,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        rolled_back_at TIMESTAMP NULL, KEY batch_lookup (batch_id), KEY invoice_lookup (invoice_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS legacy_receipt_link_audit (
        batch_id VARCHAR(64) NOT NULL, consulting_id INT NOT NULL, invoice_id INT NOT NULL,
        rolled_back_at TIMESTAMP NULL, PRIMARY KEY(batch_id,consulting_id)
    ) ENGINE=InnoDB");
}

function legacyLinkReport(array $data, $customer) {
    $report = ['version' => 2, 'customer_id' => $customer,
        'snapshot_sha256' => hash('sha256', json_encode($data)), 'plan' => buildLegacyInvoicePlan($data)];
    $report['receipt_links'] = legacyReceiptPlanForInvoices($data, $report['plan']);
    return $report;
}
