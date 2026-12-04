/* Solo presentazione: tutti i link e i badge sono quelli autorizzati dal server. */
(function () {
    var nav = document.querySelector('.sidebar-nav');
    if (!nav || !document.body.classList.contains('has-bottom-nav')) return;
    var entries = Array.from(nav.querySelectorAll('a.sidebar-link')).map(function (link) {
        var group = link.closest('.nav-group');
        var label = link.querySelector('span:nth-child(2)');
        return { link: link, group: group ? (group.dataset.group || 'conto') : 'altro', name: label ? label.textContent.trim() : link.textContent.trim(), used: false };
    });
    if (!entries.length) { nav.replaceChildren(); nav.classList.add('customer-navigation'); return; }
    var shapes = {
        home: '<path d="m3 10 9-7 9 7v11h-7v-7h-4v7H3V10Z"/>',
        transfer: '<path d="M3 7h18m-4-4 4 4-4 4M21 17H3m4-4-4 4 4 4"/>',
        wallet: '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18m-5 5h5M7 5V3h11"/>',
        bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/>',
        up: '<path d="M12 21V3m-7 7 7-7 7 7"/>',
        down: '<path d="M12 3v18m-7-7 7 7 7-7"/>',
        card: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 10h20m-16 5h3"/>',
        building: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 21v-4h6v4M8 7h1m6 0h1M8 11h1m6 0h1"/>',
        store: '<path d="M3 10v11h18V10M2 10l2-7h16l2 7M9 21v-7h6v7M2 10a3 3 0 0 0 5 2 3 3 0 0 0 5 0 3 3 0 0 0 5 0 3 3 0 0 0 5-2"/>',
        cart: '<path d="M2 3h3l3 13h11l3-9H6"/><circle cx="9" cy="21" r="1"/><circle cx="18" cy="21" r="1"/>',
        box: '<path d="m3 7 9-5 9 5v10l-9 5-9-5V7Zm0 0 9 5 9-5M12 12v10M7 4.8 17 10"/>',
        calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18m-13 4h3m2 3h3"/>',
        qr: '<path d="M3 3h6v6H3V3Zm12 0h6v6h-6V3ZM3 15h6v6H3v-6Zm12 0h3v3h3v3h-6v-6ZM12 3v3m0 6h3m6 0v3M3 12h3m6 6v3"/>',
        link: '<path d="m10 13 4-4m-7 5-2 2a4 4 0 0 0 6 6l4-4a4 4 0 0 0 0-6m2-2 2-2a4 4 0 0 0-6-6l-4 4a4 4 0 0 0 0 6"/>',
        shield: '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        chart: '<path d="M3 3v18h18M7 16v-5m5 5V7m5 9v-8"/>',
        users: '<circle cx="9" cy="7" r="4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M15 3.13a4 4 0 0 1 0 7.75"/>',
        help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 .5c0 2-2.5 2-2.5 4M12 17v.1"/>',
        file: '<path d="M14 2H5v20h14V7l-5-5Zm0 0v6h5M8 12h8m-8 4h8"/>',
        gift: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13m0-13C3 8 7-2 12 8Zm0 0c9 0 5-10 0 0Z"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        search: '<circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/>',
        chevron: '<path d="m9 5 7 7-7 7"/>'
    };
    function icon(name) { return '<svg class="customer-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (shapes[name] || shapes.file) + '</svg>'; }
    function normalize(text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('it').trim(); }
    function path(href) { try { return new URL(href, location.href).pathname.replace(/\/$/, ''); } catch (e) { return ''; } }
    var symbols = { Home:'home', Delegato:'home', Movimenti:'transfer', Wallet:'wallet', Richieste:'bell', 'Invia KY':'up', 'Paga Codice':'qr', Rateizza:'calendar', Programmati:'clock', Compensa:'transfer', 'QR con importo':'qr', NFC:'card', Codice:'qr', 'Link pagamento':'link', 'Ricarica KY':'wallet', 'Card NFC':'card', Fido:'shield', Sottoconti:'users', Directory:'building', Shop:'store', Carrello:'cart', 'I miei ordini':'box', 'Ordini ricevuti':'box', 'Offerte della settimana':'gift', 'Il mio piano':'file', Annunci:'file', 'Invita un amico':'gift', "Segnala un'azienda":'building', Report:'chart', Assistenza:'help', 'Lavora con noi':'users', Sicurezza:'shield', Accessi:'shield', Notifiche:'bell', Beneficiari:'users', 'Cambia email':'file', 'Il mio profilo':'users', 'Profilo azienda':'building' };
    document.querySelectorAll('.sidebar a.sidebar-link').forEach(function (link) {
        var label = link.querySelector('span:nth-child(2)'), mark = link.querySelector('.nav-icon');
        if (mark) { mark.innerHTML = icon(symbols[label ? label.textContent.trim() : ''] || 'file'); mark.setAttribute('aria-hidden', 'true'); }
    });
    // Rimuoviamo solo i contenitori: riusare i nodi conserva badge ed eventi del carrello.
    nav.replaceChildren(); nav.classList.add('customer-navigation'); nav.setAttribute('aria-label', 'Navigazione conto');
    var search = document.createElement('label'); search.className = 'customer-nav-search';
    search.innerHTML = icon('search') + '<input type="search" aria-label="Cerca nel menu del conto" placeholder="Cerca nel menu…" autocomplete="off">'; nav.before(search);
    var empty = document.createElement('p'); empty.className = 'customer-nav-empty'; empty.textContent = 'Nessuna voce trovata.'; empty.hidden = true; empty.setAttribute('role', 'status'); nav.after(empty);
    var state = {};
    try { var parsed = JSON.parse(localStorage.getItem('km-customer-navigation-v2') || '{}'); if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) state = parsed; } catch (e) {}
    var panels = [], nextId = 0;
    function section(title) {
        var box = document.createElement('section'); box.className = 'customer-nav-section';
        var heading = document.createElement('h2'); heading.className = 'customer-nav-heading'; heading.textContent = title;
        var items = document.createElement('div'); items.className = 'customer-nav-items';
        box.appendChild(heading); box.appendChild(items); nav.appendChild(box); return items;
    }
    function take(test) { return entries.filter(function (e) { return !e.used && test(e); }); }
    function append(items, list) { list.forEach(function (e) { var box = document.createElement('div'); box.className = 'customer-nav-unit'; box.appendChild(e.link); items.appendChild(box); e.used = true; }); }
    function group(items, title, symbol, list, key) {
        if (!list.length) return;
        var box = document.createElement('div'); box.className = 'customer-nav-unit';
        var button = document.createElement('button'); button.className = 'sidebar-link customer-nav-trigger'; button.type = 'button';
        button.innerHTML = '<span class="nav-icon">' + icon(symbol) + '</span><span></span>' + icon('chevron'); button.querySelector('span:nth-child(2)').textContent = title;
        var children = document.createElement('div'); children.className = 'customer-nav-children'; children.id = 'customer-nav-panel-' + (++nextId);
        list.forEach(function (e) { children.appendChild(e.link); e.used = true; });
        box.appendChild(button); box.appendChild(children); items.appendChild(box);
        button.setAttribute('aria-controls', children.id);
        var panel = { box:box, button:button, children:children, key:key, open:state[key] === true };
        panel.display = function (open) { button.setAttribute('aria-expanded', String(open)); children.hidden = !open; };
        panel.display(panel.open); panels.push(panel);
        button.addEventListener('click', function () {
            if (document.documentElement.classList.contains('nav-rail') && window.matchMedia('(min-width: 769px)').matches) { toggleNavRail(false); panel.open = true; }
            else { panel.open = !panel.open; }
            panel.display(panel.open); state[key] = panel.open;
            try { localStorage.setItem('km-customer-navigation-v2', JSON.stringify(state)); } catch (e) {}
        });
    }
    append(section('Il mio conto'), take(function (e) { return e.group === 'conto'; }));
    var payments = section('Pagamenti');
    append(payments, take(function (e) { return e.name === 'Invia KY'; }));
    group(payments, 'Ricevi KY', 'down', take(function (e) { return e.group === 'incassa'; }), 'ricevi');
    group(payments, 'Altri pagamenti', 'transfer', take(function (e) { return e.group === 'paga'; }), 'pagamenti');
    append(section('Carte e conto'), take(function (e) { return e.group === 'carte'; }));
    var circuit = section('Circuito');
    append(circuit, take(function (e) { return ['Shop','Carrello','I miei ordini'].includes(e.name); }));
    group(circuit, 'Il mio negozio', 'store', take(function (e) { return ['Ordini ricevuti','Il mio piano'].includes(e.name); }), 'negozio');
    group(circuit, 'Aziende e opportunità', 'building', take(function (e) { return e.group === 'circuito'; }), 'circuito');
    var tools = section('Strumenti e assistenza');
    append(tools, take(function (e) { return ['Report','Assistenza','Lavora con noi'].includes(e.name); }));
    group(tools, 'Area agenti', 'users', take(function (e) { return e.group === 'strumenti' && /\/agenti?\/|\/mlm(?:\/|$)/.test(path(e.link.href)); }), 'agenti');
    group(tools, 'Altri strumenti', 'file', take(function (e) { return e.group === 'strumenti'; }), 'strumenti');
    var remaining = take(function () { return true; }); if (remaining.length) append(section('Altre funzioni'), remaining);
    nav.querySelectorAll('.customer-nav-section').forEach(function (s) { if (!s.querySelector('.customer-nav-unit')) s.remove(); });

    var allSidebarLinks = Array.from(document.querySelectorAll('.sidebar a.sidebar-link'));
    var exact = allSidebarLinks.filter(function (a) { return path(a.href) === path(location.href); });
    var active = exact[exact.length - 1] || allSidebarLinks.filter(function (a) { return a.classList.contains('active'); }).pop();
    allSidebarLinks.forEach(function (a) { a.classList.toggle('active', a === active); a.removeAttribute('aria-current'); });
    if (active) {
        active.setAttribute('aria-current', 'page');
        panels.forEach(function (p) { if (p.children.contains(active)) { p.open = true; p.display(true); p.box.classList.add('contains-current'); } });
    }
    search.querySelector('input').addEventListener('input', function (event) {
        var query = normalize(event.target.value);
        entries.forEach(function (e) { e.link.hidden = query !== '' && !normalize(e.link.textContent).includes(query); });
        panels.forEach(function (p) {
            var parentMatches = normalize(p.button.textContent).includes(query);
            if (query && parentMatches) p.children.querySelectorAll('a').forEach(function (a) { a.hidden = false; });
            var matches = Array.from(p.children.querySelectorAll('a')).some(function (a) { return !a.hidden; });
            p.display(query ? matches : p.open);
        });
        nav.querySelectorAll('.customer-nav-unit').forEach(function (u) { u.hidden = !Array.from(u.querySelectorAll('a')).some(function (a) { return !a.hidden; }); });
        var any = false;
        nav.querySelectorAll('.customer-nav-section').forEach(function (s) { s.hidden = !Array.from(s.querySelectorAll('.customer-nav-unit')).some(function (u) { return !u.hidden; }); if (!s.hidden) any = true; });
        empty.hidden = any;
    });
    labelNavIcons(document.documentElement.classList.contains('nav-rail'));
})();
