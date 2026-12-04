@include('partials.portal-visual-styles')
<style>
    /* Menu clienti, aziende e delegati: nessuna regola viene applicata al backoffice. */
    body.has-bottom-nav { --nav-w: 268px; }
    .has-bottom-nav .sidebar { background: #10233f; padding: 22px 14px; overflow-x: hidden; }
    .has-bottom-nav .sidebar::before, .has-bottom-nav .sidebar::after { display: none; }
    .has-bottom-nav .sidebar-inner { grid-template-columns: minmax(0, 1fr); gap: 20px; }
    .has-bottom-nav .sidebar-inner > *, .has-bottom-nav .sidebar-panel > * { min-width: 0; }
    .has-bottom-nav .brand-lockup { padding: 2px 10px 8px; border: 0; border-radius: 0; background: transparent; }
    .has-bottom-nav .brand-mark { width: 40px; height: 42px; border-radius: 11px; box-shadow: none; }
    .has-bottom-nav .brand-copy small { color: #a4b5cd; font-size: 9px; }
    .has-bottom-nav .sidebar-panel { padding: 0; background: transparent; border: 0; border-radius: 0; }
    .has-bottom-nav .sidebar-panel > .sidebar-section-label { padding: 0 10px; }
    .has-bottom-nav .sidebar-panel:has(.customer-navigation) > .sidebar-section-label,
    .has-bottom-nav .sidebar-panel:has(> .sidebar-note) { display: none; }
    .has-bottom-nav .sidebar-panel:has(.sidebar-user) { padding-top: 16px; border-top: 1px solid #2a3c56; }
    .has-bottom-nav .sidebar-user { padding: 0 10px; margin-bottom: 14px; }
    .has-bottom-nav .sidebar-user > div { min-width: 0; }
    .has-bottom-nav .sidebar-user span { overflow-wrap: anywhere; }
    .has-bottom-nav .sidebar .sidebar-link {
        min-width: 0; border-radius: 6px; box-shadow: none; position: relative; gap: 10px;
        padding: 9px 10px; font-size: 13px; font-weight: 500; color: #c5d0e2;
    }
    .has-bottom-nav .sidebar-link > span:nth-child(2) { min-width: 0; overflow-wrap: anywhere; }
    .has-bottom-nav .sidebar .sidebar-link:hover { color: #fff; background: #1b3353; }
    .has-bottom-nav .sidebar .sidebar-link.active { color: #fff; background: #244571; box-shadow: none; font-weight: 600; }
    .has-bottom-nav .sidebar .sidebar-link.active::before {
        content: ''; position: absolute; left: 0; top: 10px; bottom: 10px; width: 3px; border-radius: 2px; background: #80adff;
    }
    .has-bottom-nav .sidebar .sidebar-link .nav-icon {
        width: 20px; height: 20px; background: transparent; border-radius: 0; color: inherit;
    }
    .customer-navigation { gap: 20px; grid-template-columns: minmax(0, 1fr); }
    .customer-nav-section, .customer-nav-items { display: grid; grid-template-columns: minmax(0, 1fr); gap: 3px; min-width: 0; }
    .customer-nav-heading { margin: 0; padding: 0 10px 6px; font-size: 10px; font-weight: 600; letter-spacing: .1em; color: #9db0ca; text-transform: uppercase; }
    .customer-nav-unit { min-width: 0; }
    .has-bottom-nav .sidebar .customer-nav-trigger { display: flex; width: 100%; text-align: left; border: 0; background: transparent; cursor: pointer; }
    .has-bottom-nav .sidebar .customer-nav-trigger:hover { background: #1b3353; }
    .customer-nav-icon { width: 18px; height: 18px; display: block; flex-shrink: 0; }
    .customer-nav-trigger > .customer-nav-icon { margin-left: auto; width: 14px; height: 14px; transition: transform .16s; }
    .customer-nav-trigger[aria-expanded="true"] > .customer-nav-icon { transform: rotate(90deg); }
    .customer-nav-trigger:focus-visible, .customer-navigation a:focus-visible { outline: 2px solid #80adff; outline-offset: 2px; }
    .customer-nav-search { display: flex; align-items: center; gap: 8px; padding: 9px 10px; border-radius: 7px; color: #a8b9cf; background: #1d304b; }
    .customer-nav-search input { width: 100%; min-width: 0; padding: 0; border: 0; border-radius: 0; box-shadow: none; background: transparent; color: #fff; font: inherit; font-size: 12px; }
    .customer-nav-search input::placeholder { color: #a8b9cf; }
    .customer-nav-search input:focus { background: transparent; box-shadow: none; }
    .customer-nav-search:focus-within { outline: 2px solid #80adff; outline-offset: 2px; }
    .customer-nav-children { display: grid; gap: 2px; margin: 2px 0 5px 25px; padding: 0; }
    .has-bottom-nav .sidebar .customer-nav-children .sidebar-link { font-size: 12px; padding: 8px 10px; }
    .customer-nav-empty { margin: 0; padding: 8px 10px; color: #c5d0e2; font-size: 12px; }
    .customer-navigation [hidden], .customer-nav-empty[hidden] { display: none !important; }
    @media (min-width: 769px) {
        html.nav-rail body.has-bottom-nav { --nav-w: 68px; }
        html.nav-rail .has-bottom-nav .sidebar { padding: 20px 8px; }
        html.nav-rail .has-bottom-nav .brand-lockup { padding: 0; }
        html.nav-rail .has-bottom-nav .brand-mark { width: 38px; }
        html.nav-rail .has-bottom-nav .sidebar-panel { padding: 0; }
        html.nav-rail .customer-nav-search, html.nav-rail .customer-nav-heading,
        html.nav-rail .customer-nav-trigger > .customer-nav-icon, html.nav-rail .customer-nav-children { display: none; }
        html.nav-rail .customer-nav-unit.contains-current > .customer-nav-trigger { background: #244571; }
        html.nav-rail .customer-navigation { gap: 14px; }
        html.nav-rail .has-bottom-nav .sidebar .sidebar-link { min-height: 40px; }
    }
    @media (max-width: 768px) { .has-bottom-nav .sidebar { width: min(290px, 90vw); } }
    @media (pointer: coarse) {
        .has-bottom-nav .sidebar .sidebar-link { min-height: 44px; }
        .customer-nav-search { min-height: 44px; }
        .customer-nav-search input { font-size: 16px; }
    }
    @media (prefers-reduced-motion: reduce) { .customer-nav-trigger > .customer-nav-icon { transition: none; } }
</style>
