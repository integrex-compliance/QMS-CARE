<?php
/**
 * The Due Payment page.
 *
 * The page shows one thing at a time. The tabs of the views are in the top
 * bar of the site, so nothing is repeated below and no room is wasted at the
 * top of the page.
 */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/include/due_payment_report.php';
require_once __DIR__ . '/include/due_payment_view.php';
$duePageFile = 'duePayment.php';
if (!paymentCanManageLinks()) {
    header('Location: invalidAccess.php?errorCode=102');
    exit;
}
require_once __DIR__ . '/dbConnect.php';
$pageIdentifier = 'Due Payment';
if (empty($_SESSION['service_flow_csrf'])) $_SESSION['service_flow_csrf'] = bin2hex(random_bytes(32));

// The view of the page. The old link of the earlier books still works.
$views = ['due', 'unlinked', 'check', 'unattached', 'before'];
$view = is_string($_GET['view'] ?? null) ? (string)$_GET['view'] : '';
if ($view === '' && ($_GET['tab'] ?? '') === 'before') $view = 'before';
if (!in_array($view, $views, true)) $view = 'due';
$archive = $view === 'before';

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$query = ['view' => $view];
if ($search !== '') $query['q'] = $search;

$serviceLabels = [];
try {
    $report = loadDuePaymentReport($db, $today);
    $serviceLabels = dueServiceLabels($db);
    if ($search !== '') {
        $needle = $search;
        $matches = function ($row) use ($needle, $serviceLabels) {
            // The service is named by the service table, so a payment or an
            // invoice can be found by the name of its service.
            $service = $serviceLabels[(int)($row['service_id'] ?? 0)] ?? '';
            $haystack = implode(' ', [
                (string)($row['company_name'] ?? ''), (string)($row['customer_id'] ?? ''),
                $service, (string)($row['service_name'] ?? ''), (string)($row['service_type'] ?? ''),
                (string)($row['reference'] ?? ''),
                (string)($row['instrument'] ?? ''), (string)($row['reason'] ?? ''),
                (string)($row['description'] ?? ''),
            ]);
            return stripos($haystack, $needle) !== false;
        };
        foreach (['due', 'older', 'review', 'unmapped', 'unallocated', 'excess', 'conflicts', 'old_invoices', 'old_payments'] as $key) {
            $report[$key] = array_values(array_filter($report[$key], $matches));
        }
        // The number at the top has to be the number of the rows below it.
        $report = paymentRecomputeTotals($report);
    }
} catch (Throwable $e) {
    error_log('Due payment report: ' . $e->getMessage());
    http_response_code(500);
    $report = null;
}

// Only invoices that no service owns are listed as unlinked. An invoice that
// is already linked is never shown here; when its link is in doubt it is
// listed on its own so it is never hidden either.
$notLinkedInvoices = dueNotLinkedInvoices($report);

// The total of the view on the page, and the name of it.
$total = 0;
$totalName = 'Pending';
if ($report) {
    if ($view === 'due') {
        // Only what is due. Money of an invoice that is not linked is not
        // due, so it is not part of this number.
        $total = (int)$report['total'];
    } elseif ($view === 'unlinked') {
        foreach ($notLinkedInvoices as $item) $total += (int)($item['gross'] ?? 0);
        $totalName = 'Unlinked';
    } elseif ($view === 'check') {
        foreach ($report['conflicts'] as $item) $total += (int)($item['gross'] ?? 0);
        $totalName = 'To Check';
    } elseif ($view === 'unattached') {
        $total = (int)$report['unallocated_total'];
        $totalName = 'Unattached';
    } else {
        $total = (int)$report['older_total'];
        $totalName = 'Before 2024';
    }
}
$totalLabel = ($search === '' ? 'Total ' : 'Filtered ') . $totalName;

$dueTabs = dueBuildPaymentTabs($report, $view, $search);

$viewTitles = ['due' => 'Due Payment', 'unlinked' => 'Not Linked Invoices',
    'check' => 'Invoices to Check', 'unattached' => 'Unattached Payments',
    'before' => 'Before 1.1.2024'];
