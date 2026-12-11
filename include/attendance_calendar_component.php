<?php
/**
 * Attendance Calendar Component
 * Clean, interactive monthly attendance calendar for User Dashboard.
 * Includes Text-Based Monthly Summary below the calendar for Late Login, Half Day, Leaves & Working Days.
 * Clean typography without box widgets or nested card clutter.
 */

if (!isset($db) || !($db instanceof PDO)) {
    if (file_exists(__DIR__ . '/../dbConnect.php')) {
        require_once __DIR__ . '/../dbConnect.php';
    }
}

if (!isset($targetAttendanceUid)) {
    $targetAttendanceUid = (int)(isset($targetDashboardUid) ? $targetDashboardUid : (isset($userRow['user_id']) ? $userRow['user_id'] : (isset($_SESSION['id']) ? $_SESSION['id'] : 0)));
}
if (!isset($targetAttendanceName)) {
    $targetAttendanceName = isset($targetDashboardName) ? $targetDashboardName : (isset($userName) ? $userName : (isset($_SESSION['username']) ? $_SESSION['username'] : 'User'));
}
if (!isset($targetAttendanceRole)) {
    $targetAttendanceRole = isset($targetDashboardRole) ? $targetDashboardRole : (isset($userRole) ? $userRole : (isset($_SESSION['role']) ? $_SESSION['role'] : 'Staff'));
}
require_once __DIR__ . '/hrms.php';
require_once __DIR__ . '/../api/v1/helpers/incomplete_attendance.php';
$attendanceWeekoffDay = hrms_weekoff_day($db);
$attendanceDayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$canResolveIncompleteWeb = canResolveIncompleteAttendance($_SESSION['role'] ?? '');
?>

<!-- Clean White Theme - Attendance Calendar Styles -->
<style>
.attendance-app-wrapper {
    background: #ffffff;
    color: #1e293b;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    border: 1px solid #e2e8f0;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    margin-bottom: 24px;
    user-select: none;
}

/* 1. Header Bar */
.att-header-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 18px;
    border-bottom: 1px solid #e2e8f0;
    margin-bottom: 16px;
}

.att-title-group h3 {
    margin: 0;
    font-size: 21px;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 10px;
    letter-spacing: -0.3px;
}

.att-title-group .att-subtitle {
    margin: 6px 0 0 0;
    font-size: 13px;
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.att-user-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #f1f5f9;
    color: #334155;
    border: 1px solid #cbd5e1;
    padding: 2px 9px;
    border-radius: 9999px;
    font-size: 12px;
    font-weight: 600;
}

/* Navigation Controls */
.att-nav-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.att-nav-btn {
    background: #ffffff;
    border: 1.5px solid #cbd5e1;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
    padding: 7px 14px;
    border-radius: 8px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.15s ease;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}

.att-nav-btn:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
}

.att-nav-btn.btn-today {
    background: #eff6ff;
    border-color: #93c5fd;
    color: #1d4ed8;
}

.att-nav-btn.btn-today:hover {
    background: #dbeafe;
    border-color: #60a5fa;
}

.att-select {
    height: 36px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 13px;
    font-weight: 600;
    padding: 4px 10px;
    cursor: pointer;
    outline: none;
    transition: border-color 0.15s;
}

.att-select:focus {
    border-color: #2563eb;
}

/* 2. Clean Indicators Row */
.att-legend-row {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px 16px;
    margin-bottom: 18px;
    font-size: 12.5px;
    color: #475569;
}

.att-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 500;
}

.att-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
}

