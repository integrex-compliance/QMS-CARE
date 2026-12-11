(function ($) {
    'use strict';
    var config = window.QMS_HRMS || {};
    var grants = config.grants || {};
    var viewer = '';
    var dirty = false;
    var saving = false;
    var boxes = $('#hrmsAccessForm input[name="target_ids[]"]');
    var currentSheet = config.salarySheet || null;
    var currentHolidays = config.holidays || [];
    var allowedProfileIds = {};
    (config.allowedViewerIds || []).forEach(function (id) { allowedProfileIds[Number(id)] = true; });

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function fmtMoney(num) {
        var n = parseFloat(num || 0);
        if (isNaN(n)) n = 0;
        return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function feedback(id, message, error) {
        $(id).text(message).toggleClass('is-error', !!error).prop('hidden', false);
    }

    // --- 1. Tab Switching ---
    function activateTab(tabName) {
        var $btn = $('.hrms-tab-btn[data-tab="' + tabName + '"]');
        if (!$btn.length) return;
        $('.hrms-tab-btn').removeClass('is-active').attr('aria-selected', 'false');
        $btn.addClass('is-active').attr('aria-selected', 'true');
        $('.hrms-tab-pane').removeClass('is-active');
        var paneMap = { salary: '#hrmsPaneSalary', holiday: '#hrmsPaneHoliday', permission: '#hrmsPanePermission' };
        $(paneMap[tabName]).addClass('is-active');
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.history.replaceState(null, '', url.toString());
        }
    }

    $(document).on('click', '.hrms-tab-btn', function () {
        activateTab($(this).attr('data-tab'));
    });

    // --- 2. Dashboard Permission Control ---
    function isAdmin() { return $('#hrmsViewer option:selected').attr('data-main-admin') === '1'; }
    function updateCount() {
        $('#hrmsSelectedCount').text(boxes.filter(':checked').length + ' selected');
    }
    function renderAccess() {
        if (!$('#hrmsAccessForm').length) return;
        var admin = isAdmin();
        var allowed = grants[viewer] || [];
        boxes.each(function () {
            var own = this.value === viewer;
            this.checked = !!viewer && (admin || own || allowed.indexOf(Number(this.value)) !== -1);
            this.disabled = !viewer || admin || own || saving;
            $(this).closest('.hrms-user-row').find('.hrms-user-state').text(own ? 'Own dashboard' : (admin ? 'Always allowed' : ''));
        });
        $('#hrmsSaveAccess, #hrmsSelectAll, #hrmsClearAll').prop('disabled', !viewer || admin || saving);
        $('#hrmsViewerNote').text(!viewer ? 'Select a team member to review their current access.' : admin ? 'Main Admin has permanent access to every dashboard. This access cannot be restricted.' : 'This member can view their own dashboard and the additional dashboards selected here.');
        updateCount();
    }
    function save(data, button, feedbackId, done) {
        var label = button.text();
        button.prop('disabled', true).text('Saving…');
        $(feedbackId).prop('hidden', true);
        data.csrf_token = config.csrf;
        $.ajax({url: 'hrms_action.php', type: 'POST', dataType: 'json', data: data})
            .done(function (response) {
                if (response.success) {
                    done(response);
                    feedback(feedbackId, response.message, false);
                } else feedback(feedbackId, response.error || 'Could not save settings.', true);
            })
            .fail(function (xhr) { feedback(feedbackId, xhr.responseJSON && xhr.responseJSON.error || 'Could not save settings. Please try again.', true); })
            .always(function () {
                button.prop('disabled', false).text(label);
                if (feedbackId === '#accessFeedback') {
                    saving = false;
                    $('#hrmsViewer').prop('disabled', false);
                    boxes.each(function () { this.disabled = this.value === viewer; });
                    $('#hrmsSelectAll, #hrmsClearAll').prop('disabled', false);
                }
            });
    }

    if ($('#hrmsWeekoffForm').length) {
        $('#hrmsWeekoffForm').on('submit', function (event) {
            event.preventDefault();
            save({action: 'save_weekoff', weekoff_day: $(this).find(':checked').val()}, $(this).find('button'), '#weekoffFeedback', function () {
                if (currentSheet) loadSalarySheet(currentSheet.year, currentSheet.month);
            });
        });
    }

    if ($('#hrmsAccessForm').length) {
        $('#hrmsViewer').on('change', function () {
            if (dirty && !window.confirm('Discard unsaved dashboard access changes?')) {
                $(this).val(viewer);
                return;
            }
            viewer = this.value;
            dirty = false;
            $('#accessFeedback').prop('hidden', true);
            renderAccess();
        });
        boxes.on('change', function () { dirty = true; updateCount(); });
        $('#hrmsSelectAll, #hrmsClearAll').on('click', function () {
            boxes.filter(':enabled').prop('checked', this.id === 'hrmsSelectAll');
            dirty = true;
            updateCount();
        });
        $('#hrmsUserSearch').on('input', function () {
            var query = this.value.toLowerCase().trim();
            var visible = 0;
            $('.hrms-user-row').each(function () {
                var match = $(this).attr('data-search').indexOf(query) !== -1;
                $(this).prop('hidden', !match);
                if (match) visible++;
            });
            $('#hrmsNoResults').prop('hidden', visible > 0);
        });
        $('#hrmsAccessForm').on('submit', function (event) {
            event.preventDefault();
            if (!viewer || isAdmin() || saving) return;
            var selected = boxes.filter(':checked').map(function () { return Number(this.value); }).get();
            saving = true;
            boxes.prop('disabled', true);
            $('#hrmsViewer, #hrmsSelectAll, #hrmsClearAll').prop('disabled', true);
            save({action: 'save_access', viewer_id: viewer, target_ids: selected}, $('#hrmsSaveAccess'), '#accessFeedback', function () {
                grants[viewer] = selected;
                dirty = false;
            });
        });
        $(window).on('beforeunload', function (event) {
            if (dirty) { event.preventDefault(); event.originalEvent.returnValue = ''; return ''; }
        });
        renderAccess();
    }

    // --- 3. Holidays Management ---
    function renderHolidays(list) {
        currentHolidays = list || [];
        $('#hrmsHolidayTabCount').text(currentHolidays.length);
        var $body = $('#hrmsHolidaysBody').empty();
        var colCount = config.canManageHrms ? 6 : 5;
        if (!currentHolidays.length) {
            $body.append('<tr><td colspan="' + colCount + '" class="hrms-ctr" style="padding:20px; color:#64748b;">No paid holidays configured yet.</td></tr>');
            return;
        }
        var dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        currentHolidays.forEach(function (h, idx) {
            var parts = String(h.holiday_date || '').split('-');
            var dayLabel = '--';
            if (parts.length === 3) {
                var dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                dayLabel = dayNames[dt.getDay()] || '--';
            }
            var actionCell = config.canManageHrms
                ? '<td class="hrms-ctr"><button type="button" class="btn btn-xs btn-danger btn-delete-holiday" data-id="' + esc(h.id) + '" title="Remove holiday"><i class="fa fa-trash"></i></button></td>'
                : '';
            $body.append('<tr>' +
                '<td class="hrms-ctr">' + (idx + 1) + '</td>' +
                '<td><strong>' + esc(h.holiday_date) + '</strong></td>' +
                '<td>' + esc(dayLabel) + '</td>' +
                '<td><strong>' + esc(h.holiday_name) + '</strong></td>' +
                '<td class="hrms-ctr"><span class="hrms-pill hrms-pill-ok">Paid Holiday</span></td>' +
                actionCell +
            '</tr>');
        });
    }

    if ($('#hrmsHolidayForm').length) {
        $('#hrmsHolidayForm').on('submit', function (e) {
            e.preventDefault();
            var dt = $('#hrmsHolidayDate').val();
            var nm = $.trim($('#hrmsHolidayName').val() || '');
            save({ action: 'add_holiday', holiday_date: dt, holiday_name: nm }, $('#btnAddHoliday'), '#holidayFeedback', function (res) {
                $('#hrmsHolidayDate').val('');
                $('#hrmsHolidayName').val('');
                renderHolidays(res.holidays || []);
                if (currentSheet) loadSalarySheet(currentSheet.year, currentSheet.month);
            });
        });

        $(document).on('click', '.btn-delete-holiday', function () {
            var hid = $(this).attr('data-id');
            var $btn = $(this).prop('disabled', true);
            save({ action: 'delete_holiday', holiday_id: hid }, $btn, '#holidayFeedback', function (res) {
                renderHolidays(res.holidays || []);
                if (currentSheet) loadSalarySheet(currentSheet.year, currentSheet.month);
            });
        });
    }
    renderHolidays(currentHolidays);

    // --- 4. Accounting Salary Sheet ---
    function renderSalarySheet(sheet) {
        if (!sheet || !$('#hrmsPaneSalary').length) return;
        currentSheet = sheet;
        var t = sheet.totals || {};
        $('#hrmsSalaryMonthHeading').text(sheet.month_label);
        $('#hrmsSalaryMonthLabel').text(sheet.month_label);
        $('#hrmsColWorkingDay').text('Total ' + sheet.month_name + ' Working Day');

        var kpiHtml = '' +
            '<div class="hrms-kpi-card is-primary">' +
                '<div class="hrms-kpi-label"><i class="fa fa-inr"></i> Total Salary (' + esc(sheet.month_name) + ')</div>' +
                '<div class="hrms-kpi-value">' + fmtMoney(t.total_net_salary) + '</div>' +
                '<div class="hrms-kpi-sub">' + esc(t.employee_count || 0) + ' Active Employees</div>' +
            '</div>' +
            '<div class="hrms-kpi-card is-incentive">' +
                '<div class="hrms-kpi-label"><i class="fa fa-star"></i> Total Incentives</div>' +
                '<div class="hrms-kpi-value">' + fmtMoney(t.total_incentives) + '</div>' +
                '<div class="hrms-kpi-sub">Total Allowances: ' + fmtMoney(t.total_allowances) + '</div>' +
            '</div>' +
            '<div class="hrms-kpi-card">' +
                '<div class="hrms-kpi-label"><i class="fa fa-briefcase"></i> Total Earned Basic</div>' +
                '<div class="hrms-kpi-value">' + fmtMoney(t.total_earned_basic) + '</div>' +
                '<div class="hrms-kpi-sub">Monthly Base Pool: ' + fmtMoney(t.total_monthly_basic) + '</div>' +
            '</div>' +
            '<div class="hrms-kpi-card is-penalty">' +
                '<div class="hrms-kpi-label"><i class="fa fa-clock-o"></i> Late Mark Penalties</div>' +
                '<div class="hrms-kpi-value">- ' + fmtMoney(t.total_late_penalty) + '</div>' +
                '<div class="hrms-kpi-sub">Late Marks: ' + esc(t.total_late_marks || 0) + ' | Incomplete: ' + esc(t.total_incomplete_days || 0) + '</div>' +
            '</div>';
        $('#hrmsSalaryKpiStrip').html(kpiHtml);

        renderSalaryRows();
    }

    function renderSalaryRows() {
        if (!currentSheet) return;
        var q = $.trim($('#hrmsSalarySearch').val() || '').toLowerCase();
        var list = (currentSheet.employees || []).filter(function (emp) {
            if (!q) return true;
            var hay = (emp.user_name + ' ' + emp.role + ' ' + (emp.employee_code || '') + ' ' + (emp.designation || '')).toLowerCase();
            return hay.indexOf(q) !== -1;
        });

        var $body = $('#hrmsAllSalaryBody').empty();
        var $foot = $('#hrmsAllSalaryFoot').empty();
        $('#hrmsSalaryCountHint').text('Showing ' + list.length + ' of ' + (currentSheet.employees || []).length + ' employees');

        if (!list.length) {
            $body.append('<tr><td colspan="11" class="hrms-ctr" style="padding:24px; color:#64748b;">No employees match your search.</td></tr>');
            return;
        }

        var sumBasic = 0, sumWork = 0, sumLeaves = 0, sumHalf = 0, sumLate = 0, sumPen = 0, sumInc = 0, sumAll = 0, sumNet = 0;

        list.forEach(function (emp, idx) {
            sumBasic += emp.monthly_basic_salary || 0;
            sumWork += emp.working_days || 0;
            sumLeaves += emp.leaves_absent || 0;
            sumHalf += emp.half_days || 0;
            sumLate += emp.late_mark_count || 0;
            sumPen += emp.total_late_penalty || 0;
            sumInc += emp.total_incentives || 0;
            sumAll += emp.total_allowances || 0;
            sumNet += emp.net_payable_salary || 0;

            var canOpenProfile = config.canManageHrms || !!allowedProfileIds[Number(emp.user_id)];
            var profileHref = 'myDashboard.php?view_user=user_' + encodeURIComponent(emp.user_id) + '&tab=profile';

            var leaveBadge = emp.incomplete_days > 0
                ? ' <span class="hrms-pill hrms-pill-bad" title="Incomplete punch-out pending">' + esc(emp.incomplete_days) + ' Inc</span>'
                : '';

            var lateHtml = emp.late_mark_count > 0
                ? '<span class="hrms-pill ' + (emp.total_late_penalty > 0 ? 'hrms-pill-bad' : 'hrms-pill-warn') + '">' + esc(emp.late_mark_count) + '</span>' +
                  (emp.total_late_penalty > 0 ? '<div style="font-size:11px; color:#b91c1c; font-weight:700; margin-top:2px;">- ' + fmtMoney(emp.total_late_penalty) + '</div>' : '<div style="font-size:10.5px; color:#64748b;">Grace ₹0</div>')
                : '<span class="hrms-pill hrms-pill-muted">0</span>';

            var nameBlock = '<div class="hrms-emp-cell">' +
                '<strong>' + (canOpenProfile ? '<a href="' + profileHref + '" style="color:#1d4ed8;">' + esc(emp.user_name) + '</a>' : esc(emp.user_name)) + '</strong>' +
                '<small>' + esc(emp.role) + (emp.employee_code ? ' &middot; ' + esc(emp.employee_code) : '') + '</small>' +
            '</div>';

            $body.append('<tr>' +
                '<td class="hrms-ctr">' + (idx + 1) + '</td>' +
                '<td>' + nameBlock + '</td>' +
                '<td class="hrms-num">' + (emp.monthly_basic_salary > 0 ? fmtMoney(emp.monthly_basic_salary) : '<span style="color:#94a3b8;">Not Set</span>') + '</td>' +
                '<td class="hrms-ctr"><strong>' + esc(emp.working_days) + '</strong> <small style="color:#64748b;">/ 26</small></td>' +
                '<td class="hrms-ctr">' + esc(emp.leaves_absent) + leaveBadge + '</td>' +
                '<td class="hrms-ctr">' + esc(emp.half_days) + '</td>' +
                '<td class="hrms-ctr">' + lateHtml + '</td>' +
                '<td class="hrms-num" style="color:#1d4ed8; font-weight:600;">' + fmtMoney(emp.total_incentives) + '</td>' +
                '<td class="hrms-num" style="color:#0369a1; font-weight:600;">' + fmtMoney(emp.total_allowances) + '</td>' +
                '<td class="hrms-num" style="font-weight:800; color:#065f46;">' + fmtMoney(emp.net_payable_salary) + '</td>' +
                '<td class="hrms-ctr">' +
                    '<button type="button" class="btn btn-xs btn-default btn-hrms-salary-detail" data-uid="' + esc(emp.user_id) + '" style="font-weight:600;" title="View breakdown">' +
                        '<i class="fa fa-eye"></i> View' +
                    '</button>' +
                '</td>' +
            '</tr>');
        });

        $foot.append('<tr>' +
            '<td colspan="2" class="text-right">Grand Total (' + list.length + ' employees)</td>' +
            '<td class="hrms-num">' + fmtMoney(sumBasic) + '</td>' +
            '<td class="hrms-ctr">' + esc(Math.round(sumWork * 100) / 100) + '</td>' +
            '<td class="hrms-ctr">' + esc(Math.round(sumLeaves * 100) / 100) + '</td>' +
            '<td class="hrms-ctr">' + esc(sumHalf) + '</td>' +
            '<td class="hrms-ctr">' + esc(sumLate) + (sumPen > 0 ? ' (- ' + fmtMoney(sumPen) + ')' : '') + '</td>' +
            '<td class="hrms-num" style="color:#1d4ed8;">' + fmtMoney(sumInc) + '</td>' +
            '<td class="hrms-num" style="color:#0369a1;">' + fmtMoney(sumAll) + '</td>' +
            '<td class="hrms-num" style="color:#065f46; font-size:13.5px;">' + fmtMoney(sumNet) + '</td>' +
            '<td></td>' +
        '</tr>');
    }

    function loadSalarySheet(year, month) {
        if (!config.canViewSalary) return;
        $.ajax({
            url: 'payroll_action.php',
            type: 'GET',
            dataType: 'json',
            data: { action: 'load_all_salary', year: year, month: month },
            success: function (res) {
                if (res && res.success && res.sheet) {
                    renderSalarySheet(res.sheet);
                }
            }
        });
    }

    if (config.canViewSalary && currentSheet) {
        renderSalarySheet(currentSheet);

        $('#hrmsSalarySearch').on('input', renderSalaryRows);

        $('#btnHrmsPrevMonth').on('click', function () {
            var y = currentSheet.year;
            var m = currentSheet.month - 1;
            if (m < 1) { m = 12; y -= 1; }
            loadSalarySheet(y, m);
        });

        $('#btnHrmsNextMonth').on('click', function () {
            var y = currentSheet.year;
            var m = currentSheet.month + 1;
            if (m > 12) { m = 1; y += 1; }
            loadSalarySheet(y, m);
        });

        $(document).on('click', '.btn-hrms-salary-detail', function () {
            var uid = Number($(this).attr('data-uid'));
            var emp = (currentSheet.employees || []).filter(function (e) { return Number(e.user_id) === uid; })[0];
            if (!emp || !emp.payroll) return;
            var p = emp.payroll;
            var s = p.summary || {};
            var comp = p.components || { incentives: [], allowances: [] };
            var canOpenProfile = config.canManageHrms || !!allowedProfileIds[uid];
            var profileUrl = 'myDashboard.php?view_user=user_' + encodeURIComponent(uid) + '&tab=profile';

            $('#hrmsPayrollDetailTitle').text(emp.user_name + ' — ' + p.month_label + ' Salary Breakdown');
            if (canOpenProfile) {
                $('#hrmsPayrollDetailProfileLink').attr('href', profileUrl).show();
            } else {
                $('#hrmsPayrollDetailProfileLink').hide();
            }

            var html = '<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(145px,1fr)); gap:10px; margin-bottom:14px;">' +
                '<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px;"><div style="font-size:11px; color:#64748b; font-weight:700;">MONTHLY BASIC</div><div style="font-size:16px; font-weight:800;">' + fmtMoney(s.monthly_basic_salary) + '</div></div>' +
                '<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px;"><div style="font-size:11px; color:#64748b; font-weight:700;">EARNED BASIC (' + esc(s.payable_days) + '/26)</div><div style="font-size:16px; font-weight:800;">' + fmtMoney(s.earned_basic) + '</div></div>' +
                '<div style="background:#eff6ff; border:1px solid #93c5fd; border-radius:8px; padding:10px;"><div style="font-size:11px; color:#1e40af; font-weight:700;">INCENTIVE + ALLOW</div><div style="font-size:16px; font-weight:800; color:#1e40af;">' + fmtMoney((s.total_incentives || 0) + (s.total_allowances || 0)) + '</div></div>' +
                '<div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px;"><div style="font-size:11px; color:#b91c1c; font-weight:700;">LATE PENALTY</div><div style="font-size:16px; font-weight:800; color:#b91c1c;">- ' + fmtMoney(s.total_late_penalty) + '</div></div>' +
                '<div style="background:#ecfdf5; border:1px solid #6ee7b7; border-radius:8px; padding:10px;"><div style="font-size:11px; color:#065f46; font-weight:700;">NET PAYABLE</div><div style="font-size:16px; font-weight:800; color:#065f46;">' + fmtMoney(s.net_payable_salary) + '</div></div>' +
            '</div>';

            if ((comp.incentives || []).length || (comp.allowances || []).length) {
                html += '<div style="margin-bottom:14px; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; font-size:12.5px;">' +
                    '<strong style="display:block; margin-bottom:6px;">Incentives &amp; Allowances</strong>';
                (comp.incentives || []).forEach(function (it) {
                    html += '<div style="display:flex; justify-content:space-between; padding:3px 0;"><span>Incentive: ' + esc(it.title) + ' (' + esc(it.multi_factor) + ' × ' + fmtMoney(it.amount) + ')</span><strong>' + fmtMoney(it.total_amount) + '</strong></div>';
                });
                (comp.allowances || []).forEach(function (it) {
                    html += '<div style="display:flex; justify-content:space-between; padding:3px 0;"><span>Allowance: ' + esc(it.title) + ' (' + esc(it.multi_factor) + ' × ' + fmtMoney(it.amount) + ')</span><strong>' + fmtMoney(it.total_amount) + '</strong></div>';
                });
                html += '</div>';
            }

            html += '<table class="table table-bordered table-condensed" style="font-size:12px; margin:0;"><thead><tr style="background:#f8fafc;"><th>Date</th><th>Day</th><th>In</th><th>Out</th><th>Status</th><th class="text-center">Paid</th><th class="text-right">Basic</th><th class="text-right">Penalty</th><th>Note</th></tr></thead><tbody>';
            (p.daily_breakdown || []).forEach(function (d) {
                html += '<tr><td><strong>' + esc(d.date) + '</strong></td><td>' + esc(d.day_name) + '</td><td>' + esc(d.in_time_fmt) + '</td><td>' + esc(d.out_time_fmt) + '</td><td>' + esc(d.label) + '</td><td class="text-center">' + esc(d.paid_factor) + '</td><td class="text-right">' + fmtMoney(d.day_basic_earned) + '</td><td class="text-right" style="' + (d.imposed_penalty > 0 ? 'color:#b91c1c;font-weight:700;' : '') + '">' + (d.imposed_penalty > 0 ? '- ' + fmtMoney(d.imposed_penalty) : '₹0.00') + '</td><td>' + esc(d.rule_note) + '</td></tr>';
            });
            html += '</tbody></table>';

            $('#hrmsPayrollDetailBody').html(html);
            $('#hrmsPayrollDetailModal').modal('show');
        });

        $('#btnHrmsExportCsv').on('click', function () {
            if (!currentSheet) return;
            var csvRows = [
                ['Name', 'Role', 'Employee Code', 'Monthly Basic', 'Working Days (' + currentSheet.month_label + ')', 'Leaves/Absent', 'Half Days', 'Late Marks', 'Late Penalty', 'Earned Basic', 'Incentives', 'Allowances', 'Net Salary'].join(',')
            ];
            (currentSheet.employees || []).forEach(function (emp) {
                var row = [
                    '"' + String(emp.user_name || '').replace(/"/g, '""') + '"',
                    '"' + String(emp.role || '').replace(/"/g, '""') + '"',
                    '"' + String(emp.employee_code || '').replace(/"/g, '""') + '"',
                    emp.monthly_basic_salary,
                    emp.working_days,
                    emp.leaves_absent,
                    emp.half_days,
                    emp.late_mark_count,
                    emp.total_late_penalty,
                    emp.earned_basic,
                    emp.total_incentives,
                    emp.total_allowances,
                    emp.net_payable_salary
                ];
                csvRows.push(row.join(','));
            });
            var blob = new Blob([csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'payroll-' + currentSheet.month_ym + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });
    }
})(jQuery);