$viewTitle = $viewTitles[$view] ?? 'Due Payment';
?>
<div id="wrapper" class="active">
<?php include __DIR__ . '/header.php'; ?>
<link rel="stylesheet" href="css/due-payment.css?v=<?= filemtime(__DIR__ . '/css/due-payment.css') ?>">
<main id="page-content-wrapper"><div class="dp-page">
    <?php dueRenderPageTabs($dueTabs); ?>
    <div class="dp-toolbar">
        <div class="dp-title-wrap">
            <span class="dp-title-icon"><i class="fa fa-inr" aria-hidden="true"></i></span>
            <h1><?= dueEscape($viewTitle) ?></h1>
        </div>
        <form class="dp-search" method="get">
            <input type="hidden" name="view" value="<?= dueEscape($view) ?>">
            <div class="dp-search-input-wrap">
                <i class="fa fa-search dp-search-icon" aria-hidden="true"></i>
                <input type="search" name="q" aria-label="Search by Client Name, Service or Invoice" placeholder="Search by Client Name, Service or Invoice..." value="<?= dueEscape($search) ?>">
            </div>
            <button type="submit" class="dp-search-submit">Search</button>
            <?php if ($search !== '') { ?><a class="dp-search-clear" href="<?= dueUrl(['view' => $view]) ?>">Clear</a><?php } ?>
        </form>
        <?php if ($report) { ?>
            <div class="dp-total">
                <span><?= dueEscape($totalLabel) ?></span>
                <strong><?= dueMoney($total) ?></strong>
            </div>
        <?php } ?>
    </div>

    <?php if ($report === null) { ?>
        <p role="alert">Payment records could not be loaded. Refresh to retry.</p>
    <?php } elseif ($view === 'due') { ?>
        <section id="dp-due">
            <div class="dp-card-header">
                <h2>Outstanding by service <span class="dp-count-pill"><?= number_format(count($report['due'])) ?></span></h2>
            </div>
            <?php dueTable('due', $report['due'], $query, 'No outstanding services.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th class="dp-money">Amount Invoiced</th><th class="dp-money">Amount Received</th><th class="dp-money">Amount Pending</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td>' . dueInvoiceLinks($row['invoices'] ?? []) . '</td>'
                    . '<td class="dp-money">' . dueMoney($row['invoiced'] ?? 0) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['received']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['current_due']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
    <?php } elseif ($view === 'unlinked') { ?>
        <section id="dp-unmapped">
            <div class="dp-card-header">
                <h2>Not linked invoices <span class="dp-count-pill"><?= number_format(count($notLinkedInvoices)) ?></span></h2>
            </div>
            <?php dueTable('unmapped', $notLinkedInvoices, $query, 'Every invoice is linked to a service.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th>Date</th><th class="dp-money">Amount Pending</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                // An invoice with no service is marked as such. A service the
                // engine suggests is shown as a suggestion, never as if it were
                // already linked.
                $suggested = (int)($row['suggestion']['service_id'] ?? 0);
                if ($suggested && isset($serviceLabels[$suggested])) {
                    $serviceCell = '<span class="dp-service-pill is-unlinked">Not linked</span>'
                        . '<small>Suggested: ' . dueEscape($serviceLabels[$suggested]) . '</small>';
                } else {
                    $serviceCell = '<span class="dp-service-pill is-unlinked">Not linked</span>';
                }
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . $serviceCell . '</td>'
                    . '<td><a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$row['invoice_id'] . '">' . dueEscape($row['reference']) . '</a>' . (!empty($row['description']) ? '<small>' . dueEscape(mb_substr((string)$row['description'], 0, 60)) . '</small>' : '') . '</td>'
                    . '<td class="dp-date">' . dueDate($row['invoice_date']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['gross']) . '</td>'
                    . '<td class="dp-review">' . dueEscape($row['reason']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
    <?php } elseif ($view === 'check') { ?>
        <section id="dp-conflicts">
            <div class="dp-card-header">
                <h2>Invoices to check <span class="dp-count-pill"><?= number_format(count($report['conflicts'])) ?></span></h2>
            </div>
            <?php dueTable('conflicts', $report['conflicts'], $query, 'Every invoice link agrees with its evidence.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th>Date</th><th class="dp-money">Amount Pending</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td><a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$row['invoice_id'] . '">' . dueEscape($row['reference']) . '</a>' . (!empty($row['description']) ? '<small>' . dueEscape(mb_substr((string)$row['description'], 0, 60)) . '</small>' : '') . '</td>'
                    . '<td class="dp-date">' . dueDate($row['invoice_date']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['gross']) . '</td>'
                    . '<td class="dp-review">' . dueEscape($row['reason']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
    <?php } elseif ($view === 'unattached') { ?>
        <section id="dp-unallocated">
            <div class="dp-card-header">
                <h2>Payments not attached to an invoice <span class="dp-count-pill"><?= number_format(count($report['unallocated'])) ?></span></h2>
            </div>
            <?php dueTable('unallocated', $report['unallocated'], $query, 'Every payment is attached to an invoice.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Received Date</th><th class="dp-money">Amount Received</th><th>Instrument</th><th>Applied To</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                $status = !empty($row['suggestion']) ? 'Suggested invoice available' : ($row['reason'] ?: 'Unattached payment');
                // Where the money was provisionally placed. It is shown so a
                // payment that already sits on an invoice is never taken for
                // one that was never placed.
                $placed = [];
                foreach (($row['placed'] ?? []) as $p) {
                    $ref = trim((string)($p['reference'] ?? ''));
                    if ($ref === '') $ref = 'Invoice ' . (int)$p['invoice_id'];
                    $placed[] = '<a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$p['invoice_id'] . '">' . dueEscape($ref) . '</a>';
                }
                $placedCell = $placed
                    ? '<div class="dp-invoice-list">' . implode('', $placed) . '</div>'
                    : '<span class="dp-muted">—</span>';
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td class="dp-date">' . dueDate($row['deposit_date']) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['cleared']) . '</td>'
                    . '<td>' . dueEscape($row['instrument'] ?: '—') . '</td>'
                    . '<td>' . $placedCell . '</td>'
                    . '<td class="dp-review">' . dueEscape($status) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
    <?php } else { ?>
        <section id="dp-older">
            <div class="dp-card-header">
                <h2>Services still open <span class="dp-count-pill"><?= number_format(count($report['older'])) ?></span></h2>
            </div>
            <?php dueTable('older', $report['older'], $query, 'No open balance from the earlier books.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th class="dp-money">Amount Invoiced</th><th class="dp-money">Amount Received</th><th class="dp-money">Amount Pending</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td>' . dueInvoiceLinks($row['invoices'] ?? []) . '</td>'
                    . '<td class="dp-money">' . dueMoney($row['invoiced'] ?? 0) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['received']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['older_due']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
        <section id="dp-old_invoices">
            <div class="dp-card-header">
                <h2>Invoices before 01.01.2024 <span class="dp-count-pill"><?= number_format(count($report['old_invoices'])) ?></span></h2>
            </div>
            <?php dueTable('old_invoices', $report['old_invoices'], $query, 'No invoices in this period.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoice</th><th>Date</th><th class="dp-money">Amount</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td>' . ($row['invoice_id'] ? '<a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$row['invoice_id'] . '">' . dueEscape($row['reference']) . '</a>' : 'Unlinked') . '</td>'
                    . '<td class="dp-date">' . dueDate($row['invoice_date']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['gross']) . '</td>'
                    . '<td class="dp-review">' . dueEscape($row['reason']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
        <section id="dp-old_payments">
            <div class="dp-card-header">
                <h2>Payments before 01.01.2024 <span class="dp-count-pill"><?= number_format(count($report['old_payments'])) ?></span></h2>
            </div>
            <?php dueTable('old_payments', $report['old_payments'], $query, 'No payments in this period.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Received Date</th><th class="dp-money">Amount Received</th><th>Instrument</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td class="dp-date">' . dueDate($row['deposit_date']) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['cleared']) . '</td>'
                    . '<td>' . dueEscape($row['instrument'] ?: '—') . '</td>'
                    . '<td class="dp-review">' . dueEscape($row['reason']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>
    <?php } ?>
</div></main></div>
<div id="dpComingSoonToast" class="dp-toast" role="status" aria-live="polite" hidden>Mail feature — Coming soon</div>
<script>
(function () {
    var toast = document.getElementById('dpComingSoonToast');
    var timer = null;
    document.addEventListener('click', function (e) {
        var moreBtn = e.target.closest('.dp-invoice-more');
        if (moreBtn) {
            var list = moreBtn.closest('.dp-invoice-list');
            var extra = list ? list.querySelector('.dp-invoice-extra') : null;
            if (!extra) return;
            var expanded = moreBtn.getAttribute('aria-expanded') === 'true';
            extra.hidden = expanded;
            moreBtn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            moreBtn.textContent = expanded ? ('+' + moreBtn.getAttribute('data-more-count') + ' more') : 'Show less';
            return;
        }
        var btn = e.target.closest('.dp-mail-btn');
        if (!btn) return;
        var cell = btn.closest('.dp-mail-cell');
        if (cell) {
            var note = cell.querySelector('.dp-mail-note');
            if (note) note.hidden = false;
        }
        if (toast) {
            toast.hidden = false;
            clearTimeout(timer);
            timer = setTimeout(function () { toast.hidden = true; }, 2200);
        }
    });
})();
</script>
