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

function ensureConsultingFirmBanksSchema(PDO $db) {
    if ($db->inTransaction()) throw new LogicException('Schema must be checked before starting a transaction.');
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $db->exec("CREATE TABLE IF NOT EXISTS consulting_firm_banks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            consulting_firm_id INTEGER NOT NULL,
            bank_name TEXT NOT NULL DEFAULT '',
            bank_account_no TEXT NOT NULL DEFAULT '',
            bank_address TEXT NOT NULL DEFAULT '',
            ifsc_code TEXT NOT NULL DEFAULT '',
            micr_no TEXT NOT NULL DEFAULT '',
            bank_abbr TEXT NOT NULL DEFAULT '',
            is_primary INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");
        return;
    }
    $db->exec("CREATE TABLE IF NOT EXISTS `consulting_firm_banks` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `consulting_firm_id` INT NOT NULL,
        `bank_name` VARCHAR(100) NOT NULL DEFAULT '',
        `bank_account_no` VARCHAR(50) NOT NULL DEFAULT '',
        `bank_address` VARCHAR(255) NOT NULL DEFAULT '',
        `ifsc_code` VARCHAR(30) NOT NULL DEFAULT '',
        `micr_no` VARCHAR(30) NOT NULL DEFAULT '',
        `bank_abbr` VARCHAR(50) NOT NULL DEFAULT '',
        `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX `idx_consulting_firm_banks_firm` (`consulting_firm_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function loadConsultingFirmBanks(PDO $db) {
    try {
        return $db->query('SELECT * FROM consulting_firm_banks ORDER BY is_primary DESC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

function validateConsultingFirmBanks(array $rows) {
    $cleaned = [];
    $seenAccounts = [];
    $seenAbbrs = [];
    foreach ($rows as $index => $row) {
        $bankName = trim((string)($row['bank_name'] ?? ''));
        $accNo = trim((string)($row['bank_account_no'] ?? ''));
        $bankAddress = trim((string)($row['bank_address'] ?? ''));
        $ifsc = strtoupper(trim((string)($row['ifsc_code'] ?? '')));
        $micr = trim((string)($row['micr_no'] ?? ''));
        $abbr = trim((string)($row['bank_abbr'] ?? ''));

        if ($bankName === '' && $accNo === '' && $bankAddress === '' && $ifsc === '' && $micr === '' && $abbr === '') {
            continue;
        }
        $rowNum = $index + 1;
        if ($bankName === '') {
            throw new InvalidArgumentException("Bank Account #{$rowNum}: Bank Name is required.");
        }
        if ($accNo === '') {
            throw new InvalidArgumentException("Bank Account #{$rowNum}: Account No. is required.");
        }
        if (!preg_match('/^[A-Za-z0-9\-\/\s]{4,35}$/', $accNo) || preg_match_all('/[0-9]/', $accNo) < 4) {
            throw new InvalidArgumentException("Bank Account #{$rowNum}: Enter a valid Account No. (at least 4 digits).");
        }
        if ($ifsc !== '' && !preg_match('/^[A-Z0-9]{4,20}$/', $ifsc)) {
            throw new InvalidArgumentException("Bank Account #{$rowNum}: IFSC Code must be alphanumeric.");
        }
        $accKey = strtolower(preg_replace('/\s+/', '', $accNo));
        if (isset($seenAccounts[$accKey])) {
            throw new InvalidArgumentException("Duplicate Account No. ({$accNo}) in the same consulting firm.");
        }
        $seenAccounts[$accKey] = true;

        if ($abbr !== '') {
            $abbrKey = strtolower($abbr);
            if (isset($seenAbbrs[$abbrKey])) {
                throw new InvalidArgumentException("Duplicate Bank Abbreviation ({$abbr}) in the same consulting firm.");
            }
            $seenAbbrs[$abbrKey] = true;
        }

        $cleaned[] = [
            'bank_name' => $bankName,
            'bank_account_no' => $accNo,
            'bank_address' => $bankAddress,
            'ifsc_code' => $ifsc,
            'micr_no' => $micr,
            'bank_abbr' => $abbr,
        ];
    }
    return $cleaned;
}

function saveConsultingFirmBanks(PDO $db, $firmId, array $banks) {
    $firmId = (int)$firmId;
    if ($firmId <= 0) return;
    $db->prepare('DELETE FROM consulting_firm_banks WHERE consulting_firm_id = ?')->execute([$firmId]);
    $insert = $db->prepare('INSERT INTO consulting_firm_banks (consulting_firm_id, bank_name, bank_account_no, bank_address, ifsc_code, micr_no, bank_abbr, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($banks as $i => $bank) {
        $insert->execute([
            $firmId,
            $bank['bank_name'],
            $bank['bank_account_no'],
            $bank['bank_address'],
            $bank['ifsc_code'],
            $bank['micr_no'],
            $bank['bank_abbr'],
            $i === 0 ? 1 : 0,
        ]);
    }
    $primary = $banks[0] ?? ['bank_name' => '', 'bank_account_no' => '', 'bank_address' => '', 'ifsc_code' => '', 'micr_no' => ''];
    $db->prepare('UPDATE consulting_firm SET bank_name = ?, bank_account_no = ?, bank_address = ?, ifsc_code = ?, micr_no = ? WHERE consulting_firm_id = ?')
        ->execute([$primary['bank_name'], $primary['bank_account_no'], $primary['bank_address'], $primary['ifsc_code'], $primary['micr_no'], $firmId]);
}

function collectPostedConsultingFirmBanks(array $post, $isEdit = false) {
    $kName = $isEdit ? 'editFirmBankName' : 'firmBankName';
    $kAcc = $isEdit ? 'editFirmBankAccountNo' : 'firmBankAccountNo';
    $kAbbr = $isEdit ? 'editFirmBankAbbr' : 'firmBankAbbr';
    $kIfsc = $isEdit ? 'editFirmBankIfsc' : 'firmBankIfsc';
    $kMicr = $isEdit ? 'editFirmBankMicr' : 'firmBankMicr';
    $kAddr = $isEdit ? 'editFirmBankAddress' : 'firmBankAddress';

    if (isset($post[$kName]) || isset($post[$kAcc]) || isset($post[$kAbbr])) {
        $names = (array)($post[$kName] ?? []);
        $accs = (array)($post[$kAcc] ?? []);
        $abbrs = (array)($post[$kAbbr] ?? []);
        $ifscs = (array)($post[$kIfsc] ?? []);
        $micrs = (array)($post[$kMicr] ?? []);
        $addrs = (array)($post[$kAddr] ?? []);
        $max = max(count($names), count($accs), count($abbrs), count($ifscs), count($micrs), count($addrs));
        $rows = [];
        for ($i = 0; $i < $max; $i++) {
            $rows[] = [
                'bank_name' => $names[$i] ?? '',
                'bank_account_no' => $accs[$i] ?? '',
                'bank_abbr' => $abbrs[$i] ?? '',
                'ifsc_code' => $ifscs[$i] ?? '',
                'micr_no' => $micrs[$i] ?? '',
                'bank_address' => $addrs[$i] ?? '',
            ];
        }
        return $rows;
    }

    $legacyName = trim((string)($post[$isEdit ? 'editbankName' : 'bankName'] ?? ''));
    $legacyAcc = trim((string)($post[$isEdit ? 'editbankAcNo' : 'bankAcNo'] ?? ''));
    $legacyAddr = trim((string)($post[$isEdit ? 'editbankAddress' : 'bankAddress'] ?? ''));
    $legacyIfsc = trim((string)($post[$isEdit ? 'editifscCode' : 'ifscCode'] ?? ''));
    $legacyMicr = trim((string)($post[$isEdit ? 'editmicrNo' : 'micrNo'] ?? ''));
    if ($legacyName === '' && $legacyAcc === '' && $legacyAddr === '' && $legacyIfsc === '' && $legacyMicr === '') {
        return [];
    }
    return [[
        'bank_name' => $legacyName,
        'bank_account_no' => $legacyAcc,
        'bank_address' => $legacyAddr,
        'ifsc_code' => $legacyIfsc,
        'micr_no' => $legacyMicr,
        'bank_abbr' => '',
    ]];
}

function syncConsultingFirmAbbrs(PDO $db, $firmId, array $banks, array $legacyAbbrs = []) {
    $firmId = (int)$firmId;
    if ($firmId <= 0) return;
    $abbrs = [];
    foreach ($banks as $bank) {
        $abbr = trim((string)($bank['bank_abbr'] ?? ''));
        if ($abbr !== '' && !in_array($abbr, $abbrs, true)) {
            $abbrs[] = $abbr;
        }
    }
    if (!$abbrs) {
        foreach ($legacyAbbrs as $abbr) {
            $abbr = trim((string)$abbr);
            if ($abbr !== '' && !in_array($abbr, $abbrs, true)) {
                $abbrs[] = $abbr;
            }
        }
    }
    $db->prepare('DELETE FROM consulting_abbrevation WHERE firm_ids = ?')->execute([$firmId]);
    $insert = $db->prepare('INSERT INTO consulting_abbrevation (firm_ids, bank_abbr) VALUES (?, ?)');
    foreach ($abbrs as $abbr) {
        $insert->execute([$firmId, $abbr]);
    }
}

function deriveBankAbbrFromName($bankName) {
    $raw = trim((string)$bankName);
    if ($raw === '') return '';
    $lower = strtolower($raw);
    $known = [
        'idbi' => 'IDBI',
        'hdfc' => 'HDFC',
        'icici' => 'ICICI',
        'state bank' => 'SBI',
        'sbi' => 'SBI',
        'axis' => 'AXIS',
        'kotak' => 'KOTAK',
        'lonavala sahakari' => 'LSB',
        'lonavla sahkari' => 'LSB',
        'bank of baroda' => 'BOB',
        'bank of india' => 'BOI',
        'bank of maharashtra' => 'BOM',
        'punjab national' => 'PNB',
        'union bank' => 'UBI',
        'canara' => 'CANARA',
        'yes bank' => 'YES',
        'indusind' => 'INDUSIND',
    ];
    foreach ($known as $needle => $abbr) {
        if (strpos($lower, $needle) !== false) return $abbr;
    }
    $clean = preg_replace('/[^a-zA-Z0-9\s]/', ' ', $raw);
    $words = preg_split('/\s+/', trim($clean));
    $stop = ['bank', 'ltd', 'limited', 'co', 'operative', 'coop', 'of', 'india', 'branch', 'the'];
    $kept = [];
    foreach ($words as $w) {
        if ($w !== '' && !in_array(strtolower($w), $stop, true)) {
            $kept[] = $w;
        }
    }
    if (count($kept) >= 2) {
        $initials = '';
        foreach ($kept as $w) $initials .= strtoupper($w[0]);
        return substr($initials, 0, 6);
    }
    if (count($kept) === 1) {
        return strtoupper(substr($kept[0], 0, 8));
    }
    return strtoupper(substr(preg_replace('/\s+/', '', $clean), 0, 8));
}

function resolveBankOnlyAbbr($bankName, $bankAbbr = '', $firmAbbr = '') {
    $bankAbbr = trim((string)$bankAbbr);
    $firmAbbr = trim((string)$firmAbbr);
    $bankName = trim((string)$bankName);
    if ($bankAbbr !== '' && ($firmAbbr === '' || strcasecmp($bankAbbr, $firmAbbr) !== 0)) {
        return $bankAbbr;
    }
    $derived = deriveBankAbbrFromName($bankName);
    if ($derived !== '') return $derived;
    return ($firmAbbr !== '' && strcasecmp($bankAbbr, $firmAbbr) === 0) ? '' : $bankAbbr;
}

function consultingFirmBankOptions(array $firms, array $abbrRows, array $firmBankRows = []) {
    $abbrsByFirmId = [];
    foreach ($abbrRows as $row) {
        $abbr = trim((string)($row['bank_abbr'] ?? ''));
        if ($abbr === '') continue;
        foreach (explode(',', (string)($row['firm_ids'] ?? '')) as $fid) {
            $fid = trim($fid);
            if ($fid !== '') {
                $abbrsByFirmId[$fid][] = $abbr;
            }
        }
    }
    $banksByFirmId = [];
    foreach ($firmBankRows as $row) {
        $fid = trim((string)($row['consulting_firm_id'] ?? ''));
        if ($fid !== '') {
            $banksByFirmId[$fid][] = $row;
        }
    }
    $byFirmName = [];
    foreach ($firms as $firm) {
        $firmName = trim((string)($firm['firm_name'] ?? ''));
        $firmId = (string)($firm['consulting_firm_id'] ?? '');
        $firmAbbr = trim((string)($firm['firm_abbrevation'] ?? ''));
        if ($firmName === '' || $firmId === '') continue;
        $options = [];
        $seenValues = [];
        $firmBanks = $banksByFirmId[$firmId] ?? [];
        $abbrs = array_values(array_unique($abbrsByFirmId[$firmId] ?? []));

        if ($firmBanks) {
            foreach ($firmBanks as $idx => $fb) {
                $bankName = trim((string)($fb['bank_name'] ?? ''));
                $bankAcc = trim((string)($fb['bank_account_no'] ?? ''));
                $rawAbbr = trim((string)($fb['bank_abbr'] ?? ''));
                if ($rawAbbr === '' && $idx === 0 && count($firmBanks) === 1 && count($abbrs) === 1) {
                    $rawAbbr = $abbrs[0];
                }
                $abbr = resolveBankOnlyAbbr($bankName, $rawAbbr, $firmAbbr);
                if ($bankName === '' && $bankAcc === '' && $abbr === '') continue;
                $val = $abbr !== ''
                    ? $abbr
                    : (($bankName !== '' && $bankAcc !== '') ? $bankName . ' - ' . $bankAcc : ($bankAcc !== '' ? $bankAcc : $bankName));
                $detailParts = [];
                if ($bankName !== '') $detailParts[] = $bankName;
                if ($bankAcc !== '') $detailParts[] = $bankAcc;
                $detail = implode(' - ', $detailParts);
                $lbl = ($abbr !== '' && $detail !== '') ? $abbr . ' (' . $detail . ')' : ($abbr !== '' ? $abbr : $detail);
                $key = strtolower($val);
                if (!isset($seenValues[$key])) {
                    $options[] = ['value' => $val, 'label' => $lbl, 'bank_name' => $bankName, 'bank_account_no' => $bankAcc];
                    $seenValues[$key] = true;
                }
            }
            foreach ($abbrs as $rawAbbr) {
                $abbr = resolveBankOnlyAbbr('', $rawAbbr, $firmAbbr);
                if ($abbr === '') continue;
                $key = strtolower($abbr);
                if (!isset($seenValues[$key])) {
                    $options[] = ['value' => $abbr, 'label' => $abbr, 'bank_name' => '', 'bank_account_no' => ''];
                    $seenValues[$key] = true;
                }
            }
        } else {
            $bankName = trim((string)($firm['bank_name'] ?? ''));
            $bankAcc = trim((string)($firm['bank_account_no'] ?? ''));
            $resolvedFromAbbrs = [];
            foreach ($abbrs as $rawAbbr) {
                $abbr = resolveBankOnlyAbbr(count($abbrs) === 1 ? $bankName : '', $rawAbbr, $firmAbbr);
                if ($abbr !== '' && !isset($seenValues[strtolower($abbr)])) {
                    $resolvedFromAbbrs[] = $abbr;
                    $seenValues[strtolower($abbr)] = true;
                }
            }
            if ($resolvedFromAbbrs) {
                $extraParts = [];
                if ($bankName !== '') $extraParts[] = $bankName;
                if ($bankAcc !== '') $extraParts[] = $bankAcc;
                $singleExtra = count($resolvedFromAbbrs) === 1 ? implode(' - ', $extraParts) : '';
                foreach ($resolvedFromAbbrs as $abbr) {
                    $options[] = [
                        'value' => $abbr,
                        'label' => $singleExtra !== '' ? $abbr . ' (' . $singleExtra . ')' : $abbr,
                        'bank_name' => count($resolvedFromAbbrs) === 1 ? $bankName : '',
                        'bank_account_no' => count($resolvedFromAbbrs) === 1 ? $bankAcc : '',
                    ];
                }
            } elseif ($bankName !== '' || $bankAcc !== '') {
                $abbr = resolveBankOnlyAbbr($bankName, '', $firmAbbr);
                $val = $abbr !== '' ? $abbr : (($bankName !== '' && $bankAcc !== '') ? $bankName . ' - ' . $bankAcc : ($bankAcc !== '' ? $bankAcc : $bankName));
                $detail = implode(' - ', array_filter([$bankName, $bankAcc], 'strlen'));
                $lbl = ($abbr !== '' && $detail !== '') ? $abbr . ' (' . $detail . ')' : $val;
                $options[] = ['value' => $val, 'label' => $lbl, 'bank_name' => $bankName, 'bank_account_no' => $bankAcc];
            }
        }
        $byFirmName[$firmName] = $options;
    }
    return $byFirmName;
}

function isValidConsultingBankForFirm(array $bankOptionsByFirm, $firmName, $bankValue) {
    $bankValue = trim((string)$bankValue);
    if ($bankValue === '') return true;
    $options = resolveFirmBankOptions($bankOptionsByFirm, $firmName);
    if (!$options) return true;
    foreach ($options as $opt) {
        if (strcasecmp((string)($opt['value'] ?? ''), $bankValue) === 0) return true;
    }
    return false;
}

function fetchConsultingFirmBankContext(PDO $db) {
    try {
        $firms = $db->query('SELECT * FROM consulting_firm')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [[], [], []];
    }
    $abbrRows = [];
    try {
        $abbrRows = $db->query("SELECT firm_ids, bank_abbr FROM consulting_abbrevation WHERE firm_ids IS NOT NULL AND TRIM(firm_ids) <> '' AND bank_abbr IS NOT NULL AND TRIM(bank_abbr) <> '' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
    return [$firms, $abbrRows, loadConsultingFirmBanks($db)];
}

function loadConsultingFirmBankOptionsMap(PDO $db) {
    [$firms, $abbrRows, $bankRows] = fetchConsultingFirmBankContext($db);
    return consultingFirmBankOptions($firms, $abbrRows, $bankRows);
}

function consultingFirmInvoiceBankLabelsFromData(array $firms, array $abbrRows, array $firmBankRows = []) {
    $abbrsByFirmId = [];
    foreach ($abbrRows as $row) {
        $abbr = trim((string)($row['bank_abbr'] ?? ''));
        if ($abbr === '') continue;
        foreach (explode(',', (string)($row['firm_ids'] ?? '')) as $fid) {
            $fid = trim($fid);
            if ($fid !== '' && !in_array($abbr, $abbrsByFirmId[$fid] ?? [], true)) {
                $abbrsByFirmId[$fid][] = $abbr;
            }
        }
    }
    $banksByFirmId = [];
    foreach ($firmBankRows as $row) {
        $fid = trim((string)($row['consulting_firm_id'] ?? ''));
        if ($fid !== '') $banksByFirmId[$fid][] = $row;
    }

    $labels = [];
    foreach ($firms as $firm) {
        $fid = trim((string)($firm['consulting_firm_id'] ?? ''));
        if ($fid === '') continue;
        $firmName = trim((string)($firm['firm_name'] ?? ''));
        $firmAbbr = trim((string)($firm['firm_abbrevation'] ?? ''));
        $shortParts = [];
        $detailParts = [];

        $firmBanks = $banksByFirmId[$fid] ?? [];
        if ($firmBanks) {
            foreach ($firmBanks as $fb) {
                $bName = trim((string)($fb['bank_name'] ?? ''));
                $bAcc = trim((string)($fb['bank_account_no'] ?? ''));
                $abbr = resolveBankOnlyAbbr($bName, $fb['bank_abbr'] ?? '', $firmAbbr);
                $short = $abbr !== '' ? $abbr : ($bName !== '' ? $bName : $bAcc);
                if ($short !== '' && !in_array($short, $shortParts, true)) $shortParts[] = $short;
                $detail = implode(' - ', array_filter([$bName, $bAcc], 'strlen'));
                if ($detail !== '') $detailParts[] = ($abbr !== '' ? $abbr . ': ' : '') . $detail;
            }
        } else {
            $bName = trim((string)($firm['bank_name'] ?? ''));
            $bAcc = trim((string)($firm['bank_account_no'] ?? ''));
            $rawAbbrs = $abbrsByFirmId[$fid] ?? [];
            foreach ($rawAbbrs as $rawAbbr) {
                $abbr = resolveBankOnlyAbbr(count($rawAbbrs) === 1 ? $bName : '', $rawAbbr, $firmAbbr);
                if ($abbr !== '' && !in_array($abbr, $shortParts, true)) $shortParts[] = $abbr;
            }
            if (!$shortParts && ($bName !== '' || $bAcc !== '')) {
                $derived = resolveBankOnlyAbbr($bName, '', $firmAbbr);
                $shortParts[] = $derived !== '' ? $derived : ($bName !== '' ? $bName : $bAcc);
            }
            $detail = implode(' - ', array_filter([$bName, $bAcc], 'strlen'));
            if ($detail !== '') $detailParts[] = $detail;
        }

        $display = $shortParts[0] ?? 'Bank N/A';
        $titleParts = array_filter([$firmName, implode(' | ', $detailParts)], 'strlen');
        $labels[$fid] = [
            'label' => $display,
            'all_labels' => $shortParts,
            'title' => implode(' — ', $titleParts),
        ];
    }
    return $labels;
}

function consultingFirmInvoiceBankLabels(PDO $db) {
    [$firms, $abbrRows, $bankRows] = fetchConsultingFirmBankContext($db);
    return consultingFirmInvoiceBankLabelsFromData($firms, $abbrRows, $bankRows);
}

function resolveInvoiceDisplayBank(array $invoice, array $consultingList, array $invoiceFirmBankLabels, array $firmsById = []) {
    $firmId = trim((string)($invoice['firm_id'] ?? ''));
    $firmMeta = $invoiceFirmBankLabels[$firmId] ?? null;
    $firmRow = $firmsById[$firmId] ?? [];
    $firmName = trim((string)($firmRow['firm_name'] ?? ($invoice['firm_name'] ?? '')));
    $firmAbbr = trim((string)($firmRow['firm_abbrevation'] ?? ($invoice['firm_abbrevation'] ?? '')));

    $explicit = trim((string)($invoice['bank_abbr'] ?? ''));
    if ($explicit !== '') {
        $resolved = resolveBankOnlyAbbr('', $explicit, $firmAbbr);
        $label = $resolved !== '' ? $resolved : $explicit;
        return ['label' => $label, 'title' => $firmName !== '' ? $firmName . ' — ' . $label : $label, 'explicit' => true];
    }

    $invId = (int)($invoice['invoice_id'] ?? 0);
    $linkedBank = '';
    $serviceBanks = [];
    foreach ($consultingList as $c) {
        $b = trim((string)($c['bank_ac'] ?? ''));
        if ($b === '') continue;
        $serviceBanks[$b] = true;
        if ($invId > 0 && (int)($c['invoice_id'] ?? 0) === $invId && $linkedBank === '') {
            $linkedBank = $b;
        }
    }
    $chosenReceiptBank = $linkedBank !== '' ? $linkedBank : (count($serviceBanks) === 1 ? (string)array_key_first($serviceBanks) : '');
    if ($chosenReceiptBank !== '') {
        $fallbackBankName = trim((string)($firmRow['bank_name'] ?? ''));
        $resolved = resolveBankOnlyAbbr(strcasecmp($chosenReceiptBank, $firmAbbr) === 0 ? $fallbackBankName : '', $chosenReceiptBank, $firmAbbr);
        $label = $resolved !== '' ? $resolved : $chosenReceiptBank;
        return ['label' => $label, 'title' => $firmMeta['title'] ?? $firmName, 'explicit' => false];
    }

    return [
        'label' => $firmMeta['label'] ?? 'Bank N/A',
        'title' => $firmMeta['title'] ?? $firmName,
        'explicit' => false,
    ];
}

function findConsultingFirmBankRow(PDO $db, $firmId, $bankAbbr) {
    $firmId = (int)$firmId;
    $bankAbbr = trim((string)$bankAbbr);
    if ($firmId <= 0 || $bankAbbr === '') return null;
    foreach (loadConsultingFirmBanks($db) as $row) {
        if ((int)($row['consulting_firm_id'] ?? 0) === $firmId && strcasecmp(trim((string)($row['bank_abbr'] ?? '')), $bankAbbr) === 0) {
            return $row;
        }
    }
    return null;
}

function resolveFirmBankOptions(array $bankOptionsByFirm, $firmName) {
    $firmName = trim((string)$firmName);
    if ($firmName === '') return [];
    if (isset($bankOptionsByFirm[$firmName])) return $bankOptionsByFirm[$firmName];
    foreach ($bankOptionsByFirm as $name => $options) {
        if (strcasecmp($name, $firmName) === 0) return $options;
    }
    return [];
}

function receiptBankSelect(array $bankOptions, $selected, $serviceId, $access = '') {
    $selected = trim((string)$selected);
    $disabledAttr = ($access === 'readonly') ? ' disabled' : '';
    $html = '<select data-row-id="' . htmlspecialchars((string)$serviceId, ENT_QUOTES, 'UTF-8') . '" class="consultingBankAcccountNo form-control" name="consultingBankAcccountNo" aria-label="Bank account"' . $disabledAttr . '>';
    $html .= '<option value="">Bank / A/c</option>';
    $found = ($selected === '');
    foreach ($bankOptions as $opt) {
        $val = (string)($opt['value'] ?? '');
        $lbl = (string)($opt['label'] ?? $val);
        if ($val === '') continue;
        $isSelected = ($selected !== '' && strcasecmp($selected, $val) === 0);
        if ($isSelected) $found = true;
        $html .= '<option value="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '"' . ($isSelected ? ' selected' : '') . '>'
            . htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    if (!$found) {
        $html .= '<option value="' . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . '" selected>'
            . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    return $html . '</select>';
}

function receiptInvoiceSelect(array $invoices, $selected, $access, array $otherInvoices = [], $savedId = null) {
    $savedValue = $savedId === null ? (int)$selected : (int)$savedId;
    $changedAttr = ((int)$selected !== $savedValue) ? ' data-changed="1"' : '';
    $html = '<select class="receipt-invoice-select" data-saved="' . $savedValue . '"' . $changedAttr . ' aria-label="Invoice for receipt"' . ($access === 'readonly' ? ' disabled' : '') . '>';
    $html .= '<option value="0">No invoice</option>';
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
        'invoice_details' => [
            'service_id' => 'INT NULL',
            'bank_abbr' => 'VARCHAR(50) NULL',
        ],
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
    ensureConsultingFirmBanksSchema($db);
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
