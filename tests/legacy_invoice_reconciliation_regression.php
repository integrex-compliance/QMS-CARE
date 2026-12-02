<?php
require_once __DIR__ . '/../legacy_invoice_reconciliation.php';
function reconciliationCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function reconciliationFixture() {
    return [
        'firms' => [['consulting_firm_id' => 31, 'firm_name' => 'QMC Firm', 'firm_abbrevation' => 'QMC']],
        'banks' => [['firm_ids' => '31', 'bank_abbr' => 'QMC']],
        'services' => [
            ['service_id' => 1, 'customer_id' => '139', 'service_type' => 'CA', 'audit_date' => '2023-03-23', 'consulting_firm' => 'QMC Firm', 'service_name' => 'ISO 9001'],
            ['service_id' => 2, 'customer_id' => '139', 'service_type' => 'SA-1', 'audit_date' => '2024-03-23', 'consulting_firm' => 'QMC Firm', 'service_name' => 'ISO 9001'],
            ['service_id' => 3, 'customer_id' => '139', 'service_type' => 'SA-2', 'audit_date' => '2025-03-23', 'consulting_firm' => 'QMC Firm', 'service_name' => 'ISO 9001'],
        ],
        'payments' => [['consulting_id' => 10, 'service_id' => 2, 'consulting_payment_received' => '12000', 'consulting_deposit_date' => '2024-06-01', 'bank_ac' => 'QMC']],
        'invoices' => [['invoice_id' => 1746, 'customer_id' => '139', 'service_id' => null, 'firm_id' => '31', 'invoice_no' => '547', 'invoice_date' => '2024-03-23', 'total_amount' => '12000', 'svc_desc' => 'Consultancy fees for surveillance audit.,']],
    ];
}
function reconciliationFirst($data) { return buildLegacyInvoicePlan($data)['rows'][0]; }
$d = reconciliationFixture(); $r = reconciliationFirst($d);
reconciliationCheck($r['status'] === 'auto_link' && $r['service_id'] === 2, 'Screenshot: exact audit date, firm, amount and later receipt must select SA-1');
$d['payments'][] = array_merge($d['payments'][0], ['consulting_id' => 11, 'service_id' => 3, 'consulting_deposit_date' => '2025-06-01']);
reconciliationCheck(reconciliationFirst($d)['service_id'] === 2, 'Same yearly receipt amount must not pick the later SA-2');
$d['services'][] = array_merge($d['services'][1], ['service_id' => 4]);
$d['payments'][] = array_merge($d['payments'][0], ['consulting_id' => 12, 'service_id' => 4]);
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Equally plausible repeated stage must remain ambiguous');

$d = reconciliationFixture(); $d['invoices'][0]['svc_desc'] = 'Consultancy fees for certification audit';
$r = reconciliationFirst($d);
reconciliationCheck($r['service_id'] !== 2 && $r['status'] !== 'auto_link', 'CA invoice cannot follow a same-amount SA receipt');
$d['invoices'][0]['svc_desc'] = 'Consultancy fees for re-certification audit';
reconciliationCheck(reconciliationFirst($d)['status'] === 'no_candidate', 'RC must not match CA or SA');
$d['invoices'][0]['svc_desc'] = 'Consultancy for SA-2';
reconciliationCheck(reconciliationFirst($d)['service_id'] === 3, 'Explicit SA-2 must exclude SA-1');

$d = reconciliationFixture(); $d['invoices'][0]['svc_desc'] = 'Surveillance audit ISO 14001';
reconciliationCheck(reconciliationFirst($d)['status'] === 'no_candidate', 'A different named certification must be excluded');
$d['invoices'][0]['svc_desc'] = 'ISO 9001 and ISO 14001 certification audit';
reconciliationCheck(reconciliationFirst($d)['status'] === 'excluded', 'Combined-services invoice must not be forced onto one service');
$d['invoices'][0]['svc_desc'] = 'cancel this invoice';
reconciliationCheck(reconciliationFirst($d)['status'] === 'excluded', 'Cancelled text can survive the old active flag');

