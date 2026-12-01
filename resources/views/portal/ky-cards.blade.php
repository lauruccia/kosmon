@extends('layouts.portal')

@section('content')
<style>
/* ── CATALOGO RICARICHE (09/09/2026) ────────────────────────────────────
   Riscritta l'impaginazione delle card. Cosa c'era che non andava:
   1. `var(--card-bg)` e `var(--border)` NON ESISTONO nel layout (le
      variabili si chiamano --surface e --line): lo sfondo delle card era
      quindi trasparente e il bordo prendeva il colore del testo;
   2. «Paghi 1.200,00 €» stava su una riga flex insieme alla freccia e a
      «Ricevi 1.500,00 KY»: sui tagli grossi il simbolo € finiva a capo da
      solo. Ora i due importi sono INCOLONNATI, uno sotto l'altro, con
      etichetta a sinistra e cifra a destra: non vanno mai a capo, e le
      cifre restano allineate fra card diverse (tabular-nums);
   3. le card avevano altezze diverse e il pulsante ballava: ora sono in
      colonna flex e «Acquista ora» e' ancorato in fondo (margin-top:auto),
      quindi i pulsanti sono tutti sulla stessa linea;
   4. griglia da catalogo: colonne uguali, allineate a SINISTRA come in un
      ecommerce, che si aggiungono e si tolgono da sole con la larghezza. */
