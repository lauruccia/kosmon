@extends('layouts.portal')

@section('content')
@include('portal.partials.ky-pay-styles')

<div style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--ink-muted);margin-bottom:20px;">
    <a href="{{ route('portal.ky-cards.index', ($redirectTo ?? null) ? ['redirect_to' => $redirectTo] : []) }}" style="color:var(--primary);text-decoration:none;font-weight:600;">← Ricarica KY</a>
    <span>/</span>
    <span style="color:var(--ink);">Carrello</span>
</div>

@if(session('success'))<div class="alert alert-success" style="margin-bottom:16px;">{{ session('success') }}</div>@endif
@if(session('info'))<div class="alert" style="background:var(--primary-light);border:1px solid rgba(15,82,196,.18);color:var(--primary-strong);margin-bottom:16px;">{{ session('info') }}</div>@endif
@if(session('error'))<div class="alert alert-danger" style="margin-bottom:16px;">{{ session('error') }}</div>@endif

@if($redirectTo ?? null)
<div class="alert" style="background:var(--primary-light);border:1px solid rgba(15,82,196,.18);color:var(--primary-strong);margin-bottom:16px;">
    Completa questa ricarica: appena confermata torni automaticamente al pagamento che stavi per fare.
</div>
@endif

@if($items->isEmpty())
    <div class="card light-card" style="padding:48px;text-align:center;color:var(--ink-muted);">
        <div style="font-size:40px;margin-bottom:12px;">🛒</div>
        <div style="font-size:17px;font-weight:700;color:var(--ink);margin-bottom:4px;">Il carrello è vuoto</div>
        <div style="font-size:13px;margin-bottom:18px;">Scegli un taglio e aggiungilo al carrello.</div>
        <a href="{{ route('portal.ky-cards.index', ($redirectTo ?? null) ? ['redirect_to' => $redirectTo] : []) }}" class="cta">Scegli una KYCard →</a>
    </div>
@else
@php
    $fmt = fn (int $cents) => number_format($cents / 100, 2, ',', '.');
    $rq  = ($redirectTo ?? null) ? ['redirect_to' => $redirectTo] : [];
    $firstTab = $hasStripe ? 'stripe' : ($hasPaypal ? 'paypal' : 'bank');
@endphp