$d = reconciliationFixture(); $d['services'][1]['customer_id'] = '140';
reconciliationCheck(reconciliationFirst($d)['service_id'] !== 2, 'Never cross customer boundaries');
$d = reconciliationFixture(); $d['services'][1]['is_delete'] = 'Y';
reconciliationCheck(reconciliationFirst($d)['service_id'] !== 2, 'Deleted service must not receive old invoice');
$d = reconciliationFixture(); $d['services'][1]['flow_active'] = 0;
reconciliationCheck(reconciliationFirst($d)['service_id'] !== 2, 'Archived flow must not receive old invoice');
$d = reconciliationFixture(); $d['services'][1]['consulting_firm'] = 'Different firm'; $d['payments'] = [];
reconciliationCheck(reconciliationFirst($d)['service_id'] !== 2, 'Firm conflict requires actual bank evidence');
$d = reconciliationFixture(); $d['services'][1]['consulting_firm'] = 'Historical other firm';
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'Explicit receipt-bank mapping can establish historical invoice firm');
$d = reconciliationFixture(); $d['services'][1]['consulting_firm'] = ''; $d['payments'][0]['bank_ac'] = '';
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'Missing firm metadata can be corroborated by exact audit, stage and dated exact receipt');
$d['services'][1]['audit_date'] = null;
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Missing firm and audit cannot be established by amount alone');

$d = reconciliationFixture(); $d['services'][1]['audit_date'] = null;
$d['payments'][0]['consulting_payment_received'] = '10000'; $d['payments'][0]['tds_deducted'] = '2000';
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'Recorded cash plus explicit TDS reconciles gross');
$d['payments'][0]['tds_deducted'] = '0'; $d['invoices'][0]['net_price'] = '10000';
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Do not invent TDS/GST adjustments to force a net-amount match');
$d = reconciliationFixture(); $d['services'][1]['audit_date'] = null;
$d['payments'][0]['consulting_payment_received'] = '7000';
$d['payments'][] = array_merge($d['payments'][0], ['consulting_id' => 11, 'consulting_payment_received' => '5000', 'consulting_deposit_date' => '2024-05-01']);
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'Multiple instalments may reconcile one invoice');
$d['payments'][1]['is_delete'] = 'Y';
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Deleted instalment cannot support reconciliation');

$d = reconciliationFixture(); $d['services'][1]['audit_date'] = null;
$d['invoices'][] = array_merge($d['invoices'][0], ['invoice_id' => 1747, 'invoice_no' => '548', 'invoice_date' => '2024-03-24']);
$p = buildLegacyInvoicePlan($d);
reconciliationCheck(($p['summary']['auto_link'] ?? 0) === 0, 'One receipt cannot independently prove two invoices');
$d = reconciliationFixture(); $d['invoices'][] = array_merge($d['invoices'][0], ['invoice_id' => 1747, 'invoice_no' => '548']);
reconciliationCheck((buildLegacyInvoicePlan($d)['summary']['auto_link'] ?? 0) === 0, 'Possible duplicate invoices need review even on exact audit date');

$d = reconciliationFixture(); $d['invoices'][0]['total_amount'] = '7000'; $d['invoices'][0]['invoice_date'] = '2024-03-01';
$d['invoices'][] = array_merge($d['invoices'][0], ['invoice_id' => 1747, 'invoice_no' => '548', 'invoice_date' => '2024-04-01', 'total_amount' => '5000']);
reconciliationCheck((buildLegacyInvoicePlan($d)['summary']['auto_link'] ?? 0) === 2, 'Joint invoice instalments can reconcile a single receipt');

$d = reconciliationFixture(); $d['payments'] = [];
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'Unpaid invoice can be linked by stage, firm and exact audit date');
$d['invoices'][0]['svc_desc'] = 'Consulting fees';
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Generic text and date alone must not imply a paid or certain match');
$d = reconciliationFixture(); $d['services'][1]['audit_date'] = null; $d['payments'][0]['consulting_deposit_date'] = '2020-06-01';
reconciliationCheck(reconciliationFirst($d)['status'] === 'review', 'Years-old equal receipt cannot establish this cycle');
$d['payments'][0]['consulting_deposit_date'] = '2024-02-01';
reconciliationCheck(reconciliationFirst($d)['status'] === 'auto_link', 'An actual advance may predate the invoice');

