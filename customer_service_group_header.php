<?php
// Keep the overview's date record stable as more stages are added.
usort($stageFlows, function ($a, $b) { return $a['id'] <=> $b['id']; });
$firstFlow = $stageFlows[0];
$allowedFlowStages = $serviceStagesByName[$serviceName] ?? [];
$groupHeadingId = 'flow-group-' . (int)$firstFlow['id'];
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
