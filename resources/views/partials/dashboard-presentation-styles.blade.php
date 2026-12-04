{{-- Presentazione caricata esclusivamente dalle due dashboard. Nessun asset da ricompilare. --}}
<style>
    .topbar { box-shadow: none; }
    .topbar-title { flex: 1; min-width: 0; text-align: left; }
    /* L'invito resta utilizzabile a fondo pagina e non copre operazioni o navigazione. */
    #pwa-install-banner {
        position: static !important; transform: none !important;
        width: fit-content; margin: 16px auto 90px; flex-wrap: wrap;
        box-sizing: border-box; box-shadow: none !important;
    }
    .dashboard-overview { min-width: 0; }
    .dashboard-overview .bank-hero {
        background: linear-gradient(115deg, #10233f, #214777);
        padding: 22px 24px; border-radius: 16px;
        display: grid; grid-template-columns: minmax(0, 1fr) auto;
        gap: 16px 24px; align-items: center;
    }
    .dashboard-overview .bank-hero__header { grid-column: 1 / -1; margin: 0; }
    .dashboard-overview .bank-hero__type,
    .dashboard-overview .bank-hero__balance-label { opacity: 1; color: #cbd9ed; letter-spacing: .06em; }
    .dashboard-overview .bank-hero__name { font-weight: 600; }
    .dashboard-overview .bank-hero__balance-center { text-align: left; padding: 0; min-width: 0; }
    .dashboard-overview .bank-hero__balance-amount {
        font-size: clamp(30px, 3.2vw, 46px); font-weight: 700;
        font-variant-numeric: tabular-nums; letter-spacing: -.035em; overflow-wrap: anywhere;
    }
    .dashboard-overview .bank-hero__balance-currency { font-size: 16px; vertical-align: baseline; }
    .dashboard-overview .bank-hero__available { opacity: 1; color: #dae5f4; line-height: 1.6; }
    .dashboard-overview .bank-hero__cta-row { grid-template-columns: repeat(2, minmax(130px, 1fr)); margin: 0; }
    .dashboard-overview .bank-hero__cta-btn { font-weight: 600; min-height: 46px; box-sizing: border-box; }
    .dashboard-overview .bank-hero__qr { grid-column: 1 / -1; text-align: left; }
    .dashboard-overview .bank-hero__qr a { color: #edf4ff; font-size: 13px; display: inline-flex; gap: 7px; align-items: center; padding: 6px 0; }
    .dashboard-overview .bank-hero__debit { grid-column: 1 / -1; margin: 0; color: #ffe4a3; font-size: 13px; line-height: 1.5; }
    .dashboard-overview .bank-kpi-grid { background: transparent; gap: 12px; margin: 18px 0; overflow: visible; }
    .dashboard-overview .bkpi { background: var(--surface); color: var(--ink); border: 1px solid var(--line); border-radius: 12px; padding: 16px; min-width: 0; }
    .dashboard-overview .bkpi.bkpi--primary { background: var(--surface); }
    .dashboard-overview .bkpi__icon { color: var(--ink-soft); opacity: 1; margin-bottom: 2px; }
    .dashboard-overview .bkpi__label { color: var(--ink-soft); opacity: 1; font-weight: 600; letter-spacing: .04em; }
    .dashboard-overview .bkpi__value { color: var(--ink); font-size: 24px; font-weight: 650; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .dashboard-overview .bkpi--debit { border-left: 3px solid #d59a32; }
    .dashboard-overview .bkpi--debit .bkpi__value { color: var(--warning); }
    .dashboard-overview .bkpi__note,
    .dashboard-overview .bkpi__currency { opacity: 1; color: var(--ink-soft); }
    .dashboard-overview .bkpi__note strong { color: var(--ink); }
    .dashboard-overview .bkpi__note a { color: var(--primary); }
    .dashboard-overview .dashboard-bank-grid { grid-template-columns: minmax(0, 1.25fr) minmax(0, .85fr); }
    .dashboard-overview .dashboard-bank-col { min-width: 0; }
    .dashboard-overview .dashboard-bank-col--activity > section:first-child > div:first-child .cta { width: auto; flex-shrink: 0; }
    .dashboard-overview .account-limits__title,
    .dashboard-overview .limit-item__label { color: var(--ink-soft); }
    .dashboard-overview .transactions-table { font-variant-numeric: tabular-nums; }
    .dashboard-overview a:focus-visible,
    .bank-admin a:focus-visible,
    .bank-admin button:focus-visible { outline: 3px solid #80adff; outline-offset: 3px; }
    .bank-admin .bank-command,
    .bank-admin .bank-panel,
    .bank-admin .bank-table-panel { box-shadow: none; }
    .bank-admin .bank-hero { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); }
    .bank-admin .bank-command { padding: 18px; }
    .bank-admin .bank-title { font-size: 22px; font-weight: 650; }
    .bank-admin .bank-label { color: var(--ink-soft); font-size: 11px; font-weight: 600; letter-spacing: .04em; }
    .bank-admin .bank-status { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; gap: 10px; padding: 14px; }
    .bank-admin .bank-value { font-size: 16px; font-weight: 600; }
    .bank-admin .bank-metric { min-height: 96px; box-shadow: none; }
    .bank-admin .bank-metric strong { font-size: clamp(20px, 1.7vw, 26px); font-weight: 650; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .bank-admin .bank-panel-title { font-size: 17px; font-weight: 650; }
    .bank-admin .bank-filter-grid { grid-template-columns: minmax(130px, 1fr) minmax(0, 1fr) minmax(0, 1fr) auto; }
    .bank-admin .bank-table-wrap { max-height: 560px; }
    .bank-admin .admin-table th { position: sticky; top: 0; z-index: 1; color: var(--ink-soft); }
    .bank-admin .admin-table th:nth-child(5),
    .bank-admin .bank-money { text-align: right; font-variant-numeric: tabular-nums; }
    .bank-admin .bank-money { font-weight: 650; }
    .bank-admin .bank-attention { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border: 1px solid var(--line); border-left: 3px solid #d59a32; border-radius: 12px; background: var(--surface); }
    .bank-admin .bank-attention p { margin: 4px 0 0; color: var(--ink-soft); font-size: 13px; }
    .bank-admin .bank-maintenance { border: 1px solid var(--line); border-radius: 12px; background: var(--surface); padding: 14px 18px; }
    .bank-admin .bank-maintenance summary { cursor: pointer; color: var(--ink-soft); font-size: 13px; }
    .bank-admin .bank-maintenance form { margin-top: 12px; }
    .dashboard-overview .bank-summary-values { display: flex; flex-wrap: wrap; gap: 12px 28px; margin-top: 14px; }
    .dashboard-overview .bank-summary-values > div { display: grid; gap: 4px; }
    .dashboard-overview .bank-summary-values span { font-size: 12px; color: #cbd9ed; }
    .dashboard-overview .bank-summary-values strong { font-size: 17px; font-weight: 600; font-variant-numeric: tabular-nums; }
    .dashboard-overview .bank-credit-details { margin-top: 14px; max-width: 580px; font-size: 12px; color: #edf4ff; }
    .dashboard-overview .bank-credit-details summary { cursor: pointer; color: #ffe4a3; }
    .dashboard-overview .bank-credit-details p { margin: 10px 0 0; line-height: 1.6; }
    .dashboard-overview .bank-credit-details a { color: #fff; text-decoration: underline; }
    .dashboard-overview .bank-credit-track { height: 5px; background: #476181; border-radius: 4px; overflow: hidden; margin-top: 10px; }
    .dashboard-overview .bank-credit-track span { display: block; height: 100%; background: #ffd889; }
    .dashboard-overview .bank-hero__cta-btn { white-space: nowrap; }
    .dashboard-overview .dashboard-structure-link { color: var(--ink-soft); font-size: 13px; padding: 10px 2px; }
    .dashboard-overview .dashboard-period-note { color: var(--ink-soft); font-size: 12px; margin-top: 8px; }
    .dashboard-overview .dashboard-statistics, .dashboard-overview .dashboard-account-details { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; min-width: 0; }
    .dashboard-overview .dashboard-statistics > summary, .dashboard-overview .dashboard-account-details > summary { cursor: pointer; padding: 16px; font-size: 14px; font-weight: 600; }
    .dashboard-overview .dashboard-statistics .card { border: 0; box-shadow: none; margin: 0; }
    .dashboard-overview .dashboard-account-details { margin: 16px 0; padding: 0 4px; }
    .dashboard-overview .dashboard-account-details .bank-kpi-grid { grid-template-columns: 1fr; margin: 0 12px 12px; }
    .dashboard-overview .dashboard-account-details .bkpi { background: var(--surface-soft); }
    .dashboard-overview .dashboard-account-details .account-limits { margin-bottom: 0; border: 0; }
    .dashboard-overview .dashboard-account-details[open] .account-limits { display: block !important; }
    .dashboard-overview .dashboard-chart-tabs { display: flex; gap: 4px; padding: 4px; margin: 0 16px; background: var(--surface-soft); border-radius: 8px; }
    .dashboard-overview .dashboard-chart-tabs button { flex: 1; min-height: 38px; border: 0; border-radius: 6px; background: transparent; color: var(--ink-soft); font: inherit; font-size: 13px; cursor: pointer; }
    .dashboard-overview .dashboard-chart-tabs button[aria-selected='true'] { background: var(--surface); color: var(--primary); box-shadow: 0 1px 3px rgb(15 35 63 / .1); }
    .dashboard-overview .bank-chart-summary { font-size: 12px; color: var(--ink-soft); margin: 0 0 12px; }
    .dashboard-overview [hidden] { display: none !important; }
    @media (max-width: 768px) {
        .dashboard-overview .dashboard-bank-col--analytics { display: grid !important; }
        .dashboard-overview .bank-summary-values { gap: 12px 20px; }
        .dashboard-overview .bank-summary-values strong { font-size: 15px; }
    }
    @media (max-width: 1180px) {
        .bank-admin .bank-hero { grid-template-columns: 1fr; }
    }
    @media (max-width: 980px) {
        .dashboard-overview .dashboard-bank-grid { grid-template-columns: 1fr; }
        .dashboard-overview .bank-hero { grid-template-columns: minmax(0, 1fr); }
        .dashboard-overview .bank-hero__cta-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 768px) {
        .dashboard-overview .bank-hero { padding: 18px 16px; gap: 14px; }
        .dashboard-overview .bank-hero__balance-amount { font-size: clamp(26px, 8vw, 38px); }
        .dashboard-overview .bank-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .dashboard-overview .bkpi { padding: 12px; }
        .dashboard-overview .bkpi__value { font-size: 20px; }
        .dashboard-overview .bkpi__label { font-size: 10px; }
        .bank-admin .bank-filter-grid { grid-template-columns: 1fr; }
        .bank-admin .bank-status-row { flex-wrap: wrap; }
    }
</style>
