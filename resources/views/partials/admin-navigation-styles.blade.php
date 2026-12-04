@include('partials.portal-visual-styles')
<style>
    /* Solo backoffice: il portale mantiene il proprio menu e le proprie dimensioni. */
    body.admin-backoffice { --nav-w: 268px; }
    .admin-backoffice .sidebar { background: #10233f; padding: 22px 14px; overflow-x: hidden; }
    .admin-backoffice .sidebar::before, .admin-backoffice .sidebar::after { display: none; }
    .admin-backoffice .sidebar-inner { grid-template-columns: minmax(0, 1fr); gap: 20px; }
    .admin-backoffice .sidebar-inner > *, .admin-backoffice .sidebar-panel > * { min-width: 0; }
    .admin-backoffice .brand-lockup { padding: 2px 10px 8px; border: 0; border-radius: 0; background: transparent; }
    .admin-backoffice .brand-mark { width: 40px; height: 42px; border-radius: 11px; box-shadow: none; }
    .admin-backoffice .brand-copy small { color: #a4b5cd; font-size: 9px; }
    .admin-backoffice .sidebar-panel { padding: 0; background: transparent; border: 0; border-radius: 0; }
    .admin-backoffice .sidebar-panel > .sidebar-section-label { padding: 0 10px; }
    .admin-backoffice .sidebar-panel:has(.admin-navigation) > .sidebar-section-label { display: none; }
    .admin-backoffice .sidebar-panel:has(.sidebar-user) { padding-top: 16px; border-top: 1px solid #2a3c56; }
    .admin-backoffice .sidebar-user { padding: 0 10px; margin-bottom: 14px; }
    .admin-backoffice .sidebar-user > div { min-width: 0; }
    .admin-backoffice .sidebar-user span { overflow-wrap: anywhere; }
    .admin-backoffice .sidebar-link, .admin-backoffice .sidebar-sublink {
        min-width: 0; border-radius: 6px; box-shadow: none; position: relative;
        padding: 9px 10px; font-size: 13px; font-weight: 500; color: #c5d0e2;
    }
    .admin-backoffice .sidebar-link > span:nth-child(2) { min-width: 0; overflow-wrap: anywhere; }
    .admin-backoffice .sidebar-link:hover, .admin-backoffice .sidebar-sublink:hover { color: #fff; background: #1b3353; }
    .admin-backoffice .sidebar-link.active, .admin-backoffice .sidebar-sublink.active { color: #fff; background: #244571; box-shadow: none; font-weight: 600; }
    .admin-backoffice .sidebar-link.active::before, .admin-backoffice .sidebar-sublink.active::before {
        content: ''; position: absolute; left: 0; top: 10px; bottom: 10px; width: 3px; border-radius: 2px; background: #80adff;
    }
    .admin-backoffice .sidebar-link .nav-icon, .admin-backoffice .sidebar-link.active .nav-icon {
        width: 20px; height: 20px; background: transparent; border-radius: 0; color: inherit;
    }
    .admin-navigation { gap: 20px; grid-template-columns: minmax(0, 1fr); }
    .admin-nav-section, .admin-nav-items { display: grid; grid-template-columns: minmax(0, 1fr); gap: 3px; min-width: 0; }
    .admin-nav-heading { margin: 0; padding: 0 10px 6px; font-size: 10px; font-weight: 600; letter-spacing: .1em; color: #9db0ca; text-transform: uppercase; }
    .admin-nav-unit { min-width: 0; }
    .admin-nav-row { display: flex; align-items: center; gap: 2px; min-width: 0; }
    .admin-nav-row > .sidebar-link { flex: 1; }
    .admin-backoffice .admin-nav-trigger { display: flex; width: 100%; text-align: left; border: 0; background: transparent; cursor: pointer; }
    .admin-backoffice .admin-nav-trigger:hover { background: #1b3353; }
    .admin-nav-trigger > .admin-nav-icon { margin-left: auto; width: 14px; height: 14px; transition: transform .16s; }
    .admin-nav-trigger[aria-expanded="true"] > .admin-nav-icon { transform: rotate(90deg); }
    .admin-nav-toggle { display: grid; place-items: center; width: 30px; min-height: 36px; flex-shrink: 0; padding: 0; color: #acbdd3; background: transparent; border: 0; border-radius: 6px; cursor: pointer; }
    .admin-nav-toggle:hover { background: #1b3353; color: #fff; }
    .admin-nav-toggle:focus-visible, .admin-navigation a:focus-visible, .admin-nav-search input:focus-visible { outline: 2px solid #80adff; outline-offset: 2px; }
    .admin-nav-toggle svg { transition: transform .16s; }
    .admin-nav-toggle[aria-expanded="true"] svg { transform: rotate(90deg); }
    .admin-nav-icon { width: 18px; height: 18px; display: block; flex-shrink: 0; }
    .admin-nav-search { display: flex; align-items: center; gap: 8px; padding: 9px 10px; border-radius: 7px; color: #a8b9cf; background: #1d304b; }
    .admin-nav-search input { width: 100%; min-width: 0; padding: 0; border: 0; border-radius: 0; box-shadow: none; background: transparent; color: #fff; font: inherit; font-size: 12px; }
    .admin-nav-search input::placeholder { color: #a8b9cf; }
    .admin-nav-search input:focus { background: transparent; box-shadow: none; }
    .admin-nav-search:focus-within { outline: 2px solid #80adff; outline-offset: 2px; }
    .admin-navigation .admin-nav-children { display: grid; gap: 2px; margin: 2px 0 5px 30px; padding: 0; border: 0; }
    .admin-navigation .admin-nav-children .sidebar-sublink { font-size: 12px; padding: 8px 10px; }
    .admin-navigation .subnav-icon { display: none; }
    .admin-nav-empty { margin: 0; padding: 8px 10px; color: #c5d0e2; font-size: 12px; }
    .admin-navigation [hidden], .admin-nav-search[hidden], .admin-nav-empty[hidden] { display: none !important; }
    @media (min-width: 769px) {
        html.nav-rail body.admin-backoffice { --nav-w: 68px; }
        html.nav-rail .admin-backoffice .sidebar { padding: 20px 8px; }
        html.nav-rail .admin-backoffice .brand-lockup { padding: 0; }
        html.nav-rail .admin-backoffice .brand-mark { width: 38px; }
        html.nav-rail .admin-backoffice .sidebar-panel { padding: 0; }
        html.nav-rail .admin-nav-search, html.nav-rail .admin-nav-heading, html.nav-rail .admin-nav-toggle { display: none; }
        html.nav-rail .admin-nav-trigger > .admin-nav-icon { display: none; }
        html.nav-rail .admin-nav-unit.contains-current > .admin-nav-trigger,
        html.nav-rail .admin-nav-unit.contains-current > .admin-nav-row { background: #244571; border-radius: 6px; }
        html.nav-rail .admin-navigation .admin-nav-children { display: none; }
        html.nav-rail .admin-navigation { gap: 14px; }
        html.nav-rail .admin-backoffice .sidebar-link { min-height: 40px; }
        html.nav-rail .admin-nav-row { display: block; }
    }
    @media (max-width: 768px) {
        .admin-backoffice .sidebar { width: min(290px, 90vw); }
    }
    @media (pointer: coarse) {
        .admin-backoffice .sidebar-link, .admin-backoffice .sidebar-sublink, .admin-nav-toggle { min-height: 44px; }
        .admin-nav-toggle { width: 44px; }
        .admin-nav-search { min-height: 44px; }
        .admin-nav-search input { font-size: 16px; }
    }
    @media (prefers-reduced-motion: reduce) { .admin-nav-toggle svg { transition: none; } }
</style>