$d = reconciliationFixture(); $d['invoices'][0]['service_id'] = 1;
reconciliationCheck(reconciliationFirst($d)['status'] === 'linked_review', 'Contradictory existing link must be reported without moving it');
$d['invoices'][0]['service_id'] = 2;
reconciliationCheck(reconciliationFirst($d)['status'] === 'already_linked', 'Repeated runs keep existing correct links');
$d['invoices'][0]['is_deleted'] = 'Yes';
reconciliationCheck(!buildLegacyInvoicePlan($d)['rows'], 'Deleted invoices excluded');
reconciliationCheck(legacyInvoiceMoney('12,000.10') === 1200010 && legacyInvoiceMoney('12k') === null, 'Money parsing must not turn text into an exact amount');
reconciliationCheck(legacyInvoiceDay('2024-02-31') === null && legacyInvoiceDay('0000-00-00') === null, 'Invalid legacy dates cannot anchor matching');
$adjustment = legacyInvoicePayment(['consulting_id' => 1, 'consulting_fees' => 'TDS', 'consulting_payment_received' => '1200', 'tds_deducted' => '1200']);
reconciliationCheck($adjustment['cash'] === 0 && $adjustment['cleared'] === 120000, 'Legacy adjustment row must not double count cash and TDS');
echo "PASS: historical invoice reconciliation, stage/product/customer boundaries, repeated cycles, firms, instalments, TDS, unpaid invoices, competing receipts, duplicates and existing links\n";