.att-dot-present { background: #10b981; }
.att-dot-late { background: #d97706; }
.att-dot-halfday { background: #ea580c; }
.att-dot-leave { background: #7c3aed; }
.att-dot-incomplete { background: #e11d48; }
.att-dot-absent { background: #991b1b; }
.att-dot-weekend { background: #94a3b8; }
.att-dot-today { background: #2563eb; }

/* 3. Calendar Grid */
.att-calendar-grid-wrap {
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    overflow: hidden;
    background: #ffffff;
}

.att-weekdays-row {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    background: #f1f5f9;
    border-bottom: 1.5px solid #cbd5e1;
}

.att-weekday-cell {
    padding: 11px 8px;
    text-align: center;
    font-weight: 700;
    font-size: 12.5px;
    color: #334155;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-right: 1px solid #e2e8f0;
}

.att-weekday-cell:last-child {
    border-right: none;
}

.att-weekday-cell.is-weekoff {
    color: #dc2626;
    background: #fee2e2;
}

.att-days-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    background: #cbd5e1;
    gap: 1px;
}

.att-day-cell {
    background: #ffffff;
    min-height: 95px;
    padding: 8px 10px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
    cursor: pointer;
    transition: all 0.15s ease;
}

.att-day-cell:hover {
    background: #f8fafc;
    box-shadow: inset 0 0 0 1.5px #3b82f6;
    z-index: 2;
}

.att-day-cell.is-other-month {
    background: #f8fafc;
    color: #94a3b8;
    opacity: 0.65;
    cursor: default;
}

.att-day-cell.is-other-month:hover {
    background: #f8fafc;
    box-shadow: none;
}

.att-day-cell.is-weekend {
    background: #fdfdfd;
}

.att-day-cell.is-today {
    background: #eff6ff;
    box-shadow: inset 0 0 0 2px #2563eb;
    z-index: 3;
}

.att-day-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
}

.att-day-number {
    font-size: 14px;
    font-weight: 700;
    color: #1e293b;
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
}

.att-day-cell.is-today .att-day-number {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(37,99,235,0.3);
}

.att-day-cell.is-weekend .att-day-number {
    color: #dc2626;
}

.att-day-cell.is-other-month .att-day-number {
    color: #94a3b8;
}

.att-day-badge-tag {
    font-size: 10px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.att-tag-today {
    background: #dbeafe;
    color: #1e40af;
}

.att-tag-weekend {
    background: #fee2e2;
    color: #b91c1c;
}

/* Day status pills on calendar */
.att-day-body {
    margin-top: 6px;
    min-height: 26px;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
}

.att-pill-status {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    width: 100%;
    box-sizing: border-box;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.att-pill-empty {
    background: #f1f5f9;
    color: #64748b;
    border: 1px dashed #cbd5e1;
}

.att-pill-off {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.att-pill-present {
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #bbf7d0;
}

.att-pill-late {
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}

.att-pill-halfday {
    background: #fff7ed;
    color: #c2410c;
    border: 1px solid #fed7aa;
}

.att-pill-leave {
    background: #faf5ff;
    color: #6b21a8;
    border: 1px solid #e9d5ff;
}
.att-pill-incomplete {
    background: #fff1f2;
    color: #be123c;
    border: 1px solid #fecdd3;
}
.att-pill-absent {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}
.att-approval-subline {
    display: block;
    margin-top: 3px;
    font-size: 9.5px;
    font-weight: 600;
    color: #1d4ed8;
    text-decoration: underline;
    cursor: pointer;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.att-incomplete-subline {
    display: block;
    margin-top: 2px;
    font-size: 9px;
    font-weight: 500;
    color: #be123c;
    line-height: 1.15;
}

/* 4. Text-Based Attendance Summary (Refined, Highly Readable & Elegant) */
.att-text-summary-section {
    margin-top: 26px;
    padding-top: 20px;
    border-top: 2px solid #f1f5f9;
}

.att-summary-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 16px;
}

.att-summary-title-text {
    margin: 0;
    font-size: 16.5px;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
    letter-spacing: -0.2px;
}

.att-summary-subtext {
    font-size: 12.5px;
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 6px;
}

.att-summary-content {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.att-summary-item-line {
    display: flex;
    align-items: center;
    padding: 11px 16px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #cbd5e1;
    border-radius: 8px;
    font-size: 13.5px;
    line-height: 1.5;
    gap: 16px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02);
    transition: all 0.15s ease;
}

.att-summary-item-line:hover {
    background: #fbfcfe;
    border-color: #cbd5e1;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}

.att-summary-item-line.line-late {
    border-left-color: #d97706;
}
.att-summary-item-line.line-halfday {
    border-left-color: #ea580c;
}
.att-summary-item-line.line-leave {
    border-left-color: #7c3aed;
}
.att-summary-item-line.line-incomplete {
    border-left-color: #e11d48;
}
.att-summary-item-line.line-absent {
    border-left-color: #991b1b;
}
.att-summary-item-line.line-present {
    border-left-color: #10b981;
}
.att-summary-item-line.line-working {
    border-left-color: #2563eb;
    background: #fafafa;
}

.att-line-head {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-width: 175px;
    flex-shrink: 0;
}

.att-row-icon-wrap {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}
.icon-late { background: #fef3c7; color: #b45309; }
.icon-halfday { background: #ffedd5; color: #c2410c; }
.icon-leave { background: #f3e8ff; color: #7c3aed; }
.icon-incomplete { background: #ffe4e6; color: #be123c; }
.icon-absent { background: #fee2e2; color: #991b1b; }
.icon-present { background: #dcfce7; color: #15803d; }
.icon-working { background: #eff6ff; color: #2563eb; }

.att-line-label {
    color: #0f172a;
    font-weight: 700;
    font-size: 13.5px;
}

.att-count-badge {
    font-size: 12px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 12px;
    display: inline-block;
    line-height: 1.4;
}
.badge-late { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
.badge-halfday { background: #ffedd5; color: #9a3412; border: 1px solid #fed7aa; }
.badge-leave { background: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff; }
.badge-incomplete { background: #ffe4e6; color: #be123c; border: 1px solid #fecdd3; }
.badge-absent { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
.badge-present { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.badge-working { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }

.att-line-details {
    color: #334155;
    flex: 1;
    min-width: 0;
}

.att-empty-hint {
    color: #94a3b8;
    font-style: italic;
    font-size: 13px;
}

.att-date-tag {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    margin-right: 14px;
    margin-bottom: 2px;
}

.att-date-pill {
    background: #f1f5f9;
    color: #0f172a;
    font-weight: 700;
    font-size: 12.5px;
    padding: 2px 8px;
    border-radius: 5px;
    border: 1px solid #e2e8f0;
}

.att-date-tag .tag-note {
    color: #475569;
    font-size: 13px;
}

.att-date-tag .tag-note strong {
    color: #0f172a;
}

/* 5. Responsive Styles */
@media (max-width: 768px) {
    .attendance-app-wrapper {
        padding: 16px 12px;
    }
    .att-header-bar {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    .att-nav-controls {
        width: 100%;
        justify-content: space-between;
    }
    .att-day-cell {
        min-height: 70px;
        padding: 5px 4px;
    }
    .att-day-number {
        font-size: 12px;
        width: 22px;
        height: 22px;
    }
    .att-day-badge-tag {
        display: none;
    }
    .att-pill-status {
        font-size: 9.5px;
        padding: 2px 4px;
    }
    .att-summary-item-line {
        flex-direction: column;
        gap: 4px;
        padding: 8px 10px;
    }
    .att-line-head {
        min-width: auto;
    }
}
</style>

<div class="attendance-app-wrapper">

    <!-- 1. Header Bar with Title and Month/Year Navigators -->
    <div class="att-header-bar">
        <div class="att-title-group">
            <h3>
                <i class="fa fa-calendar-check-o" style="color: #6366f1;"></i>
                <span id="attMonthYearDisplay"><?php echo date('F Y'); ?></span>
            </h3>
            <p class="att-subtitle">
                <span>Attendance of <strong><?php echo htmlspecialchars($targetAttendanceName); ?></strong></span>
            </p>
        </div>

        <div class="att-nav-controls">
            <button type="button" class="att-nav-btn" id="attBtnPrev" title="Previous Month">
                <i class="fa fa-chevron-left"></i> Prev
            </button>
            <button type="button" class="att-nav-btn btn-today" id="attBtnToday" title="Jump to Current Month">
                <i class="fa fa-crosshairs"></i> Today
            </button>
            <button type="button" class="att-nav-btn" id="attBtnNext" title="Next Month">
                Next <i class="fa fa-chevron-right"></i>
            </button>

            <!-- Jump to Month & Year Dropdowns -->
            <select id="attSelectMonth" class="att-select" title="Jump to Month">
                <option value="0">January</option>
                <option value="1">February</option>
                <option value="2">March</option>
                <option value="3">April</option>
                <option value="4">May</option>
                <option value="5">June</option>
                <option value="6">July</option>
                <option value="7">August</option>
                <option value="8">September</option>
                <option value="9">October</option>
                <option value="10">November</option>
                <option value="11">December</option>
            </select>

            <select id="attSelectYear" class="att-select" title="Jump to Year">
                <?php
                $curY = (int)date('Y');
                for ($y = $curY - 3; $y <= $curY + 3; $y++): ?>
                    <option value="<?php echo $y; ?>"><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
        </div>
    </div>

    <!-- 2. Clean Indicators Row -->
    <div class="att-legend-row">
        <div class="att-legend-item">
            <span class="att-dot att-dot-present"></span> Present
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-late"></span> Late Login
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-halfday"></span> Half Day
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-leave"></span> Leave
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-incomplete"></span> Incomplete Day
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-absent"></span> Absent
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-weekend"></span> Weekoff (<?php echo $attendanceDayNames[$attendanceWeekoffDay]; ?>)
        </div>
        <div class="att-legend-item">
            <span class="att-dot att-dot-today"></span> Today
        </div>
    </div>

    <!-- 3. Calendar Main Grid -->
    <div class="att-calendar-grid-wrap">
        <!-- Weekday Headers (Sun to Sat) -->
        <div class="att-weekdays-row">
            <?php foreach ($attendanceDayNames as $dayIndex => $dayName): ?>
                <div class="att-weekday-cell <?php echo $dayIndex === $attendanceWeekoffDay ? 'is-weekoff' : ''; ?>"><?php echo substr($dayName, 0, 3); ?></div>
            <?php endforeach; ?>
        </div>

        <!-- Dynamic Days Grid (Rendered by JS) -->
        <div class="att-days-grid" id="attDaysGrid">
            <!-- Populated via JavaScript -->
        </div>
    </div>

    <!-- 4. Monthly Attendance Summary (Text-based, Clean, Eye-catching) -->
    <div class="att-text-summary-section">
        <div class="att-summary-header-row">
            <h4 class="att-summary-title-text">
                <i class="fa fa-file-text-o" style="color: #2563eb;"></i>
                Monthly Attendance Summary &mdash; <span id="attSummaryMonthTitle" style="color: #2563eb;"><?php echo date('F Y'); ?></span>
            </h4>
            <span class="att-summary-subtext">
                <i class="fa fa-info-circle" style="color: #6366f1;"></i> Click any date on the calendar above to view details & marks
            </span>
        </div>

        <div class="att-summary-content">
            <!-- Late Login Line -->
            <div class="att-summary-item-line line-late">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-late"><i class="fa fa-clock-o"></i></span>
                    <span class="att-line-label">Late Login</span>
                    <span class="att-count-badge badge-late" id="sumLateCount">0</span>
                </div>
                <div class="att-line-details" id="sumLateDetails">
                    <span class="att-empty-hint">None marked</span>
                </div>
            </div>

            <!-- Half Day Line -->
            <div class="att-summary-item-line line-halfday">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-halfday"><i class="fa fa-hourglass-half"></i></span>
                    <span class="att-line-label">Half Day</span>
                    <span class="att-count-badge badge-halfday" id="sumHalfDayCount">0</span>
                </div>
                <div class="att-line-details" id="sumHalfDayDetails">
                    <span class="att-empty-hint">None marked</span>
                </div>
            </div>

            <!-- Leave Line -->
            <div class="att-summary-item-line line-leave">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-leave"><i class="fa fa-calendar-minus-o"></i></span>
                    <span class="att-line-label">Leave</span>
                    <span class="att-count-badge badge-leave" id="sumLeaveCount">0</span>
                </div>
                <div class="att-line-details" id="sumLeaveDetails">
                    <span class="att-empty-hint">None marked</span>
                </div>
            </div>

            <!-- Incomplete Day Line -->
            <div class="att-summary-item-line line-incomplete">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-incomplete"><i class="fa fa-exclamation-triangle"></i></span>
                    <span class="att-line-label">Incomplete Day</span>
                    <span class="att-count-badge badge-incomplete" id="sumIncompleteCount">0</span>
                </div>
                <div class="att-line-details" id="sumIncompleteDetails">
                    <span class="att-empty-hint">None marked</span>
                </div>
            </div>

            <!-- Absent Line -->
            <div class="att-summary-item-line line-absent">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-absent"><i class="fa fa-times-circle"></i></span>
                    <span class="att-line-label">Absent</span>
                    <span class="att-count-badge badge-absent" id="sumAbsentCount">0</span>
                </div>
                <div class="att-line-details" id="sumAbsentDetails">
                    <span class="att-empty-hint">None marked</span>
                </div>
            </div>

            <!-- Present Line -->
            <div class="att-summary-item-line line-present">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-present"><i class="fa fa-check-circle"></i></span>
                    <span class="att-line-label">Present</span>
                    <span class="att-count-badge badge-present" id="sumPresentCount">0 Days</span>
                </div>
                <div class="att-line-details" id="sumPresentDetails">
                    <span class="att-empty-hint">0 Days recorded</span>
                </div>
            </div>

            <!-- Total Working Days Line -->
            <div class="att-summary-item-line line-working">
                <div class="att-line-head">
                    <span class="att-row-icon-wrap icon-working"><i class="fa fa-briefcase"></i></span>
                    <span class="att-line-label">Working Days</span>
                    <span class="att-count-badge badge-working" id="sumWorkingDays">27</span>
                </div>
                <div class="att-line-details">
                    <span style="font-size: 13px; color: #475569;">
                        Weekoff days: <strong style="color: #0f172a;" id="sumWeekoffCount">0</strong> days &bull; Total Month Days: <strong style="color: #0f172a;" id="sumTotalMonthDays">31</strong> days
                    </span>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- 5. Day Details & Interactive Marking Modal -->
<div class="modal fade" id="attDayDetailModal" tabindex="-1" role="dialog" aria-labelledby="attDayDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document" style="max-width: 480px; margin-top: 60px;">
        <div class="modal-content" style="border-radius: 12px; overflow: hidden; border: 1px solid #cbd5e1; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header" style="background: linear-gradient(135deg, #0d4d8b 0%, #2563eb 100%); color: #ffffff; padding: 16px 20px;">
                <h5 class="modal-title" id="attDayDetailModalLabel" style="font-weight: 700; font-size: 16px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fa fa-calendar-check-o"></i> Attendance Details
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: #ffffff; opacity: 0.85; text-shadow: none; font-size: 20px;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" style="padding: 22px 20px; background: #ffffff;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                    <div>
                        <div id="modalAttFullDate" style="font-size: 16px; font-weight: 700; color: #0f172a;">Monday, 19 October 2026</div>
                        <div id="modalAttDayType" style="font-size: 12.5px; color: #64748b; margin-top: 3px;">Standard Working Day</div>
                    </div>
                    <div id="modalAttStatusBadge">
                        <span class="att-pill-status att-pill-empty" style="font-size: 12px; padding: 4px 10px;">Not Marked</span>
                    </div>
                </div>

                <!-- Punch Log & Shift Details -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin-bottom: 0;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <div style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 600;">Punch In</div>
                            <div id="modalPunchInVal" style="font-size: 14.5px; font-weight: 700; color: #0f172a; margin-top: 2px;">--:--</div>
                            <div id="modalInAddressVal" style="font-size: 11px; color: #64748b; margin-top: 3px; display: none; word-break: break-word;"><i class="fa fa-map-marker" style="color: #ef4444;"></i> <span></span></div>
                        </div>
                        <div>
                            <div style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 600;">Punch Out</div>
                            <div id="modalPunchOutVal" style="font-size: 14.5px; font-weight: 700; color: #0f172a; margin-top: 2px;">--:--</div>
                            <div id="modalOutAddressVal" style="font-size: 11px; color: #64748b; margin-top: 3px; display: none; word-break: break-word;"><i class="fa fa-map-marker" style="color: #ef4444;"></i> <span></span></div>
                        </div>
                    </div>
                    <div id="modalWorkingHoursRow" style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed #e2e8f0; display: none; justify-content: space-between; font-size: 12px;">
                        <span style="color: #64748b;"><i class="fa fa-hourglass-end"></i> Total Working Hours:</span>
                        <strong id="modalWorkingHoursVal" style="color: #2563eb; font-weight: 700;">--</strong>
                    </div>
                    <div style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed #e2e8f0; display: flex; justify-content: space-between; font-size: 12px;">
                        <span style="color: #64748b;">Note / Shift Status:</span>
                        <strong id="modalPunchNoteVal" style="color: #0f172a;">--</strong>
                    </div>
                </div>
                <div id="modalIncompleteAlert" style="display: none; margin-top: 12px; background: #fff1f2; border: 1px solid #fecdd3; border-radius: 8px; padding: 12px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: #be123c;">
                        <i class="fa fa-exclamation-triangle"></i> Incomplete day (due to no punch out of the day)
                    </div>
                    <?php if ($canResolveIncompleteWeb): ?>
                    <div id="modalIncompleteActions" style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed #fda4af;">
                        <div style="font-size: 11.5px; font-weight: 700; color: #334155; margin-bottom: 6px;">Update status (Management / Finance):</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            <button type="button" class="btn btn-xs att-resolve-incomplete-btn" data-status="halfday" style="background: #ea580c; color: #fff; font-weight: 700; padding: 5px 10px; border-radius: 6px;">Mark Half Day</button>
                            <button type="button" class="btn btn-xs att-resolve-incomplete-btn" data-status="absent" style="background: #dc2626; color: #fff; font-weight: 700; padding: 5px 10px; border-radius: 6px;">Mark Absent</button>
                            <button type="button" class="btn btn-xs att-resolve-incomplete-btn" data-status="present" style="background: #10b981; color: #fff; font-weight: 700; padding: 5px 10px; border-radius: 6px;">Mark Present</button>
                        </div>
                        <div id="modalIncompleteActionMsg" style="margin-top: 6px; font-size: 11.5px; display: none;"></div>
                    </div>
                    <?php endif; ?>
                </div>
                <div id="modalManagementResolutionBox" style="display: none; margin-top: 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px;">
                    <div id="modalManagementResolutionText" style="font-size: 12.5px; font-weight: 700; color: #1e3a8a;"></div>
                    <div id="modalManagementApprovalSub" style="margin-top: 4px; font-size: 11px; font-weight: 600; color: #2563eb; text-decoration: underline;">with management approval</div>
                </div>
                <div id="modalIntermediateSection" style="display: none; margin-top: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-size: 12px; font-weight: 700; color: #0f172a;"><i class="fa fa-map-marker" style="color: #2563eb;"></i> Intermediate Reporting</span>
                        <span id="modalIntermediateCount" style="background: #dbeafe; color: #1d4ed8; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;">0</span>
                    </div>
                    <div id="modalIntermediateList" style="max-height: 220px; overflow-y: auto;"></div>
                </div>
            </div>
            <div class="modal-footer" style="padding: 12px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0;">
                <button type="button" class="btn btn-default" data-dismiss="modal" style="border-radius: 6px; font-size: 13px; font-weight: 600; padding: 6px 16px;">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- 6. Calendar & Summary Dynamic Logic (Future-proof Javascript) -->
<script>
(function() {
    var today = new Date();
    var currentYear = today.getFullYear();
    var currentMonth = today.getMonth(); // 0-indexed (0 = Jan, 9 = Oct)

    var viewedYear = currentYear;
    var viewedMonth = currentMonth;

    var monthNames = [
        "January", "February", "March", "April", "May", "June",
        "July", "August", "September", "October", "November", "December"
    ];

    var dayNames = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
    var weekoffDay = <?php echo (int)$attendanceWeekoffDay; ?>;

    function padZero(num) {
        return num < 10 ? '0' + num : num;
    }

    // Attendance data cache (Key: 'YYYY-MM-DD' => Object)
<?php
    $dbAttendanceMap = [];
    if (isset($db) && $db instanceof PDO && !empty($targetAttendanceUid)) {
        try {
            ensureIncompleteAttendanceColumns($db);
            $todayDateWeb = date('Y-m-d');
            $attStmt = $db->prepare("
                SELECT attendance_date, status, in_time, out_time, total_working_hours, remarks,
                       is_manual_override, override_reason, override_by_user_id, override_by_name, override_by_role, override_at,
                       punch_in_selfie_url, punch_out_selfie_url, 
                       in_latitude, in_longitude, in_address, 
                       out_latitude, out_longitude, out_address
                FROM aitf_attendance 
                WHERE user_id = :uid 
                ORDER BY attendance_date ASC
            ");
            $attStmt->execute([':uid' => $targetAttendanceUid]);
            $rawRecords = $attStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rawRecords as $r) {
                $d = $r['attendance_date'];
                $formatted = formatAttendanceCalendarRecord($r, $todayDateWeb, $targetAttendanceName);
                $dbAttendanceMap[$d] = toWebAttendanceRecord($formatted, []);
            }
            try {
                $irStmt = $db->prepare("
                    SELECT report_date, reported_at, client_name, service_name, service_type, address, latitude, longitude
                    FROM aitf_intermediate_reports
                    WHERE user_id = :uid
                    ORDER BY report_date ASC, reported_at ASC, id ASC
                ");
                $irStmt->execute([':uid' => $targetAttendanceUid]);
                while ($ir = $irStmt->fetch(PDO::FETCH_ASSOC)) {
                    $d = $ir['report_date'];
                    if (!isset($dbAttendanceMap[$d])) continue;
                    $irAddr = trim($ir['address'] ?? '');
                    if ($irAddr === '' && !empty($ir['latitude']) && !empty($ir['longitude'])) {
                        $irAddr = $ir['latitude'] . ', ' . $ir['longitude'];
                    }
                    $dbAttendanceMap[$d]['intermediateReports'][] = [
                        'time' => !empty($ir['reported_at']) ? date('h:i A', strtotime($ir['reported_at'])) : '--',
                        'clientName' => $ir['client_name'] ?? '',
                        'serviceName' => $ir['service_name'] ?? '',
                        'serviceType' => $ir['service_type'] ?? '',
                        'address' => $irAddr ?: null
                    ];
                }
            } catch (PDOException $ire) {
                if ((string)$ire->getCode() !== '42S02') {
                    error_log("Error loading intermediate reports: " . $ire->getMessage());
                }
            }
            if (function_exists('hrms_list_holidays')) {
                foreach (hrms_list_holidays($db) as $hol) {
                    $hd = (string)$hol['holiday_date'];
                    if (!isset($dbAttendanceMap[$hd])) {
                        $dbAttendanceMap[$hd] = [
                            'status' => 'holiday',
                            'label' => 'Holiday',
                            'inTime' => '--',
                            'outTime' => '--',
                            'workingHours' => null,
                            'inAddress' => null,
                            'outAddress' => null,
                            'note' => (string)$hol['holiday_name'],
                            'selfieUrl' => '',
                            'outSelfieUrl' => '',
                            'intermediateReports' => [],
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Error loading attendance map: " . $e->getMessage());
        }
    }
?>
    window.AITF_ATTENDANCE_CACHE = <?php echo json_encode($dbAttendanceMap, JSON_UNESCAPED_SLASHES); ?> || {};
    var targetAttendanceUid = <?php echo (int)$targetAttendanceUid; ?>;

    // Render Calendar Grid
    function renderCalendar(year, month) {
        var firstDayIndex = new Date(year, month, 1).getDay(); // 0 (Sun) - 6 (Sat)
        var daysInCurrentMonth = new Date(year, month + 1, 0).getDate();
        var daysInPrevMonth = new Date(year, month, 0).getDate();

        // Update header & selectors
        $('#attMonthYearDisplay').text(monthNames[month] + ' ' + year);
        $('#attSelectMonth').val(month);
        $('#attSelectYear').val(year);

        var gridHtml = '';

        // 1. Trailing days from previous month
        var prevMonthYear = month === 0 ? year - 1 : year;
        var prevMonthNum = month === 0 ? 11 : month - 1;
        for (var p = firstDayIndex - 1; p >= 0; p--) {
            var dayNum = daysInPrevMonth - p;
            var dateStr = prevMonthYear + '-' + padZero(prevMonthNum + 1) + '-' + padZero(dayNum);
            gridHtml += '<div class="att-day-cell is-other-month" data-date="' + dateStr + '">' +
                '<div class="att-day-top">' +
                    '<span class="att-day-number">' + dayNum + '</span>' +
                '</div>' +
                '<div class="att-day-body">' +
                    '<span class="att-pill-status att-pill-empty" style="opacity: 0.5;"><i class="fa fa-minus"></i></span>' +
                '</div>' +
            '</div>';
        }

        // 2. Days of current month
        for (var day = 1; day <= daysInCurrentMonth; day++) {
            var dateObj = new Date(year, month, day);
            var dayOfWeek = dateObj.getDay();
            var isWeekoff = (dayOfWeek === weekoffDay);
            var isToday = (year === today.getFullYear() && month === today.getMonth() && day === today.getDate());

            var dateStr = year + '-' + padZero(month + 1) + '-' + padZero(day);

            var cellClasses = 'att-day-cell';
            if (isWeekoff) cellClasses += ' is-weekend';
            if (isToday) cellClasses += ' is-today';

            var badgeTag = '';
            if (isToday) {
                badgeTag = '<span class="att-day-badge-tag att-tag-today">Today</span>';
            } else if (isWeekoff) {
                badgeTag = '<span class="att-day-badge-tag att-tag-weekend">Weekoff</span>';
            }

            // Attendance pill status
            var statusHtml = '';
            var record = window.AITF_ATTENDANCE_CACHE[dateStr] || null;

            if (record) {
                if (record.status === 'present') {
                    statusHtml = '<span class="att-pill-status att-pill-present"><i class="fa fa-check"></i> Present</span>';
                } else if (record.status === 'late') {
                    statusHtml = '<span class="att-pill-status att-pill-late"><i class="fa fa-clock-o"></i> Late Login</span>';
                } else if (record.status === 'halfday') {
                    statusHtml = '<span class="att-pill-status att-pill-halfday"><i class="fa fa-hourglass-half"></i> Half Day</span>';
                } else if (record.status === 'leave') {
                    statusHtml = '<span class="att-pill-status att-pill-leave"><i class="fa fa-calendar-minus-o"></i> Leave</span>';
                } else if (record.status === 'holiday') {
                    statusHtml = '<span class="att-pill-status att-pill-off"><i class="fa fa-star"></i> Holiday</span>';
                } else if (record.status === 'incomplete') {
                    statusHtml = '<span class="att-pill-status att-pill-incomplete"><i class="fa fa-exclamation-triangle"></i> Incomplete Day</span>' +
                        '<span class="att-incomplete-subline">due to no punch out</span>';
                } else if (record.status === 'absent') {
                    statusHtml = '<span class="att-pill-status att-pill-absent"><i class="fa fa-times-circle"></i> Absent</span>';
                }
                if (record.withManagementApproval) {
                    statusHtml += '<span class="att-approval-subline">with management approval</span>';
                }
            } else if (isWeekoff) {
                statusHtml = '<span class="att-pill-status att-pill-off"><i class="fa fa-coffee"></i> Weekoff</span>';
            } else {
                statusHtml = '<span class="att-pill-status att-pill-empty"><i class="fa fa-circle-o"></i> Not Marked</span>';
            }

            if (record && record.intermediateReports && record.intermediateReports.length > 0) {
                statusHtml += '<div style="margin-top:4px;"><span style="display:inline-block;background:#dbeafe;color:#1d4ed8;font-size:10px;font-weight:700;padding:1px 6px;border-radius:9999px;"><i class="fa fa-map-marker"></i> ' + record.intermediateReports.length + ' Visits</span></div>';
            }

            gridHtml += '<div class="' + cellClasses + '" data-date="' + dateStr + '" data-day="' + day + '" data-day-name="' + dayNames[dayOfWeek] + '" data-is-weekoff="' + (isWeekoff ? '1' : '0') + '">' +
                '<div class="att-day-top">' +
                    '<span class="att-day-number">' + day + '</span>' +
                    badgeTag +
                '</div>' +
                '<div class="att-day-body">' +
                    statusHtml +
                '</div>' +
            '</div>';
        }

        // 3. Leading days for next month to complete the grid
        var totalCellsSoFar = firstDayIndex + daysInCurrentMonth;
        var totalGridSlots = totalCellsSoFar > 35 ? 42 : 35;
        var remainingCells = totalGridSlots - totalCellsSoFar;
        var nextMonthYear = month === 11 ? year + 1 : year;
        var nextMonthNum = month === 11 ? 0 : month + 1;

        for (var n = 1; n <= remainingCells; n++) {
            var dateStr = nextMonthYear + '-' + padZero(nextMonthNum + 1) + '-' + padZero(n);
            gridHtml += '<div class="att-day-cell is-other-month" data-date="' + dateStr + '">' +
                '<div class="att-day-top">' +
                    '<span class="att-day-number">' + n + '</span>' +
                '</div>' +
                '<div class="att-day-body">' +
                    '<span class="att-pill-status att-pill-empty" style="opacity: 0.5;"><i class="fa fa-minus"></i></span>' +
                '</div>' +
            '</div>';
        }

        $('#attDaysGrid').html(gridHtml);

        // Update Text-Based Monthly Summary section below calendar
        updateMonthlySummary(year, month);
    }

    // Update the Text-Based Summary Section below Calendar
    function updateMonthlySummary(year, month) {
        var daysInCurrentMonth = new Date(year, month + 1, 0).getDate();
        var lateList = [];
        var halfDayList = [];
        var leaveList = [];
        var incompleteList = [];
        var absentList = [];
        var presentList = [];
        var totalWeekoffs = 0;

        for (var d = 1; d <= daysInCurrentMonth; d++) {
            var dateObj = new Date(year, month, d);
            if (dateObj.getDay() === weekoffDay) totalWeekoffs++;

            var dateStr = year + '-' + padZero(month + 1) + '-' + padZero(d);
            var rec = window.AITF_ATTENDANCE_CACHE[dateStr];
            if (rec) {
                var dayLabel = dayNames[dateObj.getDay()].substring(0, 3) + ', ' + d + ' ' + monthNames[month].substring(0, 3);
                if (rec.status === 'late') {
                    lateList.push({ dayLabel: dayLabel, inTime: rec.inTime, outTime: rec.outTime, note: rec.note || 'Late login' });
                } else if (rec.status === 'halfday') {
                    halfDayList.push({ dayLabel: dayLabel, inTime: rec.inTime, outTime: rec.outTime, note: rec.note || 'Half day shift', withApproval: !!rec.withManagementApproval });
                } else if (rec.status === 'leave') {
                    leaveList.push({ dayLabel: dayLabel, note: rec.note || 'Casual Leave' });
                } else if (rec.status === 'incomplete') {
                    incompleteList.push({ dayLabel: dayLabel, inTime: rec.inTime, note: rec.incompleteNote || 'Incomplete day (due to no punch out of the day)' });
                } else if (rec.status === 'absent') {
                    absentList.push({ dayLabel: dayLabel, inTime: rec.inTime, note: rec.note || 'Absent', withApproval: !!rec.withManagementApproval });
                } else if (rec.status === 'present') {
                    presentList.push({ dayLabel: dayLabel, inTime: rec.inTime, outTime: rec.outTime, withApproval: !!rec.withManagementApproval });
                }
            }
        }

        var workingDays = daysInCurrentMonth - totalWeekoffs;

        $('#attSummaryMonthTitle').text(monthNames[month] + ' ' + year);
        $('#sumTotalMonthDays').text(daysInCurrentMonth);
        $('#sumWorkingDays').text(workingDays);
        $('#sumWeekoffCount').text(totalWeekoffs);

        // 1. Late Login Text Line
        $('#sumLateCount').text(lateList.length);
        if (lateList.length === 0) {
            $('#sumLateDetails').html('<span class="att-empty-hint">None marked this month</span>');
        } else {
            var lateHtml = '';
            for (var i = 0; i < lateList.length; i++) {
                var item = lateList[i];
                lateHtml += '<span class="att-date-tag"><span class="att-date-pill">' + item.dayLabel + '</span><span class="tag-note">(In: <strong>' + item.inTime + '</strong> | Out: <strong>' + item.outTime + '</strong> &mdash; ' + item.note + ')</span></span>';
            }
            $('#sumLateDetails').html(lateHtml);
        }

        // 2. Half Day Text Line
        $('#sumHalfDayCount').text(halfDayList.length);
        if (halfDayList.length === 0) {
            $('#sumHalfDayDetails').html('<span class="att-empty-hint">None marked this month</span>');
        } else {
            var hdHtml = '';
            for (var i = 0; i < halfDayList.length; i++) {
                var item = halfDayList[i];
                var appBadge = item.withApproval ? ' &mdash; <span style="color:#1d4ed8;text-decoration:underline;font-size:11px;">with management approval</span>' : '';
                hdHtml += '<span class="att-date-tag"><span class="att-date-pill">' + item.dayLabel + '</span><span class="tag-note">(In: <strong>' + item.inTime + '</strong> | Out: <strong>' + item.outTime + '</strong> &mdash; ' + item.note + appBadge + ')</span></span>';
            }
            $('#sumHalfDayDetails').html(hdHtml);
        }

        // 3. Leave Text Line
        $('#sumLeaveCount').text(leaveList.length);
        if (leaveList.length === 0) {
            $('#sumLeaveDetails').html('<span class="att-empty-hint">None marked this month</span>');
        } else {
            var leaveHtml = '';
            for (var i = 0; i < leaveList.length; i++) {
                var item = leaveList[i];
                leaveHtml += '<span class="att-date-tag"><span class="att-date-pill">' + item.dayLabel + '</span><span class="tag-note">(' + item.note + ')</span></span>';
            }
            $('#sumLeaveDetails').html(leaveHtml);
        }

        // 3b. Incomplete Day Line
        $('#sumIncompleteCount').text(incompleteList.length);
        if (incompleteList.length === 0) {
            $('#sumIncompleteDetails').html('<span class="att-empty-hint">None marked this month</span>');
        } else {
            var incHtml = '';
            for (var i = 0; i < incompleteList.length; i++) {
                var item = incompleteList[i];
                incHtml += '<span class="att-date-tag"><span class="att-date-pill">' + item.dayLabel + '</span><span class="tag-note">(In: <strong>' + item.inTime + '</strong> &mdash; ' + item.note + ')</span></span>';
            }
            $('#sumIncompleteDetails').html(incHtml);
        }

        // 3c. Absent Line
        $('#sumAbsentCount').text(absentList.length);
        if (absentList.length === 0) {
            $('#sumAbsentDetails').html('<span class="att-empty-hint">None marked this month</span>');
        } else {
            var absHtml = '';
            for (var i = 0; i < absentList.length; i++) {
                var item = absentList[i];
                var appBadge = item.withApproval ? ' &mdash; <span style="color:#1d4ed8;text-decoration:underline;font-size:11px;">with management approval</span>' : '';
                absHtml += '<span class="att-date-tag"><span class="att-date-pill">' + item.dayLabel + '</span><span class="tag-note">(' + item.note + appBadge + ')</span></span>';
            }
            $('#sumAbsentDetails').html(absHtml);
        }

        // 4. Present Text Line
        $('#sumPresentCount').text(presentList.length + ' Days');
        if (presentList.length === 0) {
            $('#sumPresentDetails').html('<span class="att-empty-hint">No present records marked yet</span>');
        } else {
            var presHtml = '';
            for (var i = 0; i < presentList.length; i++) {
                presHtml += '<span class="att-date-tag"><span class="att-date-pill">' + presentList[i].dayLabel + '</span></span>';
            }
            $('#sumPresentDetails').html(presHtml);
        }
    }

    function updateModalStatusBadge(dateStr) {
        var rec = window.AITF_ATTENDANCE_CACHE[dateStr] || null;
        if (rec) {
            if (rec.status === 'present') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-present" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-check"></i> Present</span>');
            } else if (rec.status === 'late') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-late" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-clock-o"></i> Late Login</span>');
            } else if (rec.status === 'halfday') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-halfday" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-hourglass-half"></i> Half Day</span>');
            } else if (rec.status === 'leave') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-leave" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-calendar-minus-o"></i> Leave</span>');
            } else if (rec.status === 'holiday') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-off" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-star"></i> Holiday</span>');
            } else if (rec.status === 'incomplete') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-incomplete" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-exclamation-triangle"></i> Incomplete Day</span>');
            } else if (rec.status === 'absent') {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-absent" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-times-circle"></i> Absent</span>');
            }
            $('#modalPunchInVal').text(rec.inTime || '--:--');
            $('#modalPunchOutVal').text(rec.outTime || '--:--');
            $('#modalPunchNoteVal').text(rec.note || rec.label);

            if (rec.isIncomplete) {
                $('#modalIncompleteActionMsg').hide().text('');
                $('#modalIncompleteAlert').show();
            } else {
                $('#modalIncompleteAlert').hide();
            }

            if (rec.withManagementApproval && rec.resolutionMessage) {
                $('#modalManagementResolutionText').text(rec.resolutionMessage);
                var subTxt = 'with management approval';
                if (rec.resolvedByName) {
                    subTxt += ' (' + rec.resolvedByName + (rec.resolvedAt ? ' • ' + rec.resolvedAt : '') + ')';
                }
                $('#modalManagementApprovalSub').text(subTxt);
                $('#modalManagementResolutionBox').show();
            } else {
                $('#modalManagementResolutionBox').hide();
            }

            if (rec.inAddress) {
                $('#modalInAddressVal').show().find('span').text(rec.inAddress);
            } else {
                $('#modalInAddressVal').hide();
            }

            if (rec.outAddress) {
                $('#modalOutAddressVal').show().find('span').text(rec.outAddress);
            } else {
                $('#modalOutAddressVal').hide();
            }

            if (rec.workingHours) {
                $('#modalWorkingHoursRow').css('display', 'flex');
                $('#modalWorkingHoursVal').text(rec.workingHours + ' hrs');
            } else {
                $('#modalWorkingHoursRow').hide();
            }

            var reports = Array.isArray(rec.intermediateReports) ? rec.intermediateReports : [];
            if (reports.length > 0) {
                $('#modalIntermediateCount').text(reports.length);
                var irHtml = '';
                for (var rIdx = 0; rIdx < reports.length; rIdx++) {
                    var rep = reports[rIdx];
                    var safeClient = $('<div>').text(rep.clientName || '').html();
                    var svcParts = [rep.serviceName, rep.serviceType].filter(Boolean).join(' - ');
                    var safeSvc = svcParts ? $('<div>').text(svcParts).html() : '';
                    var safeTime = $('<div>').text(rep.time || '--').html();
                    var safeAddr = $('<div>').text(rep.address || '').html();
                    irHtml += '<div style="padding:8px 0;' + (rIdx > 0 ? 'border-top:1px dashed #e2e8f0;' : '') + '">' +
                        '<div style="display:flex;justify-content:space-between;align-items:center;">' +
                            '<strong style="font-size:12.5px;color:#0f172a;">' + (rIdx + 1) + '. ' + safeClient + '</strong>' +
                            '<span style="font-size:11px;font-weight:700;color:#1d4ed8;">' + safeTime + '</span>' +
                        '</div>' +
                        (safeSvc ? '<div style="font-size:11px;color:#0369a1;font-weight:600;margin-top:2px;">' + safeSvc + '</div>' : '') +
                        (safeAddr ? '<div style="font-size:11px;color:#64748b;margin-top:2px;">' + safeAddr + '</div>' : '') +
                    '</div>';
                }
                $('#modalIntermediateList').html(irHtml);
                $('#modalIntermediateSection').show();
            } else {
                $('#modalIntermediateSection').hide();
            }
        } else {
            $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-empty" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-circle-o"></i> Not Marked</span>');
            $('#modalPunchInVal').text('--:--');
            $('#modalPunchOutVal').text('--:--');
            $('#modalPunchNoteVal').text('--');
            $('#modalInAddressVal').hide();
            $('#modalOutAddressVal').hide();
            $('#modalWorkingHoursRow').hide();
            $('#modalIntermediateSection').hide();
            $('#modalIncompleteAlert').hide();
            $('#modalManagementResolutionBox').hide();
            var parts = dateStr.split('-');
            if (new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])).getDay() === weekoffDay) {
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-off"><i class="fa fa-coffee"></i> Weekoff</span>');
                $('#modalPunchNoteVal').text('Weekly Off (' + dayNames[weekoffDay] + ')');
            }
        }
    }

    // Initialize calendar on page load
    $(document).ready(function() {
        renderCalendar(viewedYear, viewedMonth);

        // Re-render when switching to attendance tab to ensure perfect sizing
        $(document).on('click', '.dash-tab-btn[data-target="#pane-attendance"]', function() {
            setTimeout(function() {
                renderCalendar(viewedYear, viewedMonth);
            }, 100);
        });

        // Previous Month
        $('#attBtnPrev').on('click', function(e) {
            e.preventDefault();
            viewedMonth--;
            if (viewedMonth < 0) {
                viewedMonth = 11;
                viewedYear--;
            }
            renderCalendar(viewedYear, viewedMonth);
        });

        // Next Month
        $('#attBtnNext').on('click', function(e) {
            e.preventDefault();
            viewedMonth++;
            if (viewedMonth > 11) {
                viewedMonth = 0;
                viewedYear++;
            }
            renderCalendar(viewedYear, viewedMonth);
        });

        // Today
        $('#attBtnToday').on('click', function(e) {
            e.preventDefault();
            viewedYear = today.getFullYear();
            viewedMonth = today.getMonth();
            renderCalendar(viewedYear, viewedMonth);
        });

        // Jump selectors
        $('#attSelectMonth').on('change', function() {
            viewedMonth = parseInt($(this).val(), 10);
            renderCalendar(viewedYear, viewedMonth);
        });

        $('#attSelectYear').on('change', function() {
            viewedYear = parseInt($(this).val(), 10);
            renderCalendar(viewedYear, viewedMonth);
        });

        // Day cell click: Open Modal
        $(document).on('click', '.att-day-cell:not(.is-other-month)', function() {
            var dateStr = $(this).data('date');
            var dayNum = $(this).data('day');
            var dayName = $(this).data('day-name');
            var isWeekoff = $(this).data('is-weekoff') === 1 || $(this).data('is-weekoff') === '1';

            if (!dateStr) return;

            $('#attDayDetailModal').data('active-date', dateStr);

            var dParts = dateStr.split('-');
            var y = parseInt(dParts[0], 10);
            var m = parseInt(dParts[1], 10) - 1;
            var d = parseInt(dParts[2], 10);

            var formattedDate = dayName + ', ' + d + ' ' + monthNames[m] + ' ' + y;
            $('#modalAttFullDate').text(formattedDate);

            updateModalStatusBadge(dateStr);
            if (isWeekoff && !window.AITF_ATTENDANCE_CACHE[dateStr]) {
                $('#modalAttDayType').text('Weekoff (' + dayName + ')');
                $('#modalAttStatusBadge').html('<span class="att-pill-status att-pill-off" style="font-size: 12px; padding: 4px 10px;"><i class="fa fa-coffee"></i> Weekoff</span>');
                $('#modalPunchInVal').text('--');
                $('#modalPunchOutVal').text('--');
                $('#modalPunchNoteVal').text('Weekly Off (' + dayName + ')');
            } else {
                $('#modalAttDayType').text(isWeekoff ? 'Attendance recorded on weekoff (' + dayName + ')' : 'Standard Working Day');
            }

            $('#attDayDetailModal').modal('show');
        });

        // Resolve incomplete day (Top Management & Finance only)
        $(document).on('click', '.att-resolve-incomplete-btn', function() {
            var $btn = $(this);
            var newStatus = $btn.data('status');
            var dateStr = $('#attDayDetailModal').data('active-date');
            if (!dateStr || !newStatus) return;

            var $btns = $('.att-resolve-incomplete-btn');
            $btns.prop('disabled', true);
            $('#modalIncompleteActionMsg').hide().text('');

            $.ajax({
                url: 'attendance_action.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'resolve_incomplete',
                    user_id: targetAttendanceUid,
                    date: dateStr,
                    status: newStatus
                },
                success: function(res) {
                    $btns.prop('disabled', false);
                    if (res && res.success && res.record) {
                        var existing = window.AITF_ATTENDANCE_CACHE[dateStr] || {};
                        res.record.intermediateReports = existing.intermediateReports || [];
                        window.AITF_ATTENDANCE_CACHE[dateStr] = res.record;
                        renderCalendar(viewedYear, viewedMonth);
                        updateModalStatusBadge(dateStr);
                    } else {
                        $('#modalIncompleteActionMsg')
                            .css('color', '#b91c1c')
                            .text((res && res.error) ? res.error : 'Could not update status.')
                            .show();
                    }
                },
                error: function(xhr) {
                    $btns.prop('disabled', false);
                    var msg = 'Could not update status.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.error) {
                        msg = xhr.responseJSON.error;
                    }
                    $('#modalIncompleteActionMsg').css('color', '#b91c1c').text(msg).show();
                }
            });
        });
    });
})();
</script>
