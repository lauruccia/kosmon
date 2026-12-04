<script>
(function () {
    var root = document.querySelector('.dashboard-overview');
    if (!root) return;
    var key = 'km-dashboard-presentation-v3:' + root.dataset.uiScope;
    var preferences = {};
    try { preferences = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (_) {}
    function save() { try { localStorage.setItem(key, JSON.stringify(preferences)); } catch (_) {} }
    var statistics = root.querySelector('[data-ui-preference="statistics"]');
    if (statistics) {
        statistics.open = typeof preferences.statistics === 'boolean' ? preferences.statistics : !matchMedia('(max-width: 768px)').matches;
        statistics.addEventListener('toggle', function () { preferences.statistics = statistics.open; save(); window.dispatchEvent(new Event('resize')); });
    }
    var tablist = root.querySelector('.dashboard-chart-tabs');
    if (!tablist) return;
    var tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
    function select(tab, focus) {
        tabs.forEach(function (item) {
            var active = item === tab;
            item.setAttribute('aria-selected', String(active)); item.tabIndex = active ? 0 : -1;
            var panel = document.getElementById(item.getAttribute('aria-controls'));
            panel.hidden = !active; panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', item.id);
        });
        preferences.chart = tab.id; save();
        if (focus) tab.focus();
        window.dispatchEvent(new Event('resize'));
    }
    tablist.hidden = false;
    select(tabs.find(function (tab) { return tab.id === preferences.chart; }) || tabs[0], false);
    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () { select(tab, false); });
        tab.addEventListener('keydown', function (event) {
            var next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); select(tabs[next], true); }
        });
    });
})();
</script>
