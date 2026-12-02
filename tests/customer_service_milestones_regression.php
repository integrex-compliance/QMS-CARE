<?php
require_once __DIR__ . '/../customer_service_flow.php';
// Render the real template with isolated fixtures; no database or session writes.
function renderMilestones(array $customerFlows, $isReadOnlyServiceType = false) {
    $_GET['customerid'] = 1;
    $_SESSION['service_flow_csrf'] = 'test';
    $allServiceStages = ['CA', 'SA-1', 'Gold', 'Silver', 'Bronze'];
    $serviceStagesByName = ['ISO 9001' => ['CA', 'SA-1'], 'ZED' => ['Gold', 'Silver', 'Bronze']];
    $customer = [];
    ob_start();
    require __DIR__ . '/../customer_service_milestones.php';
    $html = ob_get_clean();
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    return new DOMXPath($document);
}
function expectMilestone($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$flows = [];
foreach ([['ISO 9001', 'CA'], ['ISO 9001', 'CA'], ['ISO 9001', 'SA-1'], ['ZED', 'Gold'], ['ZED', 'Silver'], ['ZED', 'Bronze']] as $i => $entry) {
    $flows[] = ['id' => $i + 1, 'service_id' => $i + 101, 'service_name' => $entry[0], 'current_stage' => $entry[1], 'active' => 1, 'audit_date' => '2026-11-28', 'next_service_type' => ''];
}
$flows[0]['next_service_type'] = 'SA-1';
$flows[2]['audit_date'] = '2023-03-31';
// Older service rows can receive newer flow IDs when legacy records are linked.
$flows[1]['id'] = 70;
$xpath = renderMilestones($flows);
expectMilestone($xpath->query('//select[@data-column="next_service_type" and @id=//label[normalize-space(.)="Next Service Due"]/@for]')->length === 2, 'Next Service Due labels the stage dropdown for each service');
expectMilestone($xpath->query('//input[@data-column="next_service_date" and @id=//label[normalize-space(.)="Due Date"]/@for]')->length === 2, 'Due Date labels the date picker for each service');
expectMilestone($xpath->query('//section[@class="service-flow-group"]')->length === 2, 'One group per service type');
expectMilestone($xpath->query('//h3[contains(., "ISO 9001")]')->length === 1, 'Service type name appears in a single group heading');
expectMilestone($xpath->query('//div[@class="service-flow-dates"]')->length === 2, 'Overview has one date row per service type, regardless of stage count');
expectMilestone($xpath->query('//input')->length === 4 && $xpath->query('//select[@data-column="next_service_type"]')->length === 2, 'Each type shows dates and a restricted next-stage dropdown');
expectMilestone($xpath->query('//section[@data-flow-name="ISO 9001"]//option[@value="Gold"]')->length === 0, 'ISO dropdowns must not offer ZED stages');
expectMilestone($xpath->query('//section[@data-flow-name="ZED"]//option[@value="CA"]')->length === 0, 'ZED dropdowns must not offer ISO stages');
expectMilestone($xpath->query('//label[text()="Add Service Stage"]')->length === 2, 'Each type has one Add Service Stage control');
expectMilestone($xpath->query('//select[@class="flow-current-stage"]')->length === 2, 'Stage addition remains available once per type');
expectMilestone($xpath->query('//select[@data-stage-action="add_stage"]')->length === 2, 'Overview dropdowns must add new entries');
expectMilestone($xpath->query('//input[@id="overview-flow-1-certification_date" and @value="31.03.2023" and @readonly]')->length === 1, 'The last added ISO service supplies the audit date even when backdated');
expectMilestone($xpath->query('//input[@id="overview-flow-1-next_service_date" and @value="29.02.2024" and @readonly]')->length === 1, 'Due date clamps to the last day of the target month');
expectMilestone($xpath->query('//input[@id="overview-flow-4-next_service_date" and @value="28.10.2027"]')->length === 1, 'Each service type has its own latest audit date');
$reordered = renderMilestones(array_reverse($flows));
expectMilestone($reordered->query('//section[@data-flow-name="ISO 9001"]//select[@class="flow-current-stage" and @data-id="1"]')->length === 1, 'Overview keeps its date record when stage display order changes');
$ids = [];
foreach ($xpath->query('//*[@id]') as $element) $ids[] = $element->getAttribute('id');
expectMilestone(count($ids) === count(array_unique($ids)), 'Controls must have unique IDs');
$flows[0]['active'] = 0;
$xpath = renderMilestones($flows);
expectMilestone($xpath->query('//section[@data-flow-name="ISO 9001"]')->length === 1, 'Service type stays visible while another stage is active');
expectMilestone($xpath->query('//div[@data-flow-id="1"]')->length === 0, 'Archived rows must stay hidden');
expectMilestone($xpath->query('//section[@data-flow-name="ISO 9001"]//select[@class="flow-current-stage" and @data-id="3"]')->length === 1, 'Deleting the original record selects the next active record');
$xpath = renderMilestones($flows, true);
expectMilestone($xpath->query('//select[not(@disabled)]')->length === 0 && $xpath->query('//input[not(@readonly)]')->length === 0, 'Read-only accounts must not expose stage or date editing');
$xpath = renderMilestones([]);
expectMilestone($xpath->query('//section')->length === 0 && $xpath->query('//p[@class="service-flow-empty"]')->length === 1, 'Empty state must not leave an empty group');
$unconfigured = $flows[1];
$unconfigured['service_name'] = 'Unconfigured';
$xpath = renderMilestones([$unconfigured]);
expectMilestone($xpath->query('//select[@class="flow-current-stage" and @disabled]')->length === 1, 'Unconfigured types must not offer global stage choices');
expectMilestone($xpath->query('//option[@value!=""]')->length === 0, 'An empty mapping must remain empty in all dropdowns');
$flows[0]['active'] = 1;
$newStage = $flows[2];
$newStage['id'] = 71;
$newStage['service_id'] = 110;
$newStage['current_stage'] = 'SA-2';
$newStage['audit_date'] = null;
$flows[] = $newStage;
$xpath = renderMilestones($flows);
$iso = '//section[@data-flow-name="ISO 9001"]';
expectMilestone($xpath->query($iso . '//input[@value="31.03.2023" or @value="29.02.2024"]')->length === 2, 'A blank SA-2 keeps the audit and due dates from SA-1');
expectMilestone($xpath->query($iso . '//select[@data-column="next_service_type"]/option[@value="SA-1" and @selected]')->length === 1, 'Adding a stage preserves the saved next-stage choice');
$stageDates = json_decode($xpath->evaluate('string(' . $iso . '//div/@data-stage-dates)'), true);
expectMilestone(array_column($stageDates, 'service_id') === [110, 103, 102, 101], 'Autosave receives the same active stages in newest-first order, including undated stages');
$flows[6]['audit_date'] = '2026-12-02';
$xpath = renderMilestones($flows);
expectMilestone($xpath->query($iso . '//input[@value="02.12.2026" or @value="02.11.2027"]')->length === 2, 'The newly dated SA-2 takes over both dates');
$flows[6]['active'] = 0;
$xpath = renderMilestones($flows);
expectMilestone($xpath->query($iso . '//input[@value="31.03.2023"]')->length === 1, 'Archiving SA-2 restores the previous active service dates');
$flows[6]['active'] = 1;
$flows[6]['audit_date'] = '';
$flows[2]['audit_date'] = '0000-00-00';
$xpath = renderMilestones($flows);
expectMilestone($xpath->query($iso . '//input[@value="28.11.2026" or @value="28.10.2027"]')->length === 2, 'Skip consecutive undated stages, including a legacy zero date');
$flows[0]['audit_date'] = $flows[1]['audit_date'] = null;
$xpath = renderMilestones($flows);
expectMilestone($xpath->query($iso . '//input[@value=""]')->length === 2, 'Both dates are blank when no active stage in the same service type has an audit date');
echo "PASS: latest audit and eleven-month due dates, independent service types, stage additions, archived stages and read-only access\n";
