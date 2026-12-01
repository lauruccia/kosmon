{{-- Stili condivisi dei selettori «modalità» e «numero di rate» (pagina ricarica e carrello). --}}
<style>
.pay-modes { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; }
.pay-mode { position:relative; display:flex !important; flex-direction:column; align-items:flex-start; gap:2px; margin:0; padding:13px 14px; border:2px solid var(--border); border-radius:12px; background:var(--card-bg); cursor:pointer; transition:border-color .15s, box-shadow .15s, background .15s; }
.pay-mode > span { display:block; }
.pay-mode input { position:absolute; opacity:0; pointer-events:none; }
.pay-mode:hover { border-color:#93c5fd; }
.pay-mode.is-active { border-color:#2563eb; background:#eff6ff; box-shadow:0 0 0 3px rgba(37,99,235,.12); }
.pay-mode__title { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-muted); }
.pay-mode.is-active .pay-mode__title { color:#1d4ed8; }
.pay-mode__price { font-size:19px; font-weight:800; color:var(--ink); white-space:nowrap; font-variant-numeric:tabular-nums; }
.pay-mode__price small { font-size:12px; font-weight:700; color:var(--ink-soft); }
.pay-mode__hint { font-size:11.5px; color:var(--ink-soft); }
.pay-ns { display:flex; gap:8px; flex-wrap:wrap; }
.pay-n { flex:1 1 110px; display:flex; flex-direction:column; align-items:flex-start; gap:1px; padding:10px 12px; border:2px solid var(--border); border-radius:10px; background:var(--card-bg); font-size:13px; color:var(--ink); cursor:pointer; transition:border-color .15s, background .15s; }
.pay-n__n { font-size:13px; }
.pay-n strong { font-size:18px; }
.pay-n__amt { font-size:12px; color:var(--ink-soft); font-variant-numeric:tabular-nums; }
.pay-n:hover { border-color:#93c5fd; }
.pay-n.is-active { border-color:#2563eb; background:#eff6ff; }
.pay-n.is-active .pay-n__amt { color:#1d4ed8; font-weight:700; }
</style>