.kyc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(272px, 1fr));
    align-items: stretch;
    gap: 16px;
    margin-bottom: 26px;
}
.kyc-card {
    min-width: 0;
    display: flex;
    flex-direction: column;
    border-radius: 14px;
    overflow: hidden;
    text-decoration: none;
    background: var(--surface);
    border: 1px solid var(--line);
    box-shadow: var(--shadow-xs);
    transition: transform .18s, box-shadow .18s, border-color .18s;
}
.kyc-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow);
    border-color: var(--line-strong);
}
.kyc-card.is-bonus { border-color: #bbf7d0; }

.kyc-card__head {
    position: relative;
    padding: 14px 16px 12px;
    color: #fff;
    background: linear-gradient(135deg, var(--navy) 0%, #1e40af 100%);
}
.kyc-card__badge {
    position: absolute;
    top: 12px;
    right: 12px;
    background: linear-gradient(135deg, #16a34a, #15803d);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .04em;
    padding: 3px 9px;
    border-radius: 999px;
}
.kyc-card__eyebrow {
    display: block;
    font-size: 9px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .15em;
    opacity: .6;
}
.kyc-card__name {
    display: block;
    margin-top: 3px;
    padding-right: 58px;   /* non finisce sotto al badge del bonus */
    font-size: 17px;
    font-weight: 800;
    letter-spacing: -.02em;
}
.kyc-card__desc {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-top: 3px;
    font-size: 11.5px;
    line-height: 1.35;
    opacity: .72;
}
.kyc-card__pay { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 10px; }
.kyc-card__pay span {
    background: rgba(255,255,255,.15);
    border-radius: 5px;
    padding: 2px 7px;
    font-size: 10px;
    font-weight: 600;
}

.kyc-card__body {
    display: flex;
    flex-direction: column;
    gap: 9px;
    flex: 1;
    padding: 12px 16px 14px;
}
.kyc-deal {
    display: grid;
    gap: 6px;
    padding: 9px 11px;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: var(--surface-soft);
}
.kyc-row {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
}
.kyc-row + .kyc-row { border-top: 1px solid var(--line); padding-top: 6px; }
.kyc-row__label {
    font-size: 9.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .08em;
    color: var(--ink-muted);
}
.kyc-row__value {
    font-size: 19px;
    font-weight: 800;
    line-height: 1.1;
    color: var(--ink);
    white-space: nowrap;               /* il simbolo non va mai a capo */
    font-variant-numeric: tabular-nums;
}
.kyc-row__unit { font-size: 12px; font-weight: 700; color: var(--ink-soft); }
.kyc-row--get .kyc-row__value { font-size: 24px; color: var(--primary); }
.kyc-row--get .kyc-row__unit  { color: var(--primary); }

.kyc-card__plan {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 10px;
    padding: 6px 10px;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
    background: #eff6ff;
    font-size: 11.5px;
    line-height: 1.35;
    color: #1e3a8a;
}
.kyc-card__bonus {
    padding: 6px 10px;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
    background: var(--success-soft);
    font-size: 11.5px;
    line-height: 1.35;
    color: #166534;
}
.kyc-card__cta {
    margin-top: auto;                  /* pulsanti allineati fra le card */
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 9px 14px;
    border-radius: 9px;
    background: linear-gradient(180deg, #2563eb, #1d4ed8);
    color: #fff;
    font-size: 13px;
    font-weight: 700;
}
.kyc-card:hover .kyc-card__cta { background: var(--primary-strong); }

.kyc-note {
    margin: -12px 0 26px;
    font-size: 12px;
    color: var(--ink-muted);
}

/* Storico */
.kyc-hist-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 16px;
}
.kyc-hist-row + .kyc-hist-row { border-top: 1px solid var(--line); }
.kyc-hist-icon {
    width: 32px; height: 32px; flex-shrink: 0;
    border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: 15px;
}

@media (max-width: 560px) {
    .kyc-grid { grid-template-columns: 1fr; }
}
</style>

@if(session('success'))
    <div class="alert alert-success" style="margin-bottom:16px;">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger" style="margin-bottom:16px;">{{ session('error') }}</div>
@endif

{{-- Arrivati qui per saldo insufficiente su un pagamento (shop, richiesta di
     pagamento…): a ricarica completata veniamo riportati li' in automatico. --}}
@if($redirectTo ?? null)
<div class="alert" style="background:var(--primary-light);border:1px solid rgba(15,82,196,.18);color:var(--primary-strong);margin-bottom:16px;">
    Scegli una ricarica: appena completata torni automaticamente al pagamento che stavi per fare.
</div>
@endif

<section class="page-intro page-intro--row">
    <div class="page-intro-body">
        <span class="eyebrow">Ricarica</span>
        <h2>Aggiungi KY al tuo conto</h2>
        <p>Scegli il taglio e come pagare: ricevi i KY sul conto, cashback compreso.
           Con carta l'accredito è immediato; con bonifico appena il pagamento risulta ricevuto.</p>
    </div>
    <div style="text-align:right;flex-shrink:0;">
        <a href="{{ route('portal.ky-cart.show', ($redirectTo ?? null) ? ['redirect_to' => $redirectTo] : []) }}" class="kyc-cartlink" aria-label="Vai al carrello">🛒 Carrello {!! ($cartCount ?? 0) > 0 ? "<span class=\"kyc-cartlink__n\">".(int) $cartCount."</span>" : "" !!}</a>
        <div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-muted);margin-top:8px;">Saldo attuale</div>
        <div style="font-size:22px;font-weight:800;color:var(--ink);font-variant-numeric:tabular-nums;white-space:nowrap;">
            {{ ky_format($currentAccount->available_balance) }} <span style="font-size:12px;font-weight:700;color:var(--ink-soft);">KY</span>
        </div>
    </div>
</section>

{{-- ── UN SOLO PRODOTTO: KYCARD, CON LA TENDINA DEI TAGLI (26/10/2026) ──── --}}
@if($cards->isEmpty())
    <div class="card light-card" style="padding:48px;text-align:center;color:var(--ink-muted);">
        <div style="font-size:40px;margin-bottom:12px;">💳</div>
        <div style="font-size:17px;font-weight:700;color:var(--ink);margin-bottom:4px;">Nessuna ricarica disponibile</div>
        <div style="font-size:13px;">Torna presto: nuovi tagli in arrivo.</div>
    </div>
@else
<div class="kyc-conf" id="kyc-conf">
    <div class="card kyc-conf__main">
        <label class="kyc-lbl" for="kyc-taglio">1 · Scegli il taglio</label>
        <select id="kyc-taglio" class="kyc-select">
            @foreach($catalog as $c)
                <option value="{{ $c['id'] }}" @selected($c['id'] === $selectedId)>{{ $c['price'] }} €</option>
            @endforeach
        </select>

        <div class="kyc-lbl" style="margin-top:20px;">2 · Come vuoi acquistarla?</div>
        <div class="pay-modes" id="kyc-modes" role="radiogroup" aria-label="Modalità di acquisto">
            <label class="pay-mode is-active" data-mode="single">
                <input type="radio" name="kyc_mode" value="single" checked>
                <span class="pay-mode__title">Acquisto singolo</span>
                <span class="pay-mode__price" data-f="single-ky"></span>
                <span class="pay-mode__hint"><b data-f="single-label"></b> di KY in più · paghi una volta</span>
            </label>
            <label class="pay-mode" data-mode="recurring" id="kyc-mode-recurring">
                <input type="radio" name="kyc_mode" value="recurring">
                <span class="pay-mode__title">Ogni mese</span>
                <span class="pay-mode__price" data-f="recurring-ky"></span>
                <span class="pay-mode__hint"><b data-f="recurring-label"></b> di KY in più · disdici quando vuoi</span>
            </label>
            <label class="pay-mode" data-mode="installments" id="kyc-mode-installments">
                <input type="radio" name="kyc_mode" value="installments">
                <span class="pay-mode__title">A rate</span>
                <span class="pay-mode__price" data-f="installments-ky"></span>
                <span class="pay-mode__hint"><b data-f="installments-label"></b> di KY in più · KY subito, zero interessi</span>
            </label>
        </div>

        <div id="kyc-n-wrap" style="display:none;margin-top:16px;">
            <div class="kyc-lbl">Numero di rate</div>
            <div class="pay-ns" id="kyc-ns"></div>
        </div>

        <div id="kyc-qty-wrap" style="margin-top:20px;">
            <div class="kyc-lbl">3 · Quante card?</div>
            <div class="kyc-qty">
                <button type="button" id="kyc-qty-minus" aria-label="Meno">−</button>
                <input type="number" id="kyc-qty" value="1" min="1" max="{{ \App\Services\KyCardOrderService::MAX_PER_LINE }}" inputmode="numeric" aria-label="Quantità">
                <button type="button" id="kyc-qty-plus" aria-label="Più">+</button>
            </div>
            <div class="kyc-hint">Vuoi più tagli diversi? Aggiungine uno, poi torna qui e scegline un altro: li paghi insieme dal carrello.</div>
        </div>
    </div>

    <aside class="card kyc-conf__sum">
        <div class="kyc-lbl">Riepilogo</div>
        <div class="kyc-sumrow"><span id="kyc-sum-label">Paghi</span><strong id="kyc-sum-pay"></strong></div>
        <div class="kyc-sumrow kyc-sumrow--ky"><span>Ricevi</span><strong id="kyc-sum-ky"></strong></div>
        <div class="kyc-sumbonus" id="kyc-sum-bonus"></div>
        <div class="kyc-sumlater" id="kyc-sum-later" style="display:none;"></div>

        {{-- Acquisto singolo: carrello (aggiungi / acquista ora) --}}
        <form method="POST" action="{{ route('portal.ky-cart.add') }}" id="kyc-form-single">
            @csrf
            <input type="hidden" name="ky_card_id" id="kyc-f-card">
            <input type="hidden" name="quantity" id="kyc-f-qty" value="1">
            @if($redirectTo ?? null)<input type="hidden" name="redirect_to" value="{{ $redirectTo }}">@endif
            <button type="submit" name="subito" value="1" class="cta" style="width:100%;justify-content:center;font-size:14px;padding:13px 20px;border-radius:10px;">Acquista ora →</button>
            <button type="submit" name="subito" value="0" class="cta secondary" style="width:100%;justify-content:center;font-size:14px;padding:12px 20px;border-radius:10px;margin-top:8px;">🛒 Aggiungi al carrello</button>
        </form>

        {{-- Rinnovo mensile / rate: abbonamento Stripe, uno per volta --}}
        <form method="POST" action="#" id="kyc-form-sub" style="display:none;">
            @csrf
            <input type="hidden" name="kind" id="kyc-f-kind">
            <input type="hidden" name="installments" id="kyc-f-n">
            @if($redirectTo ?? null)<input type="hidden" name="redirect_to" value="{{ $redirectTo }}">@endif
            <button type="submit" id="kyc-sub-cta" class="cta" style="width:100%;justify-content:center;font-size:14px;padding:13px 20px;border-radius:10px;"></button>
            <div class="kyc-hint" style="margin-top:10px;">Pagamento con carta, addebito automatico. Verrai reindirizzato su Stripe: i dati della carta non passano da noi.</div>
        </form>
    </aside>
</div>

<p class="kyc-note">I KY arrivano sul conto a pagamento riuscito. Nessun costo aggiuntivo oltre al prezzo indicato.</p>

@include('portal.partials.ky-pay-styles')
<style>
.kyc-conf { display:grid; grid-template-columns:minmax(0,1fr) 340px; gap:20px; align-items:start; margin-bottom:22px; }
.kyc-conf__main, .kyc-conf__sum { padding:22px; }
.kyc-conf__sum { position:sticky; top:16px; }
.kyc-lbl { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-muted); margin-bottom:8px; }
.kyc-select { width:100%; max-width:340px; font-size:18px; font-weight:800; padding:12px 14px; border:2px solid var(--line); border-radius:12px; background:var(--surface); color:var(--ink); }
.kyc-qty { display:inline-flex; align-items:stretch; border:2px solid var(--line); border-radius:12px; overflow:hidden; background:var(--surface); }
.kyc-qty button { width:44px; border:0; background:var(--surface); color:var(--ink); font-size:20px; font-weight:700; cursor:pointer; }
.kyc-qty button:hover { background:var(--primary-light); }
.kyc-qty input { width:64px; text-align:center; border:0; border-left:2px solid var(--line); border-right:2px solid var(--line); font-size:17px; font-weight:800; background:var(--surface); color:var(--ink); -moz-appearance:textfield; }
.kyc-qty input::-webkit-outer-spin-button, .kyc-qty input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
.kyc-hint { font-size:12px; color:var(--ink-muted); margin-top:8px; line-height:1.45; }
.kyc-sumrow { display:flex; justify-content:space-between; align-items:baseline; gap:10px; padding:8px 0; border-bottom:1px solid var(--line); font-size:14px; color:var(--ink-soft); }
.kyc-sumrow strong { font-size:20px; font-weight:800; color:var(--ink); white-space:nowrap; font-variant-numeric:tabular-nums; }
.kyc-sumrow--ky strong { color:var(--primary); }
.kyc-sumbonus { font-size:12.5px; color:#166534; background:#f0fdf4; border-radius:8px; padding:7px 10px; margin:10px 0 14px; display:none; }
.kyc-sumlater { font-size:12.5px; color:var(--ink-soft); margin:-4px 0 14px; line-height:1.5; }
.kyc-cartlink { display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:700; color:var(--primary); text-decoration:none; padding:6px 12px; border:2px solid var(--line); border-radius:999px; background:var(--surface); }
.kyc-cartlink__n { background:var(--primary); color:#fff; border-radius:999px; font-size:11px; padding:1px 7px; }
.kyc-conf .pay-mode[hidden] { display:none !important; }
@media (max-width: 860px) { .kyc-conf { grid-template-columns:1fr; } .kyc-conf__sum { position:static; } }
</style>

<script>
(function () {
    var catalog = @json($catalog);
    var $ = function (id) { return document.getElementById(id); };
    var q = function (sel) { return document.querySelector(sel); };
    var state = { cardId: @json($selectedId), mode: 'single', n: null, qty: 1 };
    var MAXQ = {{ \App\Services\KyCardOrderService::MAX_PER_LINE }};

    function eur(cents) { return (cents / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function card() { return catalog.filter(function (c) { return c.id === state.cardId; })[0]; }
    function set(f, t) { document.querySelectorAll('[data-f="' + f + '"]').forEach(function (e) { e.textContent = t; }); }

    function render() {
        var c = card(); if (!c) return;
        var rec = c.recurring, ins = c.installments;

        // modalità disponibili per questo taglio
        $('kyc-mode-recurring').hidden = !rec;
        $('kyc-mode-installments').hidden = !ins;
        if (state.mode === 'recurring' && !rec) state.mode = 'single';
        if (state.mode === 'installments' && !ins) state.mode = 'single';
        if (ins && (!state.n || !ins.options.some(function (o) { return o.n === state.n; }))) {
            var big = ins.options.filter(function (o) { return o.n === 12; })[0];
            state.n = (big || ins.options[ins.options.length - 1]).n;
        }

        set('single-ky', c.single.ky + ' KY');
        set('single-label', c.single.label || '—');
        if (rec) { set('recurring-ky', rec.ky + ' KY'); set('recurring-label', rec.label || '—'); }
        if (ins) { set('installments-ky', ins.ky + ' KY'); set('installments-label', ins.label || '—'); }

        document.querySelectorAll('#kyc-modes .pay-mode').forEach(function (el) {
            el.classList.toggle('is-active', el.getAttribute('data-mode') === state.mode);
            el.querySelector('input').checked = el.getAttribute('data-mode') === state.mode;
        });

        // rate
        var nWrap = $('kyc-n-wrap');
        nWrap.style.display = (state.mode === 'installments' && ins) ? '' : 'none';
        if (ins) {
            $('kyc-ns').innerHTML = ins.options.map(function (o) {
                return '<button type="button" class="pay-n' + (o.n === state.n ? ' is-active' : '') + '" data-n="' + o.n + '">' +
                    '<span class="pay-n__n"><strong>' + o.n + '</strong> rate</span><span class="pay-n__amt">' + o.amount + ' € / mese</span></button>';
            }).join('');
        }

        var single = state.mode === 'single';
        $('kyc-qty-wrap').style.display = single ? '' : 'none';
        $('kyc-form-single').style.display = single ? '' : 'none';
        $('kyc-form-sub').style.display = single ? 'none' : '';

        var pay, ky, bonus = '', later = '', label = 'Paghi';
        if (single) {
            var qty = state.qty;
            pay = eur(c.priceCents * qty) + ' €';
            ky = eur(c.single.kyCents * qty) + ' KY';
            if (c.single.label) bonus = '🎁 Cashback ' + c.single.label + ': ' + eur((c.single.kyCents - c.priceCents) * qty) + ' KY in più';
        } else if (state.mode === 'recurring') {
            label = 'Paghi ogni mese';
            pay = c.price + ' €'; ky = rec.ky + ' KY';
            if (rec.label) bonus = '🎁 Cashback ' + rec.label + ': ' + rec.bonusKy + ' KY in più ogni mese';
            later = 'Addebito automatico sulla carta ogni mese, fino alla disdetta.';
            $('kyc-sub-cta').innerHTML = 'Attiva il rinnovo mensile · ' + c.price + ' € →';
        } else {
            var o = ins.options.filter(function (x) { return x.n === state.n; })[0];
            label = 'Paghi oggi';
            pay = o.amount + ' €'; ky = ins.ky + ' KY subito';
            if (ins.label) bonus = '🎁 Cashback ' + ins.label + ': ' + ins.bonusKy + ' KY in più';
            later = 'Poi ' + (state.n - 1) + ' × ' + o.amount + ' € ogni mese. Totale ' + c.price + ' €, nessuna maggiorazione.';
            $('kyc-sub-cta').innerHTML = 'Paga la 1ª rata di ' + o.amount + ' € →';
        }
        $('kyc-sum-label').textContent = label;
        $('kyc-sum-pay').textContent = pay;
        $('kyc-sum-ky').textContent = ky;
        var b = $('kyc-sum-bonus'); b.style.display = bonus ? '' : 'none'; b.textContent = bonus;
        var l = $('kyc-sum-later'); l.style.display = later ? '' : 'none'; l.textContent = later;

        // form
        $('kyc-f-card').value = c.id;
        $('kyc-f-qty').value = state.qty;
        $('kyc-qty').value = state.qty;
        var f = $('kyc-form-sub'); f.action = c.subscriptionAction;
        $('kyc-f-kind').value = single ? '' : state.mode;
        $('kyc-f-n').value = state.mode === 'installments' ? state.n : '';
    }

    function clampQty(v) { v = parseInt(v, 10); if (isNaN(v) || v < 1) v = 1; if (v > MAXQ) v = MAXQ; return v; }

    $('kyc-taglio').addEventListener('change', function () { state.cardId = parseInt(this.value, 10); render(); });
    document.querySelectorAll('#kyc-modes input').forEach(function (r) {
        r.addEventListener('change', function () { state.mode = r.value; render(); });
    });
    $('kyc-ns').addEventListener('click', function (e) {
        var b = e.target.closest('.pay-n'); if (!b) return;
        state.n = parseInt(b.getAttribute('data-n'), 10); render();
    });
    $('kyc-qty-minus').addEventListener('click', function () { state.qty = clampQty(state.qty - 1); render(); });
    $('kyc-qty-plus').addEventListener('click', function () { state.qty = clampQty(state.qty + 1); render(); });
    $('kyc-qty').addEventListener('change', function () { state.qty = clampQty(this.value); render(); });

    render();
})();
</script>
@endif

{{-- ── ULTIMI ACQUISTI ─────────────────────────────────────────────────── --}}
@if($recentPurchases->isNotEmpty())
<div>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px;">
        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-muted);">I tuoi ultimi acquisti</div>
        <a href="{{ route('portal.ky-cards.storico') }}" style="font-size:12.5px;font-weight:600;color:var(--primary);text-decoration:none;">Vedi tutto lo storico →</a>
    </div>
    @php
        // Stessa regola dello storico: il nome di chi ha ricaricato compare
        // solo se sul conto ha ricaricato piu' di una persona.
        $mostraChiHaRicaricato = $recentPurchases->pluck('user_id')->unique()->count() > 1
            || $recentPurchases->contains(fn ($p) => $p->user_id !== $currentUser->id);
    @endphp
    <div class="card" style="padding:0;overflow:hidden;">
        @foreach($recentPurchases as $p)
        <div class="kyc-hist-row">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                <div class="kyc-hist-icon" style="background:{{ $p->isCompleted() ? 'var(--primary-light)' : ($p->isAwaitingBankTransfer() ? 'var(--warning-soft)' : 'var(--danger-soft)') }};">
                    {{ $p->isCompleted() ? '✅' : ($p->isAwaitingBankTransfer() ? '⏳' : '❌') }}
                </div>
                <div style="min-width:0;">
                    <div style="font-size:13px;font-weight:600;color:var(--ink);">{{ $p->kyCard->name ?? '—' }}</div>
                    <div style="font-size:11.5px;color:var(--ink-muted);">
                        {{ $p->created_at->format('d/m/Y H:i') }} &middot;
                        @if($p->payment_method === 'stripe') 💳 Carta
                        @elseif($p->payment_method === 'paypal') 🅿 PayPal
                        @else 🏦 Bonifico
                        @endif
                        @if($mostraChiHaRicaricato)
                            &middot; {{ $p->user->name ?? 'Utente rimosso' }}
                        @endif
                    </div>
                </div>
            </div>
            <div style="text-align:right;flex-shrink:0;">
                @if($p->isCompleted())
                    <div style="font-size:14px;font-weight:800;color:var(--primary);font-variant-numeric:tabular-nums;white-space:nowrap;">+{{ ky_format($p->ky_amount) }} KY</div>
                @elseif($p->isAwaitingBankTransfer())
                    <div style="font-size:12.5px;font-weight:700;color:var(--warning);">In attesa bonifico</div>
                @elseif($p->isFailed())
                    <div style="font-size:12.5px;font-weight:700;color:var(--danger);">Fallito</div>
                @else
                    <div style="font-size:12.5px;color:var(--ink-muted);">In elaborazione…</div>
                @endif
                <div style="font-size:11.5px;color:var(--ink-muted);white-space:nowrap;">{{ number_format($p->price_eur, 2, ',', '.') }} €</div>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

@endsection