// Real-world structure from the reported CA/RC screens: multiple billing firms
// on one service, a same-amount old candidate, and an advance + TDS instalment.
$case = [
    'firms' => [
        ['consulting_firm_id' => 30, 'firm_name' => 'QC Firm', 'firm_abbrevation' => 'QC'],
        ['consulting_firm_id' => 31, 'firm_name' => 'QMC Firm', 'firm_abbrevation' => 'QMC'],
        ['consulting_firm_id' => 33, 'firm_name' => 'PMC Firm', 'firm_abbrevation' => 'PMC'],
    ],
    'banks' => [['firm_ids' => '30', 'bank_abbr' => 'QC'], ['firm_ids' => '31', 'bank_abbr' => 'QMC'], ['firm_ids' => '33', 'bank_abbr' => 'PMC']],
    'services' => [
        ['service_id' => 447, 'customer_id' => '270', 'service_type' => 'CA', 'audit_date' => '2017-10-10', 'consulting_firm' => 'QC Firm', 'service_name' => 'ISO 9001'],
        ['service_id' => 1739, 'customer_id' => '270', 'service_type' => 'RC', 'audit_date' => '2021-02-03', 'consulting_firm' => 'QC Firm', 'service_name' => 'ISO 9001'],
        ['service_id' => 3001, 'customer_id' => '270', 'service_type' => 'CA', 'audit_date' => null, 'consulting_firm' => 'QMC Firm', 'service_name' => 'ISO 9001'],
    ],
    'payments' => [], 'invoices' => [],
];
foreach ([
    [371,447,'30000','2017-02-07','QC','Advance'],
    [521,447,'15000','2017-05-29','QC','2nd instalment'],
    [743,447,'7000','2017-08-15','QC','TDS'],
    [634,447,'18000','2017-10-15','QC','3rd instalment'],
    [1455,1739,'15000','2021-03-05','QC','15K'],
    [2917,3001,'15000','2024-03-27','PMC','33k'],
    [2937,3001,'18000','2024-05-06','QMC','18k'],
] as $p) $case['payments'][] = ['consulting_id'=>$p[0],'service_id'=>$p[1],'consulting_payment_received'=>$p[2],'consulting_deposit_date'=>$p[3],'bank_ac'=>$p[4],'consulting_fees'=>$p[5]];
foreach ([
    [248,30,'8','2017-05-22','70000','Fees for QMS Certification',null],
    [1054,30,'89','2020-11-04','15000','Initial amount of contract sign for project initiation.',null],
    [1126,30,'107','2021-03-03','15000','Consultancy fees for ISO 9001 Audit',null],
    [1749,33,'249','2024-03-27','15000','Certification Board Application Fees',null],
    [1773,31,'565','2024-05-06','18000','Consultancy fees for certification audit',3001],
] as $i) $case['invoices'][] = ['invoice_id'=>$i[0],'customer_id'=>'270','firm_id'=>(string)$i[1],'invoice_no'=>$i[2],'invoice_date'=>$i[3],'total_amount'=>$i[4],'svc_desc'=>$i[5],'service_id'=>$i[6]];
$plan = buildLegacyInvoicePlan($case); $byInvoice = [];
foreach ($plan['rows'] as $r) $byInvoice[$r['invoice_id']] = $r;
reconciliationCheck($byInvoice[1749]['status']==='auto_link' && $byInvoice[1749]['service_id']===3001, 'PMC receipt must match PMC invoice on the QMC-default CA service even without audit date');
reconciliationCheck($byInvoice[1126]['status']==='auto_link' && $byInvoice[1126]['service_id']===1739, 'Two-day RC receipt match must win over a 121-day same-amount competitor');
reconciliationCheck($byInvoice[1054]['status']==='review', 'Older same-amount invoice cannot consume the receipt again');
reconciliationCheck($byInvoice[248]['status']==='auto_link' && $byInvoice[248]['service_id']===447, 'Bank-verified advance, instalments and TDS must reconcile the complete old CA invoice');
foreach ($case['invoices'] as &$i) if ($byInvoice[$i['invoice_id']]['status']==='auto_link') $i['service_id']=$byInvoice[$i['invoice_id']]['service_id'];
unset($i);
$receiptLinks = legacyReceiptPlanForInvoices($case, buildLegacyInvoicePlan($case));
reconciliationCheck(count($receiptLinks) === 7 && count(array_keys($receiptLinks, 248, true)) === 4 && !in_array(1054, $receiptLinks, true), 'Three CA instalments and TDS belong to QC/8 and the RC receipt cannot be reused for QC/89');
reconciliationCheck((buildLegacyInvoicePlan($case)['summary']['auto_link']??0)===0, 'Second run cannot reuse receipts already covered by linked invoices');
echo "PASS: reported CA/RC gaps, multiple firms per service, closest receipt winner, legacy advance/TDS totals and receipt reuse prevention\n";

