/* Navigazione admin: riusa esclusivamente i link autorizzati dal server. */
(function () {
    var nav = document.querySelector('.sidebar-nav');
    if (!nav || !document.body.classList.contains('admin-backoffice')) return;
    var links = Array.from(nav.querySelectorAll(':scope > .sidebar-link[data-ag]'));
    if (!links.length) return;

    var shapes = {
        dashboard: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M15 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/>',
        building: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 21v-4h6v4M8 7h1m6 0h1M8 11h1m6 0h1"/>',
        shield: '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        wallet: '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18m-5 5h5M7 5V3h11"/>',
        transfer: '<path d="M3 7h18m-4-4 4 4-4 4M21 17H3m4-4-4 4 4 4"/>',
        sliders: '<path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3M1 10h6m2 2h6m2 4h6"/>',
        card: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 10h20m-16 5h3"/>',
        network: '<rect x="8" y="2" width="8" height="6" rx="1"/><rect x="2" y="16" width="7" height="6" rx="1"/><rect x="15" y="16" width="7" height="6" rx="1"/><path d="M12 8v4H5v4m7-4h7v4"/>',
        store: '<path d="M3 10v11h18V10M2 10l2-7h16l2 7M9 21v-7h6v7M2 10a3 3 0 0 0 5 2 3 3 0 0 0 5 0 3 3 0 0 0 5 0 3 3 0 0 0 5-2"/>',
        receipt: '<path d="M4 3l2 2 3-2 3 2 3-2 3 2 2-2v18l-2-2-3 2-3-2-3 2-3-2-2 2V3Zm4 5h8m-8 4h8m-8 4h4"/>',
        message: '<path d="m3 11 18-7v16L3 13v-2Zm4 4 2 6h4l-2-4M3 10v4"/>',
        support: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="m5.6 5.6 3.6 3.6m5.6 5.6 3.6 3.6m-12.8 0 3.6-3.6m5.6-5.6 3.6-3.6"/>',
        settings: '<path d="m9 3-.8 3-3 .8L3 10l2 2-2 2 2.2 3.2 3 .8.8 3h6l.8-3 3-.8L21 14l-2-2 2-2-2.2-3.2-3-.8L15 3H9Z"/><circle cx="12" cy="12" r="3"/>',
        chart: '<path d="M3 3v18h18M7 16v-5m5 5V7m5 9v-8"/>',
        document: '<path d="M14 2H5v20h14V7l-5-5Zm0 0v6h5M8 12h8m-8 4h8"/>',
        circle: '<circle cx="12" cy="12" r="9"/><path d="M8 8v8m8-8-5 4 5 4"/>',
        search: '<circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/>',
        chevron: '<path d="m9 5 7 7-7 7"/>'
    };
    function icon(name) {
        return '<svg class="admin-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (shapes[name] || shapes.document) + '</svg>';
    }
    function path(href) {
        try { return new URL(href, location.href).pathname.replace(/\/$/, ''); } catch (e) { return ''; }
    }
    function normalize(text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('it').trim(); }
    var iconNames = { _bacheca: 'dashboard', persone: 'users', aziende: 'building', conti: 'wallet', ky: 'card', quote: 'receipt', _mlm: 'network', comm: 'message', sistema: 'settings' };
    var units = links.map(function (link) {
        var sibling = link.nextElementSibling;
        var children = sibling && sibling.classList.contains('sidebar-nav-group') ? sibling : null;
        var label = link.querySelector('span:nth-child(2)');
        var name = label ? label.textContent.trim() : link.textContent.trim();
        if (name === 'Bacheca') label.textContent = 'Panoramica';
        if (name === 'Ruoli') label.textContent = 'Ruoli e permessi';
        if (name === 'MLM Agenti') label.textContent = 'Rete agenti';
        var symbol = iconNames[link.dataset.ag];
        if (name === 'KYC da verificare' || name === 'Ruoli') symbol = 'shield';
        if (name === 'Shop') symbol = 'store';
        if (name === 'Movimenti') symbol = 'transfer';
        if (name === 'Limiti') symbol = 'sliders';
        if (name === 'Operatori') symbol = 'network';
        if (name === 'Assistenza') symbol = 'support';
        if (name === 'Analytics') symbol = 'chart';
        var mark = link.querySelector('.nav-icon');
        if (mark) { mark.innerHTML = icon(symbol); mark.setAttribute('aria-hidden', 'true'); }
        // Queste voci sono scorciatoie alla stessa pagina, non pagine autonome.
        if (children) {
            var sublinks = Array.from(children.querySelectorAll('.sidebar-sublink'));
            if (sublinks.length === 1 && path(sublinks[0].href) === path(link.href)) {
                children.remove(); children = null;
            }
        }
        var box = document.createElement('div'); box.className = 'admin-nav-unit';
        var row = document.createElement('div'); row.className = 'admin-nav-row';
        row.appendChild(link); box.appendChild(row);
        if (children) { children.classList.add('admin-nav-children'); box.appendChild(children); }
        return { link: link, box: box, row: row, children: children, name: name, key: link.dataset.ag, order: Number(link.dataset.ao || 0) };
    });
    var panels = [], nextId = 0, saved = {};
    try { saved = JSON.parse(localStorage.getItem('km-admin-navigation-v2') || '{}') || {}; } catch (e) {}
    function disclosure(button, panel, key) {
        panel.id = 'admin-nav-panel-' + (++nextId);
        button.type = 'button'; button.setAttribute('aria-controls', panel.id);
        var entry = { button: button, panel: panel, key: key, open: saved[key] === true };
        panels.push(entry);
        function display(open) { button.setAttribute('aria-expanded', String(open)); panel.hidden = !open; }
        entry.display = display; display(entry.open);
        button.addEventListener('click', function () {
            if (document.documentElement.classList.contains('nav-rail') && window.matchMedia('(min-width: 769px)').matches) {
                toggleNavRail(false); entry.open = true;
            } else { entry.open = !entry.open; }
            display(entry.open);
            saved[key] = entry.open;
            try { localStorage.setItem('km-admin-navigation-v2', JSON.stringify(saved)); } catch (e) {}
        });
    }
    units.forEach(function (unit) {
        if (!unit.children) return;
        var button = document.createElement('button'); button.className = 'admin-nav-toggle';
        button.setAttribute('aria-label', 'Apri o chiudi ' + unit.link.querySelector('span:nth-child(2)').textContent.trim());
        button.innerHTML = icon('chevron'); unit.row.appendChild(button);
        disclosure(button, unit.children, path(unit.link.href));
    });

    nav.classList.add('admin-navigation');
    nav.setAttribute('aria-label', 'Navigazione amministrazione');
    var search = document.createElement('label'); search.className = 'admin-nav-search';
    search.innerHTML = icon('search') + '<input type="search" aria-label="Cerca nel menu amministrazione" placeholder="Cerca nel menu…" autocomplete="off">';
    nav.before(search);
    var empty = document.createElement('p'); empty.className = 'admin-nav-empty';
    empty.textContent = 'Nessuna voce trovata.'; empty.hidden = true; empty.setAttribute('role', 'status');
    nav.after(empty);
    function section(title) {
        var box = document.createElement('section'); box.className = 'admin-nav-section';
        var heading = document.createElement('h2'); heading.className = 'admin-nav-heading'; heading.textContent = title;
        var items = document.createElement('div'); items.className = 'admin-nav-items';
        box.appendChild(heading); box.appendChild(items); nav.appendChild(box); return items;
    }
    function append(items, list) { list.forEach(function (u) { items.appendChild(u.box); u.used = true; }); }
    function take(test) { return units.filter(function (u) { return !u.used && test(u); }); }
    function aggregate(items, title, symbol, list, key) {
        if (!list.length) return;
        var box = document.createElement('div'); box.className = 'admin-nav-unit';
        var button = document.createElement('button'); button.className = 'sidebar-link admin-nav-trigger';
        button.innerHTML = '<span class="nav-icon">' + icon(symbol) + '</span><span></span>' + icon('chevron');
        button.querySelector('span:nth-child(2)').textContent = title;
        var children = document.createElement('div'); children.className = 'admin-nav-children';
        list.forEach(function (u) {
            u.link.classList.replace('sidebar-link', 'sidebar-sublink'); children.appendChild(u.link); u.used = true;
            if (u.children) Array.from(u.children.children).forEach(function (n) { children.appendChild(n); });
        });
        box.appendChild(button); box.appendChild(children); items.appendChild(box);
        disclosure(button, children, key);
    }
    var overview = take(function (u) { return u.key === '_bacheca'; });
    append(nav, overview);
    var identities = section('Anagrafiche');
    append(identities, take(function (u) { return u.name === 'Utenti' || u.name === 'Aziende' || u.name === 'KYC da verificare'; }));
    append(identities, take(function (u) { return u.name === 'Operatori' || u.key === '_mlm' || u.name === 'Ruoli'; }));
    var operations = section('Operazioni');
    append(operations, take(function (u) { return u.key === 'conti'; }).sort(function (a, b) { return a.order - b.order; }));
    aggregate(operations, 'Gestione KY', 'circle', take(function (u) { return u.key === 'ky' && u.order <= 3; }).sort(function (a, b) { return a.order - b.order; }), 'gestione-ky');
    aggregate(operations, 'Carte e ricariche', 'card', take(function (u) { return u.key === 'ky'; }).sort(function (a, b) { return a.order - b.order; }), 'carte');
    var commerce = section('Gestione commerciale');
    append(commerce, take(function (u) { return u.name === 'Shop' || u.name === 'Settori'; }));
    aggregate(commerce, 'Quote e compensi', 'receipt', take(function (u) { return u.key === 'quote'; }).sort(function (a, b) { return a.order - b.order; }), 'quote');
    var communication = section('Comunicazione');
    append(communication, take(function (u) { return u.key === 'comm'; }).sort(function (a, b) { return a.order - b.order; }));
    var system = section('Sistema');
    aggregate(system, 'Impostazioni e sistema', 'settings', take(function (u) { return u.key === 'sistema'; }).sort(function (a, b) { return a.order - b.order; }), 'sistema');
    var remaining = take(function () { return true; });
    if (remaining.length) append(section('Altre funzioni'), remaining);
    Array.from(nav.querySelectorAll('.admin-nav-section')).forEach(function (s) { if (!s.querySelector('.admin-nav-unit')) s.remove(); });

    // Un solo link selezionato. Il confronto URL copre anche pagine con activeNav condiviso.
    var allLinks = Array.from(nav.querySelectorAll('a.sidebar-link, a.sidebar-sublink'));
    var current = path(location.href);
    var exact = allLinks.filter(function (a) { return path(a.href) === current; });
    var active = exact[exact.length - 1] || allLinks.filter(function (a) { return a.classList.contains('active'); }).pop();
    allLinks.forEach(function (a) { a.classList.toggle('active', a === active); a.removeAttribute('aria-current'); });
    if (active) {
        active.setAttribute('aria-current', 'page');
        panels.forEach(function (p) { if (p.panel.contains(active)) { p.open = true; p.display(true); p.panel.closest('.admin-nav-unit').classList.add('contains-current'); } });
    }
    search.querySelector('input').addEventListener('input', function (event) {
        var query = normalize(event.target.value), visible = 0;
        allLinks.forEach(function (a) { a.hidden = query !== '' && !normalize(a.textContent).includes(query); });
        // Prima i pannelli interni, poi i contenitori: i risultati non restano nascosti.
        panels.forEach(function (p) {
            var parentMatches = normalize(p.button.closest('.admin-nav-unit').querySelector('.sidebar-link').textContent).includes(query);
            var matches = Array.from(p.panel.querySelectorAll('a')).some(function (a) { return !a.hidden; });
            if (query && parentMatches) p.panel.querySelectorAll('a').forEach(function (a) { a.hidden = false; });
            p.display(query ? (parentMatches || matches) : p.open);
        });
        nav.querySelectorAll('.admin-nav-unit').forEach(function (u) {
            var hasMatch = Array.from(u.querySelectorAll('a')).some(function (a) { return !a.hidden; });
            u.hidden = !hasMatch; if (hasMatch) visible++;
        });
        nav.querySelectorAll('.admin-nav-section').forEach(function (s) { s.hidden = !Array.from(s.querySelectorAll('.admin-nav-unit')).some(function (u) { return !u.hidden; }); });
        empty.hidden = visible > 0;
    });
    labelNavIcons(document.documentElement.classList.contains('nav-rail'));
})();
