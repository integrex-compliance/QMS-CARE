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
});
