<div class="service-flow-dates" data-flow-id="<?php echo (int)$stageFlow['id']; ?>" data-stage-dates="<?php echo htmlspecialchars(json_encode($stageDates), ENT_QUOTES, 'UTF-8'); ?>">
    <div class="qms-milestones-row">
    <?php foreach (['certification_date' => 'CA/RC Date', 'next_service_type' => 'Next Service Due', 'next_service_date' => 'Due Date'] as $column => $label) {
        $value = $column === 'next_service_type' ? $stageFlow[$column] : $overviewDates[$column];
        $inputId = ($dateInputPrefix ?? '') . 'flow-' . (int)$stageFlow['id'] . '-' . $column;
    ?>
        <div class="qms-milestone-field">
            <label for="<?php echo $inputId; ?>"><i class="fa <?php echo $column === 'next_service_type' ? 'fa-list' : 'fa-calendar'; ?>" aria-hidden="true"></i> <?php echo $label; ?></label>
            <?php if ($column === 'next_service_type') { ?>
            <select id="<?php echo $inputId; ?>" class="flow-milestone" data-id="<?php echo (int)$stageFlow['id']; ?>" data-column="<?php echo $column; ?>" <?php echo $isReadOnlyServiceType ? 'disabled readonly' : ''; ?>>
                <option value="">Select next stage</option>
                <?php if ($value !== '' && !in_array($value, $allowedFlowStages ?? [], true)) { ?>
                <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>" selected disabled><?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?> (existing)</option>
                <?php } ?>
                <?php foreach ($allowedFlowStages ?? [] as $stage) { ?>
                <option value="<?php echo htmlspecialchars($stage, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $stage === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($stage, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php } ?>
            </select>
            <?php } else { ?>
            <input id="<?php echo $inputId; ?>" class="lookslike-label" data-column="<?php echo $column; ?>" value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>" placeholder="dd.mm.yyyy" readonly>
            <?php } ?>
        </div>
    <?php } ?>
    </div>
</div>
