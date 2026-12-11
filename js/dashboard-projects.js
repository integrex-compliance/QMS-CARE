document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var root = document.querySelector('.my-projects');
    if (!root) return;
    var search = root.querySelector('#my-projects-search');
    if (!search) return;
    var rows = Array.prototype.slice.call(root.querySelectorAll('tr[data-project-status]'));
    var filters = Array.prototype.slice.call(root.querySelectorAll('.my-projects-filter'));
    var status = '';
    function filterProjects() {
        var term = search.value.toLowerCase().trim();
        var visible = 0;
        rows.forEach(function (row) {
            var matches = (!status || row.getAttribute('data-project-status') === status)
                && (!term || row.textContent.toLowerCase().indexOf(term) !== -1);
            row.hidden = !matches;
            if (matches) visible++;
        });
        root.querySelector('.my-projects-no-results').hidden = visible !== 0;
        root.querySelector('#my-projects-result-count').textContent = 'Showing ' + visible + ' of ' + rows.length + ' services';
    }
    filters.forEach(function (button) {
        button.addEventListener('click', function () {
            status = button.getAttribute('data-status');
            filters.forEach(function (item) {
                item.classList.toggle('active', item === button);
                item.setAttribute('aria-pressed', item === button ? 'true' : 'false');
            });
            filterProjects();
        });
    });
    search.addEventListener('input', filterProjects);

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    root.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.my-projects-visit-btn') : null;
        if (!btn) return;
        var clientName = btn.getAttribute('data-client-name') || 'Client';
        var serviceTitle = btn.getAttribute('data-service-title') || '';
        var visits = [];
        try {
            visits = JSON.parse(btn.getAttribute('data-visits') || '[]');
        } catch (err) {
            visits = [];
        }
        var titleEl = document.getElementById('projectVisitsModalTitle');
        var subEl = document.getElementById('projectVisitsSubtitle');
        var listEl = document.getElementById('projectVisitsList');
        if (titleEl) titleEl.textContent = clientName + ' — Visits (' + visits.length + ')';
        if (subEl) subEl.textContent = serviceTitle;
        if (listEl) {
            if (!visits.length) {
                listEl.innerHTML = '<div style="padding:18px;text-align:center;color:#64748b;background:#f8fafc;border-radius:8px;">No intermediate reporting visits recorded yet for this client.</div>';
            } else {
                var html = '<div class="table-responsive"><table class="table table-bordered table-condensed" style="margin:0;font-size:12px;">' +
                    '<thead><tr style="background:#f8fafc;"><th>#</th><th>Date</th><th>Time</th><th>Visited By</th><th>Location</th></tr></thead><tbody>';
                for (var i = 0; i < visits.length; i++) {
                    var v = visits[i];
                    html += '<tr>' +
                        '<td>' + (i + 1) + '</td>' +
                        '<td><strong>' + escapeHtml(v.date || '--') + '</strong></td>' +
                        '<td style="color:#1d4ed8;font-weight:700;">' + escapeHtml(v.time || '--') + '</td>' +
                        '<td>' + escapeHtml(v.visited_by || '--') + '</td>' +
                        '<td>' + escapeHtml(v.address || '--') + '</td>' +
                    '</tr>';
                }
                html += '</tbody></table></div>';
                listEl.innerHTML = html;
            }
        }
        if (window.jQuery && window.jQuery('#projectVisitsModal').modal) {
            window.jQuery('#projectVisitsModal').modal('show');
        }
    });
});
