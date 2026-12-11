<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Asia/Kolkata');
if (empty($_SESSION['id']) || empty($_SESSION['username'])) {
    header('Location: index.php?errorCode=101');
    exit;
}
require_once __DIR__ . '/dbConnect.php';
require_once __DIR__ . '/include/hrms.php';
require_once __DIR__ . '/include/payroll.php';

$pageIdentifier = 'HRMS';
$actorRole = (string)($_SESSION['role'] ?? '');
$canManageHrms = hrms_is_main_admin($actorRole);
$canViewSalaryTab = payroll_is_authorized_role($actorRole);

$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$hrmsError = '';
$hrmsUsers = [];
$grants = [];
$weekoffDay = 0;
$hrmsHolidays = [];
$initialSalarySheet = null;

$initYear = (int)date('Y');
$initMonth = (int)date('n');

try {
    $weekoffDay = hrms_weekoff_day($db);
    $hrmsHolidays = hrms_list_holidays($db);
    if ($canManageHrms) {
        $hrmsUsers = hrms_active_users($db);
        foreach ($db->query('SELECT viewer_user_id, target_user_id FROM hrms_dashboard_access')->fetchAll(PDO::FETCH_ASSOC) as $grant) {
            $grants[(int)$grant['viewer_user_id']][] = (int)$grant['target_user_id'];
        }
    } else {
        $allowedIds = hrms_dashboard_targets($db, $_SESSION['id']);
        foreach (hrms_active_users($db) as $member) {
            if ((int)$member['user_id'] === (int)$_SESSION['id'] || in_array((int)$member['user_id'], $allowedIds, true)) $hrmsUsers[] = $member;
        }
    }
    if ($canViewSalaryTab) {
        $initialSalarySheet = payroll_calculate_all_employees($db, $initYear, $initMonth);
    }
} catch (Exception $e) {
    error_log('HRMS page failed: ' . $e->getMessage());
    $hrmsError = 'HRMS settings are temporarily unavailable. Please reload to try again.';
}

if (empty($_SESSION['hrms_csrf'])) $_SESSION['hrms_csrf'] = bin2hex(random_bytes(32));
function hrms_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

