<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/include/due_payment_report.php';
if (!paymentCanManageLinks()) {
    header('Location: invalidAccess.php?errorCode=102');
    exit;
}
require_once __DIR__ . '/dbConnect.php';
$pageIdentifier = 'Due Payment';
$archive = ($_GET['tab'] ?? '') === 'before';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$query = ['tab' => $archive ? 'before' : 'due'];
if ($search !== '') $query['q'] = $search;
function dueEscape($text) { return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function dueUrl(array $params) { return 'duePayment.php?' . dueEscape(http_build_query($params)); }
function dueMoney($cents) { return $cents === null ? '—' : '₹' . number_format($cents / 100, 2); }
function dueDate($iso) { return substr($iso,8,2) . '.' . substr($iso,5,2) . '.' . substr($iso,0,4); }

function dueReportTable($rows, $key, $query, $serviceTotals = []) {
    $receipts = $key === 'old_payments';
    $total = count($rows);
    $perPage = 30;
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($pages, max(1, (int)($_GET[$key] ?? 1)));
    $view = array_slice($rows, ($page - 1) * $perPage, $perPage);
    ?>
    <div class="dp-scroll"><table class="dp-table">
        <thead><tr><th>Client account</th><th>Service</th><th><?= $receipts ? 'Received date' : 'Invoice date' ?></th><th>Invoice</th>
            <?php if (!$receipts) { ?><th class="dp-money">Gross</th><?php } ?>
            <th class="dp-money">Received</th><th class="dp-money" title="TDS, short settlement and bad debt">Adjustments</th>
            <th class="<?= $receipts ? '' : 'dp-money' ?>"><?= $receipts ? 'Instrument' : 'Balance due' ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($view as $row) {
            $sid = (int)$row['service_id'];
            $account = 'customerAccountDetails.php?customerid=' . rawurlencode($row['customer_id']) . ($sid ? '#service-row' . $sid : '');
            $date = $receipts ? $row['consulting_deposit_date'] : $row['invoice_date'];
            $service = trim(($row['service_name'] ?? '') . ' ' . ($row['service_type'] ?? ''));
            ?>
            <tr>
                <td><a class="dp-account" href="<?= dueEscape($account) ?>"><?= dueEscape(trim($row['company_name']) ?: 'Client #' . $row['customer_id']) ?></a></td>
                <td><?= dueEscape($service ?: 'Unlinked') ?><?php if ($sid) { ?><small>#<?= $sid ?><?php if (($serviceTotals[$sid] ?? 0) > ($row['due'] ?? 0)) echo ' · ' . dueMoney($serviceTotals[$sid]) . ' due'; ?></small><?php } ?></td>
                <td class="dp-date"><?= dueDate($date) ?></td>
                <td><?php if ($row['invoice_id']) { ?><a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=<?= (int)$row['invoice_id'] ?>" aria-label="<?= dueEscape('View invoice ' . $row['reference']) ?>"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> <?= dueEscape($row['reference']) ?></a><?php } else { ?>Unlinked<?php } ?></td>
                <?php if (!$receipts) { ?><td class="dp-money"><?= dueMoney($row['gross']) ?></td><?php } ?>
                <td class="dp-money"><?= dueMoney($row['cash']) ?></td><td class="dp-money"><?= dueMoney($row['adjustments']) ?></td>
                <?php if ($receipts) { ?><td><?= dueEscape($row['consulting_chque_details'] ?: '—') ?></td><?php } else { ?>
                    <td class="dp-money"><?php if ($row['reason'] !== '') { ?><span class="dp-review"><?= dueEscape($row['reason']) ?></span><?php } else { ?><strong><?= dueMoney($row['due']) ?></strong><?php } ?></td>
                <?php } ?>
            </tr>
        <?php } ?>
        <?php if (!$total) { ?><tr><td colspan="<?= $receipts ? 7 : 8 ?>" class="dp-empty"><?= isset($query['q']) ? 'No matching records.' : ($key === 'due' ? 'No outstanding invoices.' : 'No records in this period.') ?></td></tr><?php } ?>
        </tbody></table></div>
    <?php if ($pages > 1) { ?>
        <nav class="dp-pager" aria-label="<?= dueEscape(str_replace('_',' ', $key)) ?> pages">
            <span><?= ($page - 1) * $perPage + 1 ?>–<?= min($page * $perPage, $total) ?> of <?= number_format($total) ?></span>
            <?php foreach (['Previous'=>$page-1, 'Next'=>$page+1] as $label=>$n) {
                if ($n >= 1 && $n <= $pages) { ?><a href="<?= dueUrl(array_merge($query, [$key=>$n])) ?>#dp-<?= $key ?>"><?= $label ?></a><?php }
            } ?>
        </nav>
    <?php }
}
try {
    $report = loadDuePaymentReport($db, $today);
    if ($search !== '') {
        foreach (['due','review','old_invoices','old_payments'] as $key) {
            $report[$key] = array_values(array_filter($report[$key], function ($row) use ($search) {
                return stripos(implode(' ', [$row['company_name'], $row['customer_id'], $row['service_name'] ?? '', $row['service_type'] ?? '',
                    '#' . $row['service_id'], $row['reference'], $row['consulting_chque_details'] ?? '']), $search) !== false;
            }));
        }
    }
} catch (Throwable $e) {
    error_log('Due payment report: ' . $e->getMessage());
    http_response_code(500);
    $report = null;
}
?>
<div id="wrapper" class="active">
<?php include __DIR__ . '/header.php'; ?>
<link rel="stylesheet" href="css/due-payment.css?v=<?= filemtime(__DIR__ . '/css/due-payment.css') ?>">
<main id="page-content-wrapper"><div class="dp-page">
    <div class="dp-heading"><h1>Due Payment</h1>
        <?php if ($report && !$archive) { ?><div class="dp-total"><span><?= $search === '' ? 'Total due' : 'Filtered due' ?></span><strong><?= dueMoney(array_sum(array_column($report['due'], 'due'))) ?></strong></div><?php } ?>
    </div>
    <div class="dp-tools">
        <nav class="dp-tabs" aria-label="Payment period">
            <a href="<?= dueUrl(array_merge($query,['tab'=>'due'])) ?>" <?= !$archive ? 'aria-current="page"' : '' ?>>Due Payment</a>
            <a href="<?= dueUrl(array_merge($query,['tab'=>'before'])) ?>" <?= $archive ? 'aria-current="page"' : '' ?>>Before 1.1.2024</a>
        </nav>
        <form class="dp-search" method="get"><input type="hidden" name="tab" value="<?= $query['tab'] ?>">
            <input type="search" name="q" aria-label="Search client, service or invoice" placeholder="Client, service or invoice" value="<?= dueEscape($search) ?>">
            <button type="submit" aria-label="Search"><i class="fa fa-search" aria-hidden="true"></i></button>
            <?php if ($search !== '') { ?><a href="<?= dueUrl(['tab'=>$query['tab']]) ?>">Clear</a><?php } ?>
        </form>
    </div>
    <?php if ($report === null) { ?><p role="alert">Payment records could not be loaded. Refresh to retry.</p>
    <?php } elseif ($archive) { ?>
        <section id="dp-old_invoices"><h2>Invoices <small><?= number_format(count($report['old_invoices'])) ?></small></h2><?php dueReportTable($report['old_invoices'], 'old_invoices', $query); ?></section>
        <section id="dp-old_payments"><h2>Received payments <small><?= number_format(count($report['old_payments'])) ?></small></h2><?php dueReportTable($report['old_payments'], 'old_payments', $query); ?></section>
    <?php } else { ?>
        <section id="dp-due"><h2>Outstanding invoices <small><?= number_format(count($report['due'])) ?></small></h2><p class="dp-period">01.01.2024 – <?= dueDate($today) ?></p>
            <?php dueReportTable($report['due'], 'due', $query, $report['service_totals']); ?></section>
        <?php if ($report['review']) { ?><details id="dp-review" class="dp-review-list" <?= isset($_GET['review']) ? 'open' : '' ?>><summary>Invoices to verify <small><?= number_format(count($report['review'])) ?></small></summary>
            <?php dueReportTable($report['review'], 'review', $query); ?></details><?php } ?>
    <?php } ?>
</div></main></div>
