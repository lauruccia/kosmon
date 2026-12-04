{{-- Solo presentazione: caricato dal menu autorizzato, senza modificare il layout o i suoi permessi. --}}
<style>
    body.has-bottom-nav, body.admin-backoffice { --shadow: 0 2px 8px rgb(15 35 63 / .04); --shadow-xs: none; }
    .topbar { box-shadow: none; }
    .topbar-title { flex: 1; min-width: 0; text-align: left; }
    .topbar-title h1 { font-weight: 650; }
    .topbar .cart-bell, .topbar .notif-bell, .topbar .theme-toggle { font-size: 0; color: var(--ink-soft); }
    .topbar .cart-bell::before, .topbar .notif-bell::before, .topbar .theme-toggle::before {
        content: ''; display: block; width: 20px; height: 20px; background: currentColor;
        mask: var(--km-toolbar-icon) center / contain no-repeat;
    }
    .topbar .cart-bell { --km-toolbar-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 3h2l3 12h10l3-9H6M9 19h.01M18 19h.01'/%3E%3C/svg%3E"); }
    .topbar .notif-bell { --km-toolbar-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4'/%3E%3C/svg%3E"); }
    .topbar .theme-toggle { --km-toolbar-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20.5 13A9 9 0 0 1 11 3.5 9 9 0 1 0 20.5 13Z'/%3E%3C/svg%3E"); }
    [data-theme='dark'] .topbar .theme-toggle { --km-toolbar-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.7' stroke-linecap='round'%3E%3Ccircle cx='12' cy='12' r='4'/%3E%3Cpath d='M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1'/%3E%3C/svg%3E"); }
    .transactions-table .date-block { display: flex; align-items: baseline; gap: 4px; white-space: nowrap; }
    .transactions-table .date-block span { font-size: 12px; font-weight: 400; }
    .transactions-table { font-variant-numeric: tabular-nums; }
    .transactions-table .subtle { color: var(--ink-soft); }
    .transactions-table .chip.success { background: var(--surface-soft); color: var(--ink-soft); border-color: var(--line); }
    #pwa-install-banner { position: static !important; transform: none !important; width: fit-content; margin: 16px auto 90px; flex-wrap: wrap; box-sizing: border-box; box-shadow: none !important; }
    a:focus-visible, button:focus-visible, summary:focus-visible { outline: 2px solid #80adff; outline-offset: 3px; }
    @media (prefers-reduced-motion: reduce) { .topbar *, .movement-drawer { transition: none !important; } }
</style>
