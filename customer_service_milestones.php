<div id="customerServiceMilestones" data-customer="<?php echo (int)$_GET['customerid']; ?>" data-csrf="<?php echo htmlspecialchars($_SESSION['service_flow_csrf'], ENT_QUOTES, 'UTF-8'); ?>" data-readonly="<?php echo $isReadOnlyServiceType ? '1' : '0'; ?>">
    <?php
    $milestoneGroups = [];
    foreach ($customerFlows as $flow) {
        if ($flow['active']) $milestoneGroups[$flow['service_name']][] = $flow;
    }
    foreach ($milestoneGroups as $serviceName => $stageFlows) {
        include __DIR__ . '/customer_service_group_header.php';
    }
    ?>
    <?php if (!$milestoneGroups) { ?><p class="service-flow-empty">Select a service to create its section and individual dates.</p><?php } ?>
</div>