$requestedTab = strtolower(trim((string)($_GET['tab'] ?? '')));
$validTabs = $canViewSalaryTab ? ['salary', 'holiday', 'permission'] : ['holiday', 'permission'];
$activeTab = in_array($requestedTab, $validTabs, true) ? $requestedTab : $validTabs[0];
?>
<div id="wrapper" class="active">
    <?php include_once __DIR__ . '/header.php'; ?>
    <link rel="stylesheet" href="css/hrms.css?v=<?php echo filemtime(__DIR__ . '/css/hrms.css'); ?>">
    <main id="page-content-wrapper" class="hrms-page">
        <div class="hrms-content">
            <div class="hrms-heading">
                <div>
                    <span class="hrms-eyebrow">HUMAN RESOURCES &amp; PAYROLL LEDGER</span>
                    <h1>HRMS &amp; Salary</h1>
                    <p>Manage monthly payroll, paid holidays, weekly offs, and dashboard permissions in one workspace.</p>
                </div>
                <span class="hrms-role"><i class="fa fa-shield" aria-hidden="true"></i> <?php echo $canManageHrms ? 'Main Admin controls' : ($canViewSalaryTab ? 'Finance Payroll access' : 'Your workspace settings'); ?></span>
            </div>

            <?php if ($hrmsError): ?>
                <div class="alert alert-danger" role="alert"><?php echo hrms_escape($hrmsError); ?></div>
            <?php else: ?>
                <!-- Accounting-style Tab Navigation -->
                <div class="hrms-tabs-bar" role="tablist" aria-label="HRMS Sections">
                    <?php if ($canViewSalaryTab): ?>
                    <button type="button" class="hrms-tab-btn <?php echo $activeTab === 'salary' ? 'is-active' : ''; ?>" data-tab="salary" role="tab" aria-selected="<?php echo $activeTab === 'salary' ? 'true' : 'false'; ?>">
                        <i class="fa fa-inr" aria-hidden="true"></i>
                        <span>Salary</span>
                        <span class="hrms-tab-badge"><?php echo (int)($initialSalarySheet['totals']['employee_count'] ?? 0); ?></span>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="hrms-tab-btn <?php echo $activeTab === 'holiday' ? 'is-active' : ''; ?>" data-tab="holiday" role="tab" aria-selected="<?php echo $activeTab === 'holiday' ? 'true' : 'false'; ?>">
                        <i class="fa fa-calendar" aria-hidden="true"></i>
                        <span>Holiday</span>
                        <span class="hrms-tab-badge" id="hrmsHolidayTabCount"><?php echo count($hrmsHolidays); ?></span>
                    </button>
                    <button type="button" class="hrms-tab-btn <?php echo $activeTab === 'permission' ? 'is-active' : ''; ?>" data-tab="permission" role="tab" aria-selected="<?php echo $activeTab === 'permission' ? 'true' : 'false'; ?>">
                        <i class="fa fa-lock" aria-hidden="true"></i>
                        <span>Dashboard Permission</span>
                    </button>
                </div>

                <?php if ($canViewSalaryTab): ?>
                <!-- TAB 1: SALARY & PAYROLL REGISTER -->
                <div id="hrmsPaneSalary" class="hrms-tab-pane <?php echo $activeTab === 'salary' ? 'is-active' : ''; ?>" role="tabpanel">
                    <section class="hrms-card" aria-labelledby="hrms-salary-title">
                        <div class="hrms-section-heading" style="margin-bottom: 18px;">
                            <span class="hrms-icon" style="background: #ecfdf5; color: #047857;"><i class="fa fa-book" aria-hidden="true"></i></span>
                            <div>
                                <h2 id="hrms-salary-title">Monthly Payroll Register — <span id="hrmsSalaryMonthHeading"><?php echo hrms_escape($initialSalarySheet['month_label'] ?? date('F Y')); ?></span></h2>
                                <p>Daily attendance-linked payroll (Basic ÷ 26, paid holidays, 4-late grace / 5+ retroactive rule, incentives &amp; allowances).</p>
                            </div>
                            <span class="hrms-tag">Main Admin &amp; Finance</span>
                        </div>

                        <div class="hrms-toolbar-row">
                            <div class="hrms-month-bar">
                                <button type="button" class="hrms-month-nav-btn" id="btnHrmsPrevMonth"><i class="fa fa-chevron-left"></i> Past Month</button>
                                <span class="hrms-month-current-label" id="hrmsSalaryMonthLabel"><?php echo hrms_escape($initialSalarySheet['month_label'] ?? date('F Y')); ?></span>
                                <button type="button" class="hrms-month-nav-btn" id="btnHrmsNextMonth">Next Month <i class="fa fa-chevron-right"></i></button>
                            </div>
                            <div class="hrms-toolbar-actions">
                                <div class="hrms-search hrms-search-compact">
                                    <i class="fa fa-search" aria-hidden="true"></i>
                                    <input id="hrmsSalarySearch" type="search" placeholder="Search employee, role or code..." autocomplete="off">
                                </div>
                                <button type="button" class="hrms-month-nav-btn" id="btnHrmsExportCsv" title="Download CSV for Accounting">
                                    <i class="fa fa-download"></i> Export CSV
                                </button>
                            </div>
                        </div>

                        <!-- KPI Summary Cards -->
                        <div class="hrms-kpi-strip" id="hrmsSalaryKpiStrip"></div>

                        <!-- View All Salary Accounting Table -->
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                            <h3 style="margin:0;"><i class="fa fa-list-alt text-primary"></i> View All Salary</h3>
                            <span id="hrmsSalaryCountHint" style="font-size:12px; color:#64748b; font-weight:600;"></span>
                        </div>
                        <div class="hrms-ledger-wrap">
                            <table class="hrms-ledger-table" id="hrmsAllSalaryTable">
                                <thead>
                                    <tr>
                                        <th class="hrms-ctr" style="width:42px;">#</th>
                                        <th>Name</th>
                                        <th class="hrms-num">Monthly Basic</th>
                                        <th class="hrms-ctr" id="hrmsColWorkingDay">Total <?php echo hrms_escape($initialSalarySheet['month_name'] ?? date('F')); ?> Working Day</th>
                                        <th class="hrms-ctr">Leaves</th>
                                        <th class="hrms-ctr">Half Day</th>
                                        <th class="hrms-ctr">Late Mark</th>
                                        <th class="hrms-num">Incentive</th>
                                        <th class="hrms-num">Allowance</th>
                                        <th class="hrms-num">Net Salary</th>
                                        <th class="hrms-ctr">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="hrmsAllSalaryBody"></tbody>
                                <tfoot id="hrmsAllSalaryFoot"></tfoot>
                            </table>
                        </div>
                    </section>
                </div>
                <?php endif; ?>

                <!-- TAB 2: HOLIDAY & WEEKOFF -->
                <div id="hrmsPaneHoliday" class="hrms-tab-pane <?php echo $activeTab === 'holiday' ? 'is-active' : ''; ?>" role="tabpanel">
                    <section class="hrms-card" aria-labelledby="weekoff-title">
                        <div class="hrms-section-heading"><span class="hrms-icon"><i class="fa fa-calendar" aria-hidden="true"></i></span><div><h2 id="weekoff-title">Select weekoff day</h2><p>Choose the recurring weekly off for everyone in your organisation.</p></div><span class="hrms-tag">Organisation-wide</span></div>
                        <form id="hrmsWeekoffForm">
                            <fieldset class="hrms-days" <?php echo !$canManageHrms ? 'disabled' : ''; ?>>
                                <legend class="sr-only">Weekly off day</legend>
                                <?php foreach ($days as $index => $day): ?>
                                    <label class="hrms-day"><input type="radio" name="weekoff_day" value="<?php echo $index; ?>" <?php echo $weekoffDay === $index ? 'checked' : ''; ?>><span><i class="fa fa-check-circle" aria-hidden="true"></i><?php echo $day; ?></span></label>
                                <?php endforeach; ?>
                            </fieldset>
                            <div class="hrms-form-footer"><p><i class="fa fa-info-circle" aria-hidden="true"></i> Calendars show <strong>Weekoff</strong> on the selected day, including past months. Existing attendance records are preserved.</p><?php if ($canManageHrms): ?><button class="hrms-button" type="submit">Save weekoff</button><?php endif; ?></div>
                            <div id="weekoffFeedback" class="hrms-feedback" role="status" aria-live="polite" hidden></div>
                        </form>
                    </section>

                    <section class="hrms-card" aria-labelledby="holidays-title">
                        <div class="hrms-section-heading">
                            <span class="hrms-icon" style="background: #eff6ff; color: #1d4ed8;"><i class="fa fa-star" aria-hidden="true"></i></span>
                            <div>
                                <h2 id="holidays-title">Organisation Paid Holidays</h2>
                                <p>Declared holidays count as paid working days in monthly salary calculation.</p>
                            </div>
                            <span class="hrms-tag">Paid Holidays</span>
                        </div>
                        <?php if ($canManageHrms): ?>
                        <form id="hrmsHolidayForm" class="hrms-holiday-form">
                            <div>
                                <label for="hrmsHolidayDate">Holiday Date</label>
                                <input type="date" class="form-control" id="hrmsHolidayDate" name="holiday_date" required>
                            </div>
                            <div>
                                <label for="hrmsHolidayName">Holiday Name / Occasion</label>
                                <input type="text" class="form-control" id="hrmsHolidayName" name="holiday_name" placeholder="e.g. Republic Day, Diwali, Christmas" maxlength="150" required>
                            </div>
                            <button type="submit" class="hrms-button" id="btnAddHoliday"><i class="fa fa-plus"></i> Add Holiday</button>
                        </form>
                        <div id="holidayFeedback" class="hrms-feedback" role="status" aria-live="polite" hidden style="margin-top: 0; margin-bottom: 16px;"></div>
                        <?php endif; ?>
                        <div class="hrms-ledger-wrap">
                            <table class="hrms-ledger-table" id="hrmsHolidaysTable">
                                <thead>
                                    <tr>
                                        <th class="hrms-ctr" style="width: 50px;">#</th>
                                        <th style="width: 140px;">Date</th>
                                        <th style="width: 120px;">Day</th>
                                        <th>Holiday Name</th>
                                        <th class="hrms-ctr" style="width: 120px;">Pay Status</th>
                                        <?php if ($canManageHrms): ?><th class="hrms-ctr" style="width: 90px;">Action</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="hrmsHolidaysBody"></tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <!-- TAB 3: DASHBOARD PERMISSION -->
                <div id="hrmsPanePermission" class="hrms-tab-pane <?php echo $activeTab === 'permission' ? 'is-active' : ''; ?>" role="tabpanel">
                    <section class="hrms-card" aria-labelledby="dashboard-control-title">
                        <div class="hrms-section-heading"><span class="hrms-icon"><i class="fa fa-lock" aria-hidden="true"></i></span><div><h2 id="dashboard-control-title">Dashboard view control</h2><p>Decide who can view each team member's dashboard.</p></div></div>
                        <div class="hrms-policy"><i class="fa fa-shield" aria-hidden="true"></i><div><strong>Main Admin can view all dashboards</strong><p>Everyone can view their own dashboard. Access to other dashboards must be allowed by Main Admin. View access does not add editing permissions.</p></div><span class="hrms-tag">Always enabled</span></div>
                        <?php if ($canManageHrms): ?>
                        <form id="hrmsAccessForm">
                            <div class="hrms-access-layout">
                                <div class="hrms-viewer-panel"><h3>Allow dashboard access</h3><p>Choose who should receive access, then select the dashboards they can view.</p><label for="hrmsViewer">Team member receiving access</label><select id="hrmsViewer" class="form-control"><option value="">Select a team member</option><?php foreach ($hrmsUsers as $member): ?><option value="<?php echo (int)$member['user_id']; ?>" data-main-admin="<?php echo hrms_is_main_admin($member['role']) ? '1' : '0'; ?>"><?php echo hrms_escape($member['user_name'] . ' — ' . $member['role']); ?></option><?php endforeach; ?></select><div class="hrms-viewer-note" id="hrmsViewerNote">Select a team member to review their current access.</div></div>
                                <div class="hrms-target-panel">
                                    <div class="hrms-list-heading"><h3>Dashboards they can view</h3><span id="hrmsSelectedCount" class="hrms-tag">0 selected</span></div>
                                    <label class="sr-only" for="hrmsUserSearch">Search dashboards by name or role</label><div class="hrms-search"><i class="fa fa-search" aria-hidden="true"></i><input id="hrmsUserSearch" type="search" placeholder="Search by name or role" autocomplete="off"></div>
                                    <div class="hrms-list-actions"><button type="button" id="hrmsSelectAll" disabled>Select all</button><button type="button" id="hrmsClearAll" disabled>Clear selection</button><span>Own dashboard is always included</span></div>
                                    <div class="hrms-user-list">
                                        <?php foreach ($hrmsUsers as $member): ?>
                                        <label class="hrms-user-row" data-search="<?php echo hrms_escape(strtolower($member['user_name'] . ' ' . $member['role'])); ?>"><input type="checkbox" name="target_ids[]" value="<?php echo (int)$member['user_id']; ?>" disabled><span class="hrms-avatar" aria-hidden="true"><i class="fa fa-user-o"></i></span><span class="hrms-user-text"><strong><?php echo hrms_escape($member['user_name']); ?></strong><small><?php echo hrms_escape($member['role']); ?></small></span><span class="hrms-user-state"></span></label>
                                        <?php endforeach; ?>
                                        <div id="hrmsNoResults" class="hrms-empty" hidden>No team members match your search.</div>
                                    </div>
                                </div>
                            </div>
                            <div class="hrms-form-footer"><button id="hrmsSaveAccess" class="hrms-button" type="submit" disabled>Save dashboard access</button></div>
                            <div id="accessFeedback" class="hrms-feedback" role="status" aria-live="polite" hidden></div>
                        </form>
                        <?php else: ?>
                            <div class="hrms-own-access"><h3>Your allowed dashboards</h3><p>Contact Main Admin to change your weekoff or dashboard access.</p><div class="hrms-dashboard-links"><?php foreach ($hrmsUsers as $member): ?><a href="myDashboard.php?view_user=user_<?php echo (int)$member['user_id']; ?>"><i class="fa fa-tachometer" aria-hidden="true"></i> <?php echo hrms_escape($member['user_name']); ?><?php echo (int)$member['user_id'] === (int)$_SESSION['id'] ? ' (You)' : ''; ?><i class="fa fa-angle-right" aria-hidden="true"></i></a><?php endforeach; ?></div></div>
                        <?php endif; ?>
                    </section>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php if ($canViewSalaryTab): ?>
