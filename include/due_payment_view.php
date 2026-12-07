<?php
/**
 * Shared view helpers for the payment pages.
 *
 * The due payment page and the excess payment page show the same money in
 * different ways, so they use the same helpers here.
 */
if (!function_exists('dueEscape')) {
    function dueEscape($text) { return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('dueUrl')) {
    /**
     * A link to the page that is showing. The page sets $duePageFile before
     * this file is loaded, so both payment pages can use the same helper.
     */
    function dueUrl(array $params) {
        $base = $GLOBALS['duePageFile'] ?? 'duePayment.php';
        return $base . '?' . dueEscape(http_build_query($params));
    }
}
if (!function_exists('dueMoney')) {
    function dueMoney($cents) { return $cents === null ? '—' : '₹' . number_format($cents / 100, 2); }
}
if (!function_exists('dueDate')) {
    function dueDate($iso) {
        if (!$iso || strlen($iso) < 10) return '—';
        return substr($iso, 8, 2) . '.' . substr($iso, 5, 2) . '.' . substr($iso, 0, 4);
    }
}
if (!function_exists('dueServiceLabel')) {
    /** Label of a service, e.g. "ISO 9001 · CA". */
    function dueServiceLabel(array $row) {
        $name = trim((string)($row['service_name'] ?? ''));
        $type = trim((string)($row['service_type'] ?? ''));
        $label = $name !== '' ? $name : $type;
        if ($label === '') $label = 'Service';
        if ($name !== '' && $type !== '' && strcasecmp($name, $type) !== 0) $label .= ' · ' . $type;
        return $label;
    }
}
if (!function_exists('dueAccountLink')) {
    /** Link to the client account, at the service row when one is known. */
    function dueAccountLink(array $row) {
        $sid = (int)($row['service_id'] ?? 0);
        $customer = (string)($row['customer_id'] ?? '');
        if ($customer === '') return '';
        return 'customerAccountDetails.php?customerid=' . rawurlencode($customer) . ($sid ? '#service-row' . $sid : '');
    }
}
if (!function_exists('dueServicePill')) {
    /** The service of a row, or a plain "Not linked" mark when there is none. */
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
}
if (!function_exists('dueInvoiceLinks')) {
    /** Links to the invoices of a service, collapsing extras past $limit. */
    function dueInvoiceLinks(array $invoices, int $limit = 4) {
        if (!$invoices) return '<span class="dp-muted">—</span>';
        $renderLink = function (array $inv): string {
            $ref = trim((string)($inv['reference'] ?? ''));
            if ($ref === '') $ref = 'Invoice';
            return '<a class="dp-invoice" target="_blank" rel="noopener" href="viewInvoicePdf.php?invoiceId=' . (int)$inv['invoice_id'] . '">' . dueEscape($ref) . '</a>';
        };
        $visible = array_slice($invoices, 0, $limit);
        $extra = array_slice($invoices, $limit);
        $html = '<div class="dp-invoice-list">';
        foreach ($visible as $inv) $html .= $renderLink($inv);
        if ($extra) {
            $extraCount = count($extra);
            $html .= '<div class="dp-invoice-extra" hidden>';
            foreach ($extra as $inv) $html .= $renderLink($inv);
            $html .= '</div>';
            $html .= '<button type="button" class="dp-invoice-more" data-more-count="' . $extraCount . '" aria-expanded="false">+' . $extraCount . ' more</button>';
        }
        return $html . '</div>';
    }
}
if (!function_exists('dueMailCell')) {
    /** The mail button, which is not built yet. */
    function dueMailCell() {
        return '<td class="dp-mail-cell"><button type="button" class="dp-mail-btn" title="Coming soon" aria-label="Mail coming soon"><i class="fa fa-envelope" aria-hidden="true"></i></button><span class="dp-mail-note" hidden>Coming soon</span></td>';
    }
}
if (!function_exists('dueServiceLabels')) {
    /**
     * The label of every service of the firm, so a row can be named even when
     * the report did not carry the name with it.
     */
    function dueServiceLabels(PDO $db) {
        $labels = [];
        try {
            $hasFlow = function_exists('paymentHasServiceFlow') && paymentHasServiceFlow($db);
            $sql = $hasFlow
                ? "SELECT s.service_id, s.service_type, f.service_name FROM services s LEFT JOIN customer_service_flow f ON f.service_id = s.service_id AND f.customer_id = s.customer_id WHERE COALESCE(s.is_delete, 'N') <> 'Y'"
                : "SELECT s.service_id, s.service_type, '' AS service_name FROM services s WHERE COALESCE(s.is_delete, 'N') <> 'Y'";
            foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $labels[(int)$row['service_id']] = dueServiceLabel($row);
            }
        } catch (Throwable $ignore) {
            $labels = [];
        }
        return $labels;
    }
}
if (!function_exists('dueNotLinkedInvoices')) {
    /**
     * Collect invoices that have no linked service, sorted newest first.
     */
    function dueNotLinkedInvoices(?array $report): array {
        if (!$report) return [];
        $list = [];
        foreach (['unmapped', 'review'] as $bucket) {
            foreach ($report[$bucket] ?? [] as $item) {
                if ((int)($item['service_id'] ?? 0)) continue;
                $list[(int)$item['invoice_id']] = $item;
            }
        }
        $list = array_values($list);
        usort($list, function ($a, $b) {
            return strcmp((string)($b['invoice_date'] ?? ''), (string)($a['invoice_date'] ?? ''));
        });
        return $list;
    }
}
if (!function_exists('dueBuildPaymentTabs')) {
    /**
     * Build the view tabs shown at the top of the Due Payment page.
     */
    function dueBuildPaymentTabs(?array $report, string $activeKey, string $search = ''): array {
        $tabUrl = function (string $target) use ($search): string {
            $params = ['view' => $target];
            if ($search !== '') $params['q'] = $search;
            return 'duePayment.php?' . http_build_query($params);
        };
        return [
            ['label' => 'Due Payment', 'url' => $tabUrl('due'), 'active' => $activeKey === 'due',
                'count' => $report ? count($report['due']) : null],
            ['label' => 'Before 1.1.2024', 'url' => $tabUrl('before'), 'active' => $activeKey === 'before',
                'count' => null],
        ];
    }
}
if (!function_exists('dueRenderPageTabs')) {
    /**
     * Render the payment report view tabs at the top of the page.
     */
    function dueRenderPageTabs(array $tabs): void {
        if (!$tabs) return;
        echo '<nav class="dp-page-tabs" role="tablist" aria-label="Payment views">';
        foreach ($tabs as $tab) {
            if (!is_array($tab) || empty($tab['label'])) continue;
            $active = !empty($tab['active']);
            $count = isset($tab['count']) ? (int)$tab['count'] : null;
            echo '<a class="dp-page-tab' . ($active ? ' is-active' : '') . '" role="tab"'
                . ' href="' . dueEscape((string)($tab['url'] ?? '#')) . '"'
                . ($active ? ' aria-current="page"' : '') . '>'
                . dueEscape((string)$tab['label']);
            if ($count !== null) {
                echo '<span class="dp-page-tab-count">' . number_format($count) . '</span>';
            }
            echo '</a>';
        }
        echo '</nav>';
    }
}
if (!function_exists('dueTable')) {
    /**
     * Render one table with its own pager.
     *
     * The $render callable is given 'head' to return the column headers and
     * 'row' with each row to return its cells.
     */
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
}
