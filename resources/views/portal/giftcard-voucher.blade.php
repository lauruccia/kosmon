@extends('layouts.portal')

@section('content')
<x-shop.styles />
{{--
    Il codice di una gift card. Tre stati: consegnata (codice visibile),
    in preparazione (si ricarica da sola, nessuna azione richiesta) e non
    emessa (KY restituiti o rimborso in corso).
--}}
@php
    $nome = $gc->product?->name() ?? $order->summary_title;
    $inPreparazione = in_array($gc->status, [\App\Models\GiftCardOrder::STATUS_PENDING, \App\Models\GiftCardOrder::STATUS_RESERVED], true);
@endphp

@if($inPreparazione)
    <meta http-equiv="refresh" content="15">
@endif

<section class="card light-card" style="padding:28px 24px;">
    <span class="eyebrow">Gift card · ordine {{ $order->numero }}</span>
    <h2 style="font-size:22px;font-weight:700;color:var(--ink);margin:6px 0 4px;">{{ $nome }}</h2>
    <p class="subtle" style="margin:0;font-size:14px;">
        @if((int) $gc->eur_charged_cents > 0)
            {{ ky_format((int) $gc->ky_charged_cents) }} KY + {{ number_format((int) $gc->eur_charged_cents / 100, 2, ',', '.') }} € con carta.
        @else
            Pagata con {{ ky_format((int) $gc->ky_charged_cents) }} KY.
        @endif
    </p>
</section>

@if($gc->status === \App\Models\GiftCardOrder::STATUS_COMPLETED && $voucher)
<section class="card light-card" style="padding:24px;">
    <span class="eyebrow">Il tuo codice</span>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:10px 0 4px;">
        <code id="gc-code" style="font-size:22px;font-weight:700;letter-spacing:1px;word-break:break-all;color:var(--ink);">{{ $voucher->code }}</code>
        <button type="button" class="cta secondary" style="padding:6px 14px;font-size:13px;" onclick="navigator.clipboard.writeText(document.getElementById('gc-code').innerText).then(()=>this.innerText='Copiato ✓')">Copia</button>
    </div>
    @if($voucher->pin)
    <p style="margin:12px 0 0;font-size:14px;color:var(--ink-soft);">PIN: <strong style="color:var(--ink);">{{ $voucher->pin }}</strong></p>
    @endif
    @if($voucher->expires_on)
    <p style="margin:8px 0 0;font-size:14px;color:var(--ink-soft);">Valida fino al <strong style="color:var(--ink);">{{ $voucher->expires_on->format('d/m/Y') }}</strong>.</p>
    @endif
    @if($voucher->url)
    <p style="margin:14px 0 0;"><a href="{{ $voucher->url }}" target="_blank" rel="noopener noreferrer" class="cta" style="display:inline-block;">Apri la card sul sito del fornitore</a></p>
    @endif
    @if($gc->product?->terms())
    <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--line);">
        <span class="eyebrow">Condizioni d'uso</span>
        <p style="font-size:13.5px;color:var(--ink-soft);line-height:1.6;margin:6px 0 0;white-space:pre-line;">{{ $gc->product->terms() }}</p>
    </div>
    @endif
    <p class="subtle" style="margin:18px 0 0;font-size:12.5px;">Conserva il codice: è come contanti. Le gift card non si possono annullare né rimborsare dopo la consegna.</p>
</section>
@elseif($gc->isAwaitingPayment())
<section class="card light-card" style="padding:24px;text-align:center;">
    <div style="font-size:36px;">💳</div>
    <h3 style="font-size:17px;font-weight:700;color:var(--ink);margin:8px 0;">Manca il pagamento in euro</h3>
    <p class="subtle" style="margin:0 0 14px;font-size:14px;">
        I {{ ky_format((int) $gc->ky_charged_cents) }} KY sono già stati addebitati. Per ricevere la card paga
        {{ number_format((int) $gc->eur_charged_cents / 100, 2, ',', '.') }} € con carta
        @if($gc->payment_expires_at) entro le <strong>{{ $gc->payment_expires_at->timezone(config('app.timezone'))->format('H:i') }}</strong> @endif
        . Se non arriva, l'ordine si annulla e i KY ti tornano.
    </p>
    @if($pagamento)
        <a href="{{ route('portal.shop.orders.pay', $pagamento) }}" class="cta" style="display:inline-block;">Paga ora con carta</a>
    @endif
</section>
@elseif($inPreparazione)
<section class="card light-card" style="padding:24px;text-align:center;">
    <div style="font-size:36px;">⏳</div>
    <h3 style="font-size:17px;font-weight:700;color:var(--ink);margin:8px 0;">Stiamo preparando la tua card</h3>
    <p class="subtle" style="margin:0;font-size:14px;">Il pagamento è andato a buon fine. Questa pagina si aggiorna da sola: il codice comparirà qui entro pochi minuti.</p>
</section>
@elseif($gc->status === \App\Models\GiftCardOrder::STATUS_REFUNDED)
<section class="card light-card" style="padding:24px;">
    <h3 style="font-size:17px;font-weight:700;color:var(--ink);margin:0 0 8px;">Card non emessa</h3>
    <p class="subtle" style="margin:0;font-size:14px;">
        @if((int) $gc->eur_charged_cents > 0 && str_contains((string) $gc->last_error, 'non è arrivato'))
            Il pagamento in euro non è arrivato in tempo: l'ordine è stato annullato e i tuoi KY ti sono stati restituiti.
        @else
            Non è stato possibile emettere la card e i tuoi KY ti sono stati restituiti.
        @endif
        Li trovi in <a href="{{ route('portal.movements') }}">Movimenti</a>.
    </p>
</section>
@else
<section class="card light-card" style="padding:24px;">
    <h3 style="font-size:17px;font-weight:700;color:var(--ink);margin:0 0 8px;">Card non emessa</h3>
    <p class="subtle" style="margin:0;font-size:14px;">Non è stato possibile emettere la card. Il rimborso dei tuoi KY è in corso: comparirà in <a href="{{ route('portal.movements') }}">Movimenti</a>.</p>
</section>
@endif

<section class="card light-card">
    <a href="{{ route('portal.shop') }}" class="cta secondary" style="display:inline-block;">Torna allo shop</a>
    <a href="{{ route('portal.orders.index') }}" class="cta secondary" style="display:inline-block;margin-left:8px;">I miei ordini</a>
</section>
@endsection