if (in_array('--database', $argv ?? [], true)) {
    require __DIR__ . '/../dbConnect.php';
    // All test tables are connection-local TEMPORARY shadows. Production rows
    // are neither copied nor changed; the fixtures disappear on disconnect.
    $schemas = [
        'invoice_details' => 'invoice_id INT PRIMARY KEY, customer_id VARCHAR(100), service_id INT NULL, firm_id VARCHAR(50), invoice_no VARCHAR(50), invoice_date DATE, total_amount VARCHAR(100), svc_desc VARCHAR(255), is_deleted VARCHAR(10) DEFAULT \'No\'',
        'services' => 'service_id INT PRIMARY KEY, customer_id VARCHAR(100), service_type VARCHAR(50), audit_date DATE, consulting_firm VARCHAR(255), service_name VARCHAR(100)',
        'consulting' => 'consulting_id INT PRIMARY KEY, service_id VARCHAR(100), consulting_payment_received VARCHAR(100), consulting_deposit_date DATE, bank_ac VARCHAR(100)',
        'consulting_firm' => 'consulting_firm_id INT PRIMARY KEY, firm_name VARCHAR(255), firm_abbrevation VARCHAR(100)',
        'consulting_abbrevation' => 'id INT AUTO_INCREMENT PRIMARY KEY, firm_ids VARCHAR(50), bank_abbr VARCHAR(100)',
        'customer_service_flow' => 'id INT PRIMARY KEY, customer_id VARCHAR(100), service_id INT, service_name VARCHAR(100), active INT',
        'legacy_invoice_link_audit' => 'id BIGINT AUTO_INCREMENT PRIMARY KEY, batch_id VARCHAR(64), invoice_id INT, customer_id VARCHAR(100), old_service_id INT NULL, new_service_id INT, evidence LONGTEXT, invoice_snapshot LONGTEXT, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, rolled_back_at TIMESTAMP NULL',
    ];
    foreach ($schemas as $table => $schema) $db->exec('CREATE TEMPORARY TABLE `' . $table . '` (' . $schema . ') ENGINE=InnoDB');
    $fixture = reconciliationFixture();
    foreach (['invoices' => 'invoice_details', 'services' => 'services', 'payments' => 'consulting', 'firms' => 'consulting_firm', 'banks' => 'consulting_abbrevation'] as $key => $table) {
        foreach ($fixture[$key] as $row) {
            $stmt = $db->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')');
            $stmt->execute(array_values($row));
        }
    }
    $data = loadLegacyInvoiceData($db, '139');
    $report = ['version' => 1, 'customer_id' => '139', 'snapshot_sha256' => hash('sha256', json_encode($data)), 'plan' => buildLegacyInvoicePlan($data)];
    $paymentsBefore = $db->query('SELECT * FROM consulting')->fetchAll(PDO::FETCH_ASSOC);
    $invoicesBefore = $db->query('SELECT * FROM invoice_details')->fetchAll(PDO::FETCH_ASSOC);
    $db->exec("UPDATE consulting SET consulting_payment_received = '11000' WHERE consulting_id = 10");
    $caught = false;
    try { applyLegacyInvoiceReport($db, $report); } catch (RuntimeException $e) { $caught = strpos($e->getMessage(), 'Data changed') !== false; }
    reconciliationCheck($caught && $db->query('SELECT service_id FROM invoice_details')->fetchColumn() === null, 'Stale preview must abort without links');
    $db->exec("UPDATE consulting SET consulting_payment_received = '12000' WHERE consulting_id = 10");
    $applied = applyLegacyInvoiceReport($db, json_decode(json_encode($report), true));
    reconciliationCheck($applied['linked'] === 1 && (int)$db->query('SELECT service_id FROM invoice_details')->fetchColumn() === 2, 'Apply must persist only the verified service link');
    reconciliationCheck($db->query('SELECT * FROM consulting')->fetchAll(PDO::FETCH_ASSOC) === $paymentsBefore, 'Receipts remain byte-for-byte unchanged');
    $after = $db->query('SELECT * FROM invoice_details')->fetchAll(PDO::FETCH_ASSOC);
    $after[0]['service_id'] = null;
    reconciliationCheck($after === $invoicesBefore, 'Invoice amounts, dates, firm and description must not change');
    $caught = false;
    try { applyLegacyInvoiceReport($db, $report); } catch (RuntimeException $e) { $caught = true; }
    reconciliationCheck($caught && (int)$db->query('SELECT COUNT(*) FROM legacy_invoice_link_audit')->fetchColumn() === 1, 'Reapplying old preview cannot duplicate or overwrite links');
    reconciliationCheck(rollbackLegacyInvoiceBatch($db, $applied['batch_id']) === 1, 'Batch rollback supported');
    reconciliationCheck($db->query('SELECT * FROM invoice_details')->fetchAll(PDO::FETCH_ASSOC) === $invoicesBefore, 'Rollback restores the original NULL link exactly');
    $applied = applyLegacyInvoiceReport($db, $report);
    $db->exec("UPDATE invoice_details SET total_amount = '13000' WHERE invoice_id = 1746");
    $caught = false;
    try { rollbackLegacyInvoiceBatch($db, $applied['batch_id']); } catch (RuntimeException $e) { $caught = true; }
    reconciliationCheck($caught && (int)$db->query('SELECT service_id FROM invoice_details')->fetchColumn() === 2, 'Rollback cannot overwrite an invoice edited after apply');
    $db->exec("UPDATE invoice_details SET total_amount = '12000' WHERE invoice_id = 1746");
    rollbackLegacyInvoiceBatch($db, $applied['batch_id']);
    $auditBefore = (int)$db->query('SELECT COUNT(*) FROM legacy_invoice_link_audit')->fetchColumn();
    // Force an audit persistence failure: the invoice update must roll back too.
    $db->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
    $db->exec("UPDATE legacy_invoice_link_audit SET evidence = ''");
    $db->exec('ALTER TABLE legacy_invoice_link_audit MODIFY evidence VARCHAR(1)');
    $caught = false;
    try { applyLegacyInvoiceReport($db, $report); } catch (PDOException $e) { $caught = true; }
    reconciliationCheck($caught && $db->query('SELECT * FROM invoice_details')->fetchAll(PDO::FETCH_ASSOC) === $invoicesBefore, 'Failed audit write rolls back the entire invoice batch');
    reconciliationCheck((int)$db->query('SELECT COUNT(*) FROM legacy_invoice_link_audit')->fetchColumn() === $auditBefore, 'Failed batch leaves no partial audit');
    reconciliationCheck($db->query('SELECT * FROM consulting')->fetchAll(PDO::FETCH_ASSOC) === $paymentsBefore, 'Apply and rollback never mutate receipts');
    $db->exec('ALTER TABLE consulting ADD invoice_id INT NULL');
    $db->exec('ALTER TABLE legacy_invoice_link_audit MODIFY evidence LONGTEXT');
    $db->exec('CREATE TEMPORARY TABLE legacy_receipt_link_audit (batch_id VARCHAR(64), consulting_id INT, invoice_id INT, rolled_back_at TIMESTAMP NULL) ENGINE=InnoDB');
    $report = legacyLinkReport(loadLegacyInvoiceData($db, '139'), '139');
    $batch = applyLegacyInvoiceReport($db, json_decode(json_encode($report), true));
    reconciliationCheck($batch['receipt_links'] === 1 && (int)$db->query('SELECT invoice_id FROM consulting')->fetchColumn() === 1746, 'Verified receipt reference must persist with the invoice service in one transaction');
    reconciliationCheck(!legacyLinkReport(loadLegacyInvoiceData($db, '139'), '139')['receipt_links'], 'Reload preserves saved references');
    reconciliationCheck(rollbackLegacyInvoiceBatch($db, $batch['batch_id'], true) === 2 && $db->query('SELECT invoice_id FROM consulting')->fetchColumn() === null, 'Rollback restores both original links');
    require_once __DIR__ . '/../payment_schema.php';
    $db->exec("ALTER TABLE consulting ADD is_delete VARCHAR(1) DEFAULT 'N'");
    $db->exec("ALTER TABLE services ADD is_delete VARCHAR(1) DEFAULT 'N'");
    $db->exec('UPDATE invoice_details SET service_id = 3 WHERE invoice_id = 1746');
    $move = ['invoice_id'=>1746, 'receipt_id'=>10, 'service_id'=>2, 'customer_id'=>139, 'previous_invoice'=>0];
    $wrong = $move; $wrong['customer_id'] = 140;
    $caught = false;
    try { paymentMoveReceipt($db, $wrong, true); } catch (InvalidArgumentException $e) { $caught = true; }
    reconciliationCheck($caught, 'A different customer cannot move the receipt');
    paymentMoveReceipt($db, $move, true);
    $moved = $db->query('SELECT * FROM consulting WHERE consulting_id=10')->fetch(PDO::FETCH_ASSOC);
    reconciliationCheck((int)$moved['service_id'] === 3 && (int)$moved['invoice_id'] === 1746 && $moved['consulting_payment_received'] === $paymentsBefore[0]['consulting_payment_received'], 'Move saves invoice and service together and preserves the receipt amount');
    echo "PASS: MySQL temporary-table integration: preview freshness, atomic apply/audit, idempotency, exact rollback, edited-invoice protection and unchanged financial data\n";
}
