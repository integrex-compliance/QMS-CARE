<?php
require_once __DIR__ . '/dashboard_projects.php';
require_once __DIR__ . '/client_visits.php';
$dashboardProjects = [];
$projectVisitsMap = [];
$dashboardProjectsError = false;
try {
    // The parent dashboard has already authorized and resolved this user.
    $dashboardProjects = dashboardProjectsForUser($db, (int)($userRow['user_id'] ?? 0));
    $projectVisitsMap = fetchVisitsForProjects($db, $dashboardProjects);
} catch (Throwable $e) {
    error_log('Dashboard projects unavailable: ' . $e->getMessage());
    $dashboardProjectsError = true;
}
$projectClientIds = [];
$projectStatusCounts = ['Under Marketing' => 0, 'Under Working' => 0];
foreach ($dashboardProjects as $project) {
    $projectClientIds[(string)$project['customer_id']] = true;
    $projectStatusCounts[$project['add_service_to']]++;
}
$projectEscape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
?>
<section class="my-projects" aria-labelledby="my-projects-title">
    <div class="my-projects-heading">
        <div><h2 id="my-projects-title"><i class="fa fa-briefcase" aria-hidden="true"></i> My project</h2>
            <p>Under Marketing and Under Working services assigned to <?php echo $projectEscape($userName); ?>.</p></div>
        <?php if (!$dashboardProjectsError): ?><span class="my-projects-total"><?php echo count($dashboardProjects); ?> services &middot; <?php echo count($projectClientIds); ?> clients</span><?php endif; ?>
    </div>
    <?php if ($dashboardProjectsError): ?>
        <div class="my-projects-empty" role="alert">Unable to load projects. Please refresh the page and try again.</div>
    <?php elseif (!$dashboardProjects): ?>
        <div class="my-projects-empty"><i class="fa fa-briefcase" aria-hidden="true"></i><h3>No active projects assigned</h3><p>Services will appear here when this person is assigned as Dealing Officer, Lead Auditor or Lead Consultant with an Under Marketing or Under Working status.</p></div>
    <?php else: ?>
        <div class="my-projects-toolbar">
            <div class="my-projects-filters" role="group" aria-label="Filter projects by status">
                <button type="button" class="my-projects-filter active" data-status="" aria-pressed="true">All <span><?php echo count($dashboardProjects); ?></span></button>
                <?php foreach ($projectStatusCounts as $status => $count): ?>
                    <button type="button" class="my-projects-filter" data-status="<?php echo $status; ?>" aria-pressed="false"><?php echo $status; ?> <span><?php echo $count; ?></span></button>
                <?php endforeach; ?>
            </div>
            <label class="my-projects-search"><i class="fa fa-search" aria-hidden="true"></i><span class="sr-only">Search projects</span><input type="search" id="my-projects-search" placeholder="Search client, service or person..."></label>
        </div>
        <div class="my-projects-table-wrap">
            <table class="my-projects-table">
                <thead><tr><th scope="col">Client name</th><th scope="col">Service / stage</th><th scope="col">Status</th><th scope="col">Assigned role</th><th scope="col">Dealing Officer</th><th scope="col">Lead Auditor</th><th scope="col">Lead Consultant</th><th scope="col">Visits</th></tr></thead>
                <tbody>
                <?php foreach ($dashboardProjects as $project):
                    $cid = (int)$project['customer_id'];
                    $sid = (int)$project['service_id'];
                    $svcVisits = $projectVisitsMap[$cid . ':' . $sid] ?? [];
                    $custLegacyVisits = $projectVisitsMap[$cid . ':0'] ?? [];
                    $allRowVisits = array_merge($svcVisits, $custLegacyVisits);
                    $visitCount = count($allRowVisits);
                    $clientTitle = trim((string)$project['company_name']) ?: 'Client #' . $project['customer_id'];
                    $serviceTitle = (trim((string)$project['service_name']) ?: 'Service') . ' - ' . (trim((string)$project['service_type']) ?: 'Stage not set');
                    $visitsJson = htmlspecialchars(json_encode($allRowVisits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                ?>
                    <tr data-project-status="<?php echo $project['add_service_to']; ?>">
                        <td><a class="my-projects-client" href="customerAccountDetails.php?customerid=<?php echo rawurlencode((string)$project['customer_id']); ?>"><?php echo $projectEscape($clientTitle); ?></a><small>Client #<?php echo $projectEscape($project['customer_id']); ?></small></td>
                        <td><strong><?php echo $projectEscape(trim((string)$project['service_name']) ?: 'Service'); ?></strong><small><?php echo $projectEscape(trim((string)$project['service_type']) ?: 'Stage not set'); ?> &middot; #<?php echo $projectEscape($project['service_id']); ?></small></td>
                        <td><span class="my-projects-status <?php echo $project['add_service_to'] === 'Under Marketing' ? 'marketing' : 'working'; ?>"><?php echo $project['add_service_to']; ?></span></td>
                        <td><?php foreach ($project['roles'] as $projectRole): ?><span class="my-projects-role"><?php echo $projectRole; ?></span><?php endforeach; ?></td>
                        <?php foreach (['handel_by', 'auditor', 'consultant'] as $field): ?><td><?php echo $projectEscape(trim((string)$project[$field]) ?: '—'); ?></td><?php endforeach; ?>
                        <td>
                            <button type="button"
                                class="my-projects-visit-btn<?php echo $visitCount > 0 ? ' has-visits' : ''; ?>"
                                data-client-name="<?php echo $projectEscape($clientTitle); ?>"
                                data-service-title="<?php echo $projectEscape($serviceTitle); ?>"
                                data-visits="<?php echo $visitsJson; ?>"
                                title="Click to view visit dates &amp; times">
                                <i class="fa fa-map-marker" aria-hidden="true"></i> <?php echo $visitCount; ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="my-projects-no-results" hidden>No projects match your search.</div>
        <div class="my-projects-footer" id="my-projects-result-count" aria-live="polite">Showing <?php echo count($dashboardProjects); ?> of <?php echo count($dashboardProjects); ?> services</div>
    <?php endif; ?>
</section>
<div class="modal fade" id="projectVisitsModal" tabindex="-1" role="dialog" aria-labelledby="projectVisitsModalTitle" aria-hidden="true">
    <div class="modal-dialog" role="document" style="max-width: 640px; margin-top: 60px;">
        <div class="modal-content" style="border-radius: 12px; overflow: hidden; border: 1px solid #cbd5e1;">
            <div class="modal-header" style="background: linear-gradient(135deg, #0d4d8b, #1d4ed8); color: #fff; padding: 14px 18px;">
                <h5 class="modal-title" id="projectVisitsModalTitle" style="font-weight: 700; font-size: 15px; margin: 0;">Client Visit History</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: #fff; opacity: 0.9;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" style="padding: 18px; background: #fff;">
                <div id="projectVisitsSubtitle" style="font-size: 12.5px; color: #64748b; margin-bottom: 12px;"></div>
                <div id="projectVisitsList"></div>
            </div>
            <div class="modal-footer" style="padding: 10px 18px; background: #f8fafc;">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
