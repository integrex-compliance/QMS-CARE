<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/include/due_payment_report.php';
require_once __DIR__ . '/include/due_payment_view.php';
$duePageFile = 'excessPayment.php';
if (!paymentCanManageLinks()) {
    header('Location: invalidAccess.php?errorCode=102');
    exit;
}
require_once __DIR__ . '/dbConnect.php';
$pageIdentifier = 'Exceed Payment';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$query = [];
if ($search !== '') $query['q'] = $search;

$serviceLabels = [];
$excess = [];
$excessTotal = 0;
try {
    $report = loadDuePaymentReport($db, $today);
    $serviceLabels = dueServiceLabels($db);
    $excess = $report['excess'];
    if ($search !== '') {
        $needle = $search;
        $excess = array_values(array_filter($excess, function ($row) use ($needle, $serviceLabels) {
            $service = $serviceLabels[(int)($row['service_id'] ?? 0)] ?? '';
            $haystack = implode(' ', [
                (string)($row['company_name'] ?? ''), (string)($row['customer_id'] ?? ''),
                $service, (string)($row['service_name'] ?? ''), (string)($row['service_type'] ?? ''),
                (string)($row['instrument'] ?? ''), (string)($row['reason'] ?? ''),
            ]);
            return stripos($haystack, $needle) !== false;
        }));
    }
    $excessTotal = array_sum(array_column($excess, 'excess'));
} catch (Throwable $e) {
    error_log('Excess payment report: ' . $e->getMessage());
    http_response_code(500);
    $report = null;
}

?>
<div id="wrapper" class="active">
<?php include __DIR__ . '/header.php'; ?>
<link rel="stylesheet" href="css/due-payment.css?v=<?= filemtime(__DIR__ . '/css/due-payment.css') ?>">
<main id="page-content-wrapper"><div class="dp-page">
    <div class="dp-toolbar">
        <div class="dp-title-wrap">
            <span class="dp-title-icon"><i class="fa fa-money" aria-hidden="true"></i></span>
            <h1>Exceed Payment</h1>
        </div>
        <form class="dp-search" method="get">
            <div class="dp-search-input-wrap">
                <i class="fa fa-search dp-search-icon" aria-hidden="true"></i>
                <input type="search" name="q" aria-label="Search by Client Name, Service or Instrument" placeholder="Search by Client Name, Service or Instrument..." value="<?= dueEscape($search) ?>">
            </div>
            <button type="submit" class="dp-search-submit">Search</button>
            <?php if ($search !== '') { ?><a class="dp-search-clear" href="<?= dueUrl([]) ?>">Clear</a><?php } ?>
        </form>
        <?php if ($report) { ?>
            <div class="dp-total dp-total-excess">
                <span><?= $search === '' ? 'Total Exceed' : 'Filtered Exceed' ?></span>
                <strong><?= dueMoney($excessTotal) ?></strong>
            </div>
        <?php } ?>
    </div>

    <?php if ($report === null) { ?>
        <p role="alert">Payment records could not be loaded. Refresh to retry.</p>
    <?php } else { ?>
        <section id="dp-excess">
            <div class="dp-card-header">
                <h2>Exceed payments <span class="dp-count-pill"><?= number_format(count($excess)) ?></span></h2>
            </div>
            <?php dueTable('excess', $excess, $query, 'No services have an excess payment.', function ($part, $row = null) use ($serviceLabels) {
                if ($part === 'head') {
                    return '<th>Client Name</th><th>Service Name</th><th class="dp-money">Amount Decided</th><th class="dp-money">Amount Received</th><th class="dp-money">Exceed Payment</th><th>Payment instruments</th><th class="dp-mail-col">Mail</th>';
                }
                $link = dueAccountLink($row);
                return '<td>' . ($link !== '' ? '<a class="dp-account" href="' . dueEscape($link) . '">' . dueEscape(trim($row['company_name']) ?: 'Client') . '</a>' : dueEscape($row['company_name'])) . '</td>'
                    . '<td>' . dueServicePill($row['service_id'] ?? 0, $row, $serviceLabels) . '</td>'
                    . '<td class="dp-money">' . dueMoney($row['decided']) . '</td>'
                    . '<td class="dp-money dp-amt-received">' . dueMoney($row['received']) . '</td>'
                    . '<td class="dp-money dp-amt-excess">' . dueMoney($row['excess'] ?? 0) . '</td>'
                    . '<td>' . dueEscape($row['instrument'] ?: '—') . '</td>'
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
