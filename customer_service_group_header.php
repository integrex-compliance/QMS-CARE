<?php
// Keep the saved next-stage selection on its original flow record.
$stageDates = [];
usort($stageFlows, function ($a, $b) { return $b['service_id'] <=> $a['service_id']; });
$firstFlow = $stageFlows[0];
$overviewDates = serviceAuditMilestones(null);
foreach ($stageFlows as $flow) {
    if ($flow['id'] < $firstFlow['id']) $firstFlow = $flow;
    $dates = serviceAuditMilestones($flow['audit_date']);
    $stageDates[] = ['service_id' => (int)$flow['service_id'], 'dates' => $dates];
    if ($overviewDates['certification_date'] === '' && $dates['certification_date'] !== '') {
        $overviewDates = $dates;
    }
}
$allowedFlowStages = $serviceStagesByName[$serviceName] ?? [];
$groupHeadingId = 'flow-group-' . (int)$firstFlow['id'];
$groupVisits = [];
if (isset($clientVisitsData) && is_array($clientVisitsData)) {
    $seenVisitIds = [];
    foreach ($stageFlows as $flow) {
        $fid = (int)($flow['service_id'] ?? 0);
        if ($fid > 0 && !empty($clientVisitsData['by_service'][$fid])) {
            foreach ($clientVisitsData['by_service'][$fid] as $v) {
                $vid = (int)($v['id'] ?? 0);
                if ($vid > 0 && isset($seenVisitIds[$vid])) continue;
                if ($vid > 0) $seenVisitIds[$vid] = true;
                $groupVisits[] = $v;
            }
        }
    }
    if (!empty($clientVisitsData['customer_level'])) {
        foreach ($clientVisitsData['customer_level'] as $v) {
            if (!empty($v['service_name']) && strcasecmp($v['service_name'], (string)$serviceName) !== 0) {
                continue;
            }
            $vid = (int)($v['id'] ?? 0);
            if ($vid > 0 && isset($seenVisitIds[$vid])) continue;
            if ($vid > 0) $seenVisitIds[$vid] = true;
            $groupVisits[] = $v;
        }
    }
    usort($groupVisits, function ($a, $b) {
        $cmp = strcmp((string)($b['raw_date'] ?? ''), (string)($a['raw_date'] ?? ''));
        if ($cmp !== 0) return $cmp;
        return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
    });
}
$groupVisitCount = count($groupVisits);
$runningMonthDt = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
$runningMonthYm = $runningMonthDt->format('Y-m');
$runningMonthLabel = $runningMonthDt->format('F Y');
$groupMonthVisits = array_values(array_filter($groupVisits, function ($v) use ($runningMonthYm) {
    return substr((string)($v['raw_date'] ?? ''), 0, 7) === $runningMonthYm;
}));
$groupMonthVisitCount = count($groupMonthVisits);
?>
<section class="service-flow-group" data-flow-name="<?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?>" aria-labelledby="<?php echo $groupHeadingId; ?>">
    <div class="service-flow-overview-heading">
        <h3 id="<?php echo $groupHeadingId; ?>" class="service-flow-label"><span class="service-flow-prefix">Type of Service:</span> <span class="service-flow-name-pill"><?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?></span></h3>
    </div>
    <?php
    $stageFlow = $firstFlow;
    $dateInputPrefix = 'overview-';
    include __DIR__ . '/customer_service_stage_dates.php';
    unset($dateInputPrefix);
    ?>
    <div class="service-flow-visit-field">
        <button type="button"
                class="service-flow-visit-btn<?php echo $groupVisitCount > 0 ? ' has-visits' : ''; ?>"
                data-service-name="<?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?>"
                data-visit-scope="Overall Total Visits"
                data-visits="<?php echo htmlspecialchars(json_encode($groupVisits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>"
                title="Click to view overall visit history for <?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?>">
            <i class="fa fa-map-marker" aria-hidden="true"></i>
            <span>Total Visits:</span>
            <strong class="service-flow-visit-count"><?php echo $groupVisitCount; ?></strong>
        </button>
        <button type="button"
                class="service-flow-visit-btn<?php echo $groupMonthVisitCount > 0 ? ' has-visits' : ''; ?>"
                data-service-name="<?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?>"
                data-visit-scope="This Month (<?php echo htmlspecialchars($runningMonthLabel, ENT_QUOTES, 'UTF-8'); ?>)"
                data-visits="<?php echo htmlspecialchars(json_encode($groupMonthVisits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>"
                title="Click to view <?php echo htmlspecialchars($runningMonthLabel, ENT_QUOTES, 'UTF-8'); ?> visits for <?php echo htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8'); ?>">
            <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
            <span>This Month:</span>
            <strong class="service-flow-visit-count"><?php echo $groupMonthVisitCount; ?></strong>
        </button>
    </div>
    <?php if (!$isReadOnlyServiceType) { ?>
    <div class="service-flow-stage-field">
        <label class="sr-only" for="overview-stage-<?php echo (int)$firstFlow['id']; ?>">Add Service Stage</label>
        <div class="service-flow-stage-select-wrap">
            <i class="fa fa-plus-circle service-flow-stage-icon" aria-hidden="true"></i>
            <select class="flow-current-stage" data-stage-action="add_stage" id="overview-stage-<?php echo (int)$firstFlow['id']; ?>" data-id="<?php echo (int)$firstFlow['id']; ?>" <?php echo $allowedFlowStages ? '' : 'disabled'; ?>>
                <option value=""><?php echo $allowedFlowStages ? 'Add Service Stage' : 'Set stages in Master Creator'; ?></option>
                <?php foreach ($allowedFlowStages as $stage) { ?>
                <option value="<?php echo htmlspecialchars($stage, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($stage, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php } ?>
            </select>
        </div>
    </div>
    <?php } ?>
</section>