<!-- Employee Salary Breakdown Modal -->
<div class="modal fade" id="hrmsPayrollDetailModal" tabindex="-1" role="dialog" aria-labelledby="hrmsPayrollDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document" style="max-width: 820px; margin-top: 40px;">
        <div class="modal-content" style="border-radius: 12px; overflow: hidden; border: 1px solid #cbd5e1;">
            <div class="modal-header" style="background: linear-gradient(135deg, #0f172a, #1d4ed8); color: #fff; padding: 14px 18px;">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: #fff; opacity: 0.9; font-size: 22px;">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="hrmsPayrollDetailTitle" style="font-weight: 700; font-size: 15px; margin: 0;">Salary Breakdown</h4>
            </div>
            <div class="modal-body" id="hrmsPayrollDetailBody" style="padding: 18px; background: #fff; max-height: 75vh; overflow-y: auto;"></div>
            <div class="modal-footer" style="padding: 10px 18px; background: #f8fafc; display: flex; justify-content: space-between; align-items: center;">
                <a id="hrmsPayrollDetailProfileLink" href="#" class="btn btn-primary btn-sm" style="font-weight: 600;">
                    <i class="fa fa-pencil"></i> Edit Salary / Incentives in Profile
                </a>
                <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!$hrmsError): ?>
<script>
window.QMS_HRMS = <?php echo json_encode([
    'csrf' => $_SESSION['hrms_csrf'],
    'grants' => (object)$grants,
    'canManageHrms' => $canManageHrms,
    'canViewSalary' => $canViewSalaryTab,
    'holidays' => $hrmsHolidays,
    'salarySheet' => $initialSalarySheet,
    'viewerId' => (int)$_SESSION['id'],
    'allowedViewerIds' => $canManageHrms ? array_map('intval', array_column($hrmsUsers, 'user_id')) : array_map('intval', array_column($hrmsUsers, 'user_id')),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="js/hrms.js?v=<?php echo filemtime(__DIR__ . '/js/hrms.js'); ?>"></script>
<?php endif; ?>
