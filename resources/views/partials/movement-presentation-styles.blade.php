<style>
    .movements-overview { min-width: 0; }
    .movements-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 20px 32px; border: 1px solid var(--line); background: var(--surface); padding: 18px 22px; border-radius: 14px; margin-bottom: 16px; }
    .movements-summary > div:not(.movements-summary-actions) { display: grid; gap: 5px; }
    .movements-summary span { font-size: 12px; color: var(--ink-soft); }
    .movements-summary strong { font-size: 22px; font-weight: 650; color: var(--ink); font-variant-numeric: tabular-nums; }
    .movements-summary summary { font-size: 13px; color: var(--ink-soft); cursor: pointer; }
    .movements-summary dl { font-size: 13px; margin: 10px 0 0; }
    .movements-summary dd { margin: 3px 0 10px; font-weight: 600; }
    .movements-summary p { font-size: 12px; color: var(--ink-soft); max-width: 300px; }
    .movements-summary-actions { display: flex; gap: 8px; margin-left: auto; }
    .movements-overview .light-card { box-shadow: none; }
    .movements-overview .mv-act { color: var(--ink-soft); background: var(--surface); min-height: 36px; }
    .movements-overview .mv-head__actions { gap: 8px; }
    .movements-overview .mv-head__actions .cta { width: auto !important; }
    .mv-export-menu { position: relative; }
    .mv-export-menu summary { cursor: pointer; list-style: none; }
    .mv-export-menu summary::after { content: '⌄'; margin-left: 6px; }
    .mv-export-options { position: absolute; right: 0; top: calc(100% + 6px); z-index: 4; width: 220px; display: grid; gap: 4px; background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: 8px; box-shadow: var(--shadow); }
    .movements-overview .mv-export-options .mv-act { justify-content: flex-start; border: 0; font-weight: 500; }
    .movements-overview #filters-form > .mv-filter-primary { display: grid !important; grid-template-columns: minmax(0, 1fr) minmax(180px, 230px); gap: 12px !important; }
    .movements-overview .mv-filter-primary > .mv-f { width: auto; min-width: 0; max-width: none; }
    .mv-advanced { grid-column: 1 / -1; padding: 10px 0; border-top: 1px solid var(--line); }
    .mv-advanced summary { cursor: pointer; font-size: 13px; color: var(--ink-soft); padding: 3px 0; }
    .mv-filter-secondary { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; padding-top: 12px; }
    .movements-overview .mv-filter-secondary > .mv-f { min-width: 0 !important; max-width: none !important; width: auto !important; }
    .movements-overview #filters-form label { color: var(--ink-soft) !important; font-weight: 500 !important; text-transform: none !important; letter-spacing: 0 !important; }
    .movements-overview #filters-form input, .movements-overview #filters-form select { min-height: 40px; }
    .movements-overview #filters-form input:focus-visible, .movements-overview #filters-form select:focus-visible { outline: 2px solid #80adff !important; outline-offset: 2px; }
    .movements-overview .transactions-table th { color: var(--ink-soft); font-weight: 600; }
    .movements-overview .transactions-table td { vertical-align: middle; }
    .movements-overview .transactions-table .chip.success { background: var(--surface-soft); color: var(--ink-soft); border-color: var(--line); }
    .movement-drawer { position: fixed; inset: 0 0 0 auto; margin: 0; box-sizing: border-box; width: min(460px, 100vw); max-width: 100vw; height: 100dvh; max-height: 100dvh; padding: 24px; border: 0; border-left: 1px solid var(--line); background: var(--surface); color: var(--ink); overflow-y: auto; }
    .movement-drawer::backdrop { background: rgb(10 25 45 / .35); }
    .movement-drawer-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .movement-drawer-head h2 { font-size: 18px; margin: 0; }
    .movement-drawer .cta { width: auto; }
    .movement-drawer-name { font-size: 18px; margin: 30px 0 6px; font-weight: 600; }
    .movement-drawer-amount { font-size: 30px; font-weight: 650; margin: 0 0 24px; font-variant-numeric: tabular-nums; }
    .movement-drawer dl > div { padding: 12px 0; border-top: 1px solid var(--line); }
    .movement-drawer dt { color: var(--ink-soft); font-size: 12px; }
    .movement-drawer dd { margin: 5px 0 0; font-size: 14px; overflow-wrap: anywhere; }
    @media (max-width: 768px) {
        .movements-summary { padding: 14px; gap: 16px; }
        .movements-summary strong { font-size: 18px; }
        .movements-summary-actions { margin-left: 0; width: 100%; }
        .movements-summary-actions .cta { flex: 1; width: auto; }
        .movements-overview .mv-head__actions { display: flex; flex-wrap: wrap; }
        .movements-overview .mv-export-options { position: static; width: auto; margin-top: 8px; }
        .movements-overview .mv-export-menu[open] { flex-basis: 100%; }
        .movements-overview #filters-form > .mv-filter-primary { grid-template-columns: 1fr !important; }
        .movements-overview .mv-filter-secondary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .movement-drawer { padding: 18px; }
    }
    @media (max-width: 380px) { .movements-overview .mv-filter-secondary { grid-template-columns: 1fr; } }
</style>