<div id="cart-grid" style="display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:24px;align-items:start;">

    {{-- ── RIGHE ─────────────────────────────────────────────────────── --}}
    <div>
        <div style="font-size:17px;font-weight:800;color:var(--ink);margin-bottom:14px;">Il tuo carrello</div>

        <div class="card" style="padding:0;overflow:hidden;">
            @foreach($items as $i)
            @php $card = $i->kyCard; $kyUnit = $card->kyTotalFor(\App\Models\KyCard::MODE_SINGLE); @endphp
            <div class="cart-line">
                <div style="min-width:0;">
                    <div style="font-size:15px;font-weight:800;color:var(--ink);">{{ $card->name }}</div>
                    <div style="font-size:12.5px;color:var(--ink-soft);margin-top:2px;">
                        {{ $fmt((int) $card->price_eur_cents) }} € → <strong style="color:var(--primary);">{{ $fmt($kyUnit) }} KY</strong>
                        @if($kyUnit > (int) $card->ky_base_amount)
                            <span style="color:#166534;">· cashback {{ $card->bonusLabelFor(\App\Models\KyCard::MODE_SINGLE) }}</span>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('portal.ky-cart.update', $card) }}" class="cart-qty">
                    @csrf
                    @foreach($rq as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <button type="submit" name="quantity" value="{{ $i->quantity - 1 }}" aria-label="Meno">−</button>
                    <span>{{ $i->quantity }}</span>
                    <button type="submit" name="quantity" value="{{ $i->quantity + 1 }}" aria-label="Più" @disabled($i->quantity >= \App\Services\KyCardOrderService::MAX_PER_LINE)>+</button>
                </form>

                <div style="text-align:right;min-width:104px;">
                    <div style="font-size:15px;font-weight:800;color:var(--ink);white-space:nowrap;font-variant-numeric:tabular-nums;">{{ $fmt($i->quantity * (int) $card->price_eur_cents) }} €</div>
                    <form method="POST" action="{{ route('portal.ky-cart.remove', $card) }}" style="margin:0;">
                        @csrf
                        @foreach($rq as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                        <button type="submit" style="background:none;border:0;padding:0;font-size:12px;color:var(--danger);cursor:pointer;">Rimuovi</button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>

        <a href="{{ route('portal.ky-cards.index', $rq) }}" style="display:inline-block;margin-top:14px;font-size:13px;font-weight:600;color:var(--primary);text-decoration:none;">+ Aggiungi un altro taglio</a>
    </div>

    {{-- ── TOTALE E PAGAMENTO ────────────────────────────────────────── --}}
    <div>
        <div class="card" style="padding:22px;margin-bottom:14px;">
            <div class="cart-sumrow"><span>{{ $totals['count'] }} {{ $totals['count'] === 1 ? 'card' : 'card' }}</span><span></span></div>
            <div class="cart-sumrow"><span>Totale da pagare</span><strong>{{ $fmt($totals['eur_cents']) }} €</strong></div>
            <div class="cart-sumrow cart-sumrow--ky"><span>Ricevi</span><strong>{{ $fmt($totals['ky']) }} KY</strong></div>
            @if($totals['bonus_ky'] > 0)
                <div style="font-size:12.5px;color:#166534;background:#f0fdf4;border-radius:8px;padding:7px 10px;margin-top:10px;">🎁 Di cui {{ $fmt($totals['bonus_ky']) }} KY di cashback</div>
            @endif
        </div>

        <div style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
            @if($hasStripe)<button type="button" id="tab-stripe" class="cart-tab" onclick="switchTab('stripe')">💳 Carta</button>@endif
            @if($hasPaypal)<button type="button" id="tab-paypal" class="cart-tab" onclick="switchTab('paypal')">🅿 PayPal</button>@endif
            <button type="button" id="tab-bank" class="cart-tab" onclick="switchTab('bank')">🏦 Bonifico</button>
        </div>

        @if($hasStripe)
        <div id="panel-stripe" class="pay-panel card" style="padding:20px;">
            <form method="POST" action="{{ route('portal.ky-cart.pay-card') }}">
                @csrf
                @foreach($rq as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <button type="submit" class="cta" style="width:100%;justify-content:center;font-size:15px;padding:14px 20px;border-radius:10px;">Paga {{ $fmt($totals['eur_cents']) }} € con carta →</button>
            </form>
            <div style="font-size:11.5px;color:var(--ink-muted);margin-top:12px;">🔒 Verrai reindirizzato su Stripe: i dati della carta non passano da noi. I KY arrivano subito.</div>
        </div>
        @endif

        @if($hasPaypal)
        <div id="panel-paypal" class="pay-panel card" style="padding:20px;display:none;">
            <div style="font-size:13px;color:var(--ink-soft);margin-bottom:14px;">Completa il pagamento con il tuo account PayPal. I KY arrivano subito.</div>
            <div id="paypal-button-container"></div>
        </div>
        @endif

        <div id="panel-bank" class="pay-panel card" style="padding:20px;display:none;">
            <div style="font-size:13px;color:var(--ink-soft);margin-bottom:12px;">Ricevi le coordinate e la causale. I KY arrivano dopo la verifica del bonifico (1–2 giorni lavorativi).</div>
            <form method="POST" action="{{ route('portal.ky-cart.pay-bank') }}">
                @csrf
                @foreach($rq as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <button type="submit" class="cta secondary" style="width:100%;justify-content:center;font-size:14px;padding:13px 20px;border-radius:10px;">Ricevi le coordinate per il bonifico →</button>
            </form>
        </div>
    </div>
</div>

<style>
@media (max-width: 860px) { #cart-grid { grid-template-columns: 1fr !important; } }
.cart-line { display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:16px; align-items:center; padding:16px 18px; border-bottom:1px solid var(--line); }
.cart-line:last-child { border-bottom:0; }
.cart-qty { display:inline-flex; align-items:stretch; border:2px solid var(--line); border-radius:10px; overflow:hidden; margin:0; background:var(--surface); }
.cart-qty button { width:34px; border:0; background:var(--surface); color:var(--ink); font-size:18px; font-weight:700; cursor:pointer; }
.cart-qty button:hover:not(:disabled) { background:var(--primary-light); }
.cart-qty button:disabled { opacity:.35; cursor:default; }
.cart-qty span { min-width:36px; display:flex; align-items:center; justify-content:center; font-weight:800; border-left:2px solid var(--line); border-right:2px solid var(--line); }
.cart-sumrow { display:flex; justify-content:space-between; align-items:baseline; gap:10px; padding:8px 0; font-size:14px; color:var(--ink-soft); }
.cart-sumrow strong { font-size:22px; font-weight:800; color:var(--ink); white-space:nowrap; font-variant-numeric:tabular-nums; }
.cart-sumrow--ky strong { color:var(--primary); font-size:20px; }
.cart-tab { padding:9px 16px; border-radius:10px; outline:none; border:2px solid var(--line); background:var(--surface); font-size:13px; font-weight:700; cursor:pointer; color:var(--ink); transition:all .15s; }
.cart-tab.is-active { border-color:#2563eb; background:#eff6ff; color:#1d4ed8; }
@media (max-width: 560px) { .cart-line { grid-template-columns:1fr auto; } .cart-line > div:last-child { grid-column:1 / -1; display:flex; justify-content:space-between; align-items:center; text-align:left; } }
</style>

@if($hasPaypal)
<script src="https://www.paypal.com/sdk/js?client-id={{ config('services.paypal.client_id') }}&currency=EUR"></script>
<script>
(function () {
    var redirectTo = @json($redirectTo ?? null);
    var orderUuid = null;
    var q = redirectTo ? '?redirect_to=' + encodeURIComponent(redirectTo) : '';
    var reopen = function () {
        if (!orderUuid) { window.location.reload(); return; }
        window.location = @json(route('portal.ky-orders.reopen', ['order' => '__UUID__'])).replace('__UUID__', orderUuid) + q;
    };
    paypal.Buttons({
        createOrder: function () {
            return fetch(@json(route('portal.ky-cart.paypal-create')) + q, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }
            }).then(function (r) { return r.json(); }).then(function (data) {
                if (data.error) { alert(data.error); return null; }
                orderUuid = data.order_uuid;
                return data.id;
            });
        },
        onApprove: function () {
            window.location = @json(route('portal.ky-orders.paypal-capture', ['order' => '__UUID__'])).replace('__UUID__', orderUuid) + q;
        },
        onCancel: reopen,
        onError: function () { alert('Errore PayPal. Riprova o scegli un altro metodo.'); reopen(); }
    }).render('#paypal-button-container');
})();
</script>
@endif

<script>
function switchTab(method) {
    ['stripe', 'paypal', 'bank'].forEach(function (m) {
        var b = document.getElementById('tab-' + m), p = document.getElementById('panel-' + m);
        if (b) b.classList.toggle('is-active', m === method);
        if (p) p.style.display = (m === method) ? 'block' : 'none';
    });
}
document.addEventListener('DOMContentLoaded', function () { switchTab(@json($firstTab)); });
</script>
@endif
@endsection
