<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/include/due_payment_report.php';
if (!paymentCanManageLinks()) {
    header('Location: invalidAccess.php?errorCode=102');
    exit;
}
require_once __DIR__ . '/dbConnect.php';
$pageIdentifier = 'Due Payment';
if (empty($_SESSION['service_flow_csrf'])) $_SESSION['service_flow_csrf'] = bin2hex(random_bytes(32));
$archive = ($_GET['tab'] ?? '') === 'before';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$query = ['tab' => $archive ? 'before' : 'due'];
if ($search !== '') $query['q'] = $search;

function dueEscape($text) { return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function dueUrl(array $params) { return 'duePayment.php?' . dueEscape(http_build_query($params)); }
function dueMoney($cents) { return $cents === null ? '—' : '₹' . number_format($cents / 100, 2); }
function dueDate($iso) {
    if (!$iso || strlen($iso) < 10) return '—';
    return substr($iso, 8, 2) . '.' . substr($iso, 5, 2) . '.' . substr($iso, 0, 4);
}
function dueServiceLabel(array $row) {
    $name = trim((string)($row['service_name'] ?? ''));
    $type = trim((string)($row['service_type'] ?? ''));
    $label = $name !== '' ? $name : $type;
    if ($label === '') $label = 'Service';
    if ($name !== '' && $type !== '' && strcasecmp($name, $type) !== 0) $label .= ' · ' . $type;
    return $label;
}
function dueAccountLink(array $row) {
    $sid = (int)($row['service_id'] ?? 0);
    $customer = (string)($row['customer_id'] ?? '');
    if ($customer === '') return '';
    return 'customerAccountDetails.php?customerid=' . rawurlencode($customer) . ($sid ? '#service-row' . $sid : '');
}

/** Render one table with its own pager. */
function dueTable(string $key, array $rows, array $query, string $emptyText, callable $render) {
    $total = count($rows);
    $perPage = 30;
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($pages, max(1, (int)($_GET[$key] ?? 1)));
    $view = array_slice($rows, ($page - 1) * $perPage, $perPage);
    $head = $render('head');
    $columns = substr_count($head, '<th');
    echo '<div class="dp-scroll"><table class="dp-table"><thead><tr>' . $head . '</tr><tr class="dp-thead-bar" aria-hidden="true"><th colspan="' . max(1, $columns) . '"></th></tr></thead><tbody>';
    foreach ($view as $row) echo '<tr>' . $render('row', $row) . '</tr>';
    if (!$total) {
        echo '<tr><td colspan="' . max(1, $columns) . '" class="dp-empty">' . dueEscape($emptyText) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($pages > 1) {
        echo '<nav class="dp-pager" aria-label="' . dueEscape(str_replace('_', ' ', $key)) . ' pages">';
        echo '<span>' . (($page - 1) * $perPage + 1) . '–' . min($page * $perPage, $total) . ' of ' . number_format($total) . '</span>';
        foreach (['Previous' => $page - 1, 'Next' => $page + 1] as $label => $n) {
            if ($n >= 1 && $n <= $pages) {
                echo '<a href="' . dueUrl(array_merge($query, [$key => $n])) . '#dp-' . $key . '">' . $label . '</a>';
            }
        }
        echo '</nav>';
    }
}

$serviceLabels = [];
try {
    $report = loadDuePaymentReport($db, $today);
    try {
        $hasFlow = function_exists('paymentHasServiceFlow') && paymentHasServiceFlow($db);
        $svcSql = $hasFlow
            ? "SELECT s.service_id, s.service_type, f.service_name FROM services s LEFT JOIN customer_service_flow f ON f.service_id = s.service_id AND f.customer_id = s.customer_id WHERE COALESCE(s.is_delete, 'N') <> 'Y'"
            : "SELECT s.service_id, s.service_type, '' AS service_name FROM services s WHERE COALESCE(s.is_delete, 'N') <> 'Y'";
        foreach ($db->query($svcSql)->fetchAll(PDO::FETCH_ASSOC) as $svcRow) {
            $serviceLabels[(int)$svcRow['service_id']] = dueServiceLabel($svcRow);
        }
    } catch (Throwable $ignore) {
        $serviceLabels = [];
    }
    if ($search !== '') {
        $needle = $search;
        $matches = function ($row) use ($needle) {
            $haystack = implode(' ', [
                (string)($row['company_name'] ?? ''), (string)($row['customer_id'] ?? ''),
                (string)($row['service_name'] ?? ''), (string)($row['service_type'] ?? ''),
                (string)($row['reference'] ?? ''),
                (string)($row['instrument'] ?? ''), (string)($row['reason'] ?? ''),
                (string)($row['description'] ?? ''),
            ]);
            return stripos($haystack, $needle) !== false;
        };
        foreach (['due', 'older', 'review', 'unmapped', 'unallocated', 'old_invoices', 'old_payments'] as $key) {
            $report[$key] = array_values(array_filter($report[$key], $matches));
        }
    }
} catch (Throwable $e) {
    error_log('Due payment report: ' . $e->getMessage());
    http_response_code(500);
    $report = null;
}

function dueServicePill($sid, $row = null, array $serviceLabels = []) {
    $label = '';
    if ($row && (!empty($row['service_name']) || !empty($row['service_type']))) {
        $label = dueServiceLabel($row);
    } elseif ($sid && isset($serviceLabels[(int)$sid])) {
        $label = $serviceLabels[(int)$sid];
    }
    if ($label === '') return '<span class="dp-service-pill is-unlinked">Not linked</span>';
    return '<span class="dp-service-pill">' . dueEscape($label) . '</span>';
}

function dueInvoiceLinks(array $invoices) {
    if (!$invoices) return '<span class="dp-muted">—</span>';
    $links = [];
    foreach ($invoices as $inv) {
        $ref = trim((string)($inv['reference'] ?? ''));
        if ($ref === '') $ref = 'Invoice';
        $links[] = '<a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$inv['invoice_id'] . '">' . dueEscape($ref) . '</a>';
    }
    return '<div class="dp-invoice-list">' . implode('', $links) . '</div>';
}

function dueMailCell() {
    return '<td class="dp-mail-cell"><button type="button" class="dp-mail-btn" title="Coming soon" aria-label="Mail coming soon"><i class="fa fa-envelope" aria-hidden="true"></i></button><span class="dp-mail-note" hidden>Coming soon</span></td>';
}

$outstanding = $report ? $report['total'] + $report['unmapped_total'] : 0;
?>
<div id="wrapper" class="active">
<?php include __DIR__ . '/header.php'; ?>
<link rel="stylesheet" href="css/due-payment.css?v=<?= filemtime(__DIR__ . '/css/due-payment.css') ?>">
<main id="page-content-wrapper"><div class="dp-page">
    <div class="dp-heading">
        <div class="dp-title-wrap">
            <span class="dp-title-icon"><i class="fa fa-inr" aria-hidden="true"></i></span>
            <h1>Due Payment</h1>
        </div>
        <div class="dp-heading-right">
            <nav class="dp-tabs" aria-label="Payment period">
                <a href="<?= dueUrl(array_merge($query, ['tab' => 'due'])) ?>" <?= !$archive ? 'aria-current="page"' : '' ?>>Due Payment</a>
                <a href="<?= dueUrl(array_merge($query, ['tab' => 'before'])) ?>" <?= $archive ? 'aria-current="page"' : '' ?>>Before 1.1.2024</a>
            </nav>
            <?php if ($report && !$archive) { ?>
                <div class="dp-total">
                    <span><?= $search === '' ? 'Total Pending' : 'Filtered Pending' ?></span>
                    <strong><?= dueMoney($outstanding) ?></strong>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="dp-search-card">
        <form class="dp-search" method="get">
            <input type="hidden" name="tab" value="<?= $query['tab'] ?>">
            <div class="dp-search-input-wrap">
                <i class="fa fa-search dp-search-icon" aria-hidden="true"></i>
                <input type="search" name="q" aria-label="Search by Client Name, Service or Invoice" placeholder="Search by Client Name, Service or Invoice..." value="<?= dueEscape($search) ?>">
            </div>
            <button type="submit" class="dp-search-submit">Search</button>
            <?php if ($search !== '') { ?><a class="dp-search-clear" href="<?= dueUrl(['tab' => $query['tab']]) ?>">Clear</a><?php } ?>
        </form>
    </div>

    <?php if ($report === null) { ?>
        <p role="alert">Payment records could not be loaded. Refresh to retry.</p>
    <?php } elseif ($archive) { ?>
        <section id="dp-older">
            <div class="dp-card-header">
                <h2>Services still open <span class="dp-count-pill"><?= number_format(count($report['older'])) ?></span></h2>
            </div>
            <?php dueTable('older', $report['older'], $query, 'No open balance from the earlier books.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th class="dp-money">Amount Received</th><th class="dp-money">Amount Pending</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td>' . dueInvoiceLinks($row['invoices'] ?? []) . '</td>'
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
    <?php } else { ?>
        <section id="dp-due">
            <div class="dp-card-header">
                <h2>Outstanding by service <span class="dp-count-pill"><?= number_format(count($report['due'])) ?></span></h2>
            </div>
            <?php dueTable('due', $report['due'], $query, 'No outstanding services.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th class="dp-money">Amount Received</th><th class="dp-money">Amount Pending</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td>' . dueInvoiceLinks($row['invoices'] ?? []) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['received']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['current_due']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>

        <?php
        $unmappedById = [];
        foreach ($report['unmapped'] as $item) {
            $unmappedById[(int)$item['invoice_id']] = $item;
        }
        foreach ($report['review'] as $item) {
            $iid = (int)$item['invoice_id'];
            if (!isset($unmappedById[$iid])) {
                $unmappedById[$iid] = $item;
            }
        }
        $notLinkedInvoices = array_values($unmappedById);
        usort($notLinkedInvoices, function ($a, $b) {
            return strcmp((string)($b['invoice_date'] ?? ''), (string)($a['invoice_date'] ?? ''));
        });
        ?>
        <section id="dp-unmapped">
            <div class="dp-card-header">
                <h2>Not linked invoices <span class="dp-count-pill"><?= number_format(count($notLinkedInvoices)) ?></span></h2>
            </div>
            <?php dueTable('unmapped', $notLinkedInvoices, $query, 'Every invoice is linked to a service.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Invoices Issued</th><th>Date</th><th class="dp-money">Amount Pending</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $sid = (int)($row['service_id'] ?? ($row['suggestion']['service_id'] ?? 0));
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($sid, $row, $serviceLabels) . '</td>'
                    . '<td><a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$row['invoice_id'] . '">' . dueEscape($row['reference']) . '</a>' . (!empty($row['description']) ? '<small>' . dueEscape(mb_substr((string)$row['description'], 0, 60)) . '</small>' : '') . '</td>'
                    . '<td class="dp-date">' . dueDate($row['invoice_date']) . '</td>'
                    . '<td class="dp-money dp-amt-pending">' . dueMoney($row['gross']) . '</td>'
                    . '<td class="dp-review">' . dueEscape($row['reason']) . '</td>'
                    . dueMailCell();
            }); ?>
        </section>

        <section id="dp-unallocated">
            <div class="dp-card-header">
                <h2>Payments not attached to an invoice <span class="dp-count-pill"><?= number_format(count($report['unallocated'])) ?></span></h2>
            </div>
            <?php dueTable('unallocated', $report['unallocated'], $query, 'Every payment is attached to an invoice.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th>Received Date</th><th class="dp-money">Amount Received</th><th>Instrument</th><th>Status</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                $status = !empty($row['suggestion']) ? 'Suggested invoice available' : ($row['reason'] ?: 'Unattached payment');
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td class="dp-date">' . dueDate($row['deposit_date']) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['cleared']) . '</td>'
                    . '<td>' . dueEscape($row['instrument'] ?: '—') . '</td>'
                    . '<td class="dp-review">' . dueEscape($status) . '</td>'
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
