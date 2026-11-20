@extends('layouts.portal')

@section('content')
@include('admin.partials.giftcards-tabs', ['tab' => 'catalogo'])
@php
    $eur = fn (?int $c) => $c === null ? '—' : number_format($c / 100, 2, ',', '.');
    $pillOrdine = [
        'awaiting_payment' => ['warn', 'In attesa del pagamento in euro'], 'pending' => ['warn', 'In attesa del fornitore'], 'reserved' => ['warn', 'Prenotata'], 'completed' => ['success', 'Consegnata'],
        'failed' => ['danger', 'Fallita, rimborso da fare'], 'refunded' => ['info', 'Rimborsata'],
    ];
    [$cls, $lab] = $pillOrdine[$gc->status] ?? ['info', $gc->status];
    $cliente = $gc->order?->buyerUser;
@endphp

<div style="margin-bottom:14px;"><a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.giftcards.report') }}">&larr; Torna indietro</a></div>

<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head">
        <div><span class="eyebrow">Acquisto gift card</span><h3 class="section-title">{{ $gc->product?->name() ?? 'Card' }}</h3></div>
        <span class="pill {{ $cls }}">{{ $lab }}</span>
    </div>
    <div class="table-scroll">
        <table class="admin-table">
            <tbody>
                <tr><th>Cliente</th><td>@if($cliente)<a href="{{ route('admin.users.show', $cliente) }}">{{ $cliente->name }}</a> · {{ $cliente->email }}@else — @endif</td></tr>
                <tr><th>Ordine KMoney</th><td>{{ $gc->order?->numero ?? '—' }} · {{ $gc->uuid }}</td></tr>
                <tr><th>Ordine del fornitore</th><td>{{ $gc->external_order_number ?? '—' }} @if($gc->providerGroup()) (gruppo {{ $gc->providerGroup() }}) @endif · {{ $gc->provider?->name }} ({{ $gc->provider?->environment }})</td></tr>
                <tr><th>Card</th><td>{{ $gc->product?->external_code }} · {{ $gc->product?->value_is_variable ? 'importo variabile' : 'taglio fisso' }}</td></tr>
                <tr><th>Valore nominale</th><td>€ {{ $eur($gc->amount_cents) }}</td></tr>
                <tr><th>KY incassati dal cliente</th><td>{{ ky_format((int) $gc->ky_charged_cents) }}</td></tr>
                @if((int) $gc->eur_charged_cents > 0)
                <tr><th>Quota in euro (Stripe)</th><td>€ {{ $eur($gc->eur_charged_cents) }} @if($gc->payment_expires_at && $gc->status === 'awaiting_payment') · scade alle {{ $gc->payment_expires_at->format('H:i') }} @endif</td></tr>
                @endif
                <tr><th>Costo presso il fornitore</th><td>{{ $gc->cost_cents !== null ? '€ ' . $eur($gc->cost_cents) : '—' }}</td></tr>
                <tr><th>Premi guadagnati / usati</th><td>{{ $gc->reward_earned_cents !== null ? '€ ' . $eur($gc->reward_earned_cents) : '—' }} / {{ $gc->reward_used_cents !== null ? '€ ' . $eur($gc->reward_used_cents) : '—' }}</td></tr>
                <tr><th>Guadagno (margine)</th><td><strong>{{ $gc->marginCents() !== null ? '€ ' . $eur($gc->marginCents()) : '—' }}</strong> @if($gc->margin_type)<span class="table-muted">({{ $gc->margin_type === 'discount' ? 'sconto' : 'premi' }})</span>@endif</td></tr>
                <tr><th>IVA della card</th><td>{{ $gc->vat_type ?? '—' }} @if($gc->vat_rate_bp) · {{ rtrim(rtrim(number_format($gc->vat_rate_bp / 100, 2, ',', ''), '0'), ',') }}% (contenuta: € {{ $eur($gc->vatIncludedCents()) }}) @endif</td></tr>
                <tr><th>Creato / consegnato / rimborsato</th><td>{{ $gc->created_at->format('d/m/Y H:i') }} / {{ $gc->completed_at?->format('d/m/Y H:i') ?? '—' }} / {{ $gc->refunded_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
                <tr><th>Tentativi</th><td>{{ $gc->attempts }} @if($gc->last_attempt_at) · ultimo {{ $gc->last_attempt_at->format('d/m/Y H:i') }} @endif</td></tr>
                @if($gc->last_error)<tr><th>Ultimo errore</th><td style="color:var(--danger);">{{ $gc->last_error }}</td></tr>@endif
            </tbody>
        </table>
    </div>
    @if(in_array($gc->status, ['awaiting_payment', 'pending', 'reserved', 'failed'], true))
    <form method="POST" action="{{ route('admin.giftcards.retry', $gc) }}" style="margin-top:12px;">@csrf
        <button type="submit" class="cta secondary">Riprova</button>
    </form>
    @endif
    <div class="table-muted" style="margin-top:10px;font-size:12px;">Il codice della card non si vede qui: lo vede solo il cliente.</div>
</section>

<section class="card light-card">
    <div class="section-head"><div><span class="eyebrow">Tracciabilità</span><h3 class="section-title">Cronologia degli eventi</h3></div></div>
    @if($eventi->isEmpty())
        <p class="table-muted">Nessun evento registrato per questo acquisto.</p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Quando</th><th>Evento</th><th>Chi</th><th>Dettagli</th></tr></thead>
            <tbody>
            @foreach($eventi as $e)
                <tr>
                    <td style="white-space:nowrap;">{{ $e->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $e->event }}</td>
                    <td>{{ $e->actor?->name ?? 'sistema' }}</td>
                    <td style="font-size:12px;word-break:break-word;">{{ is_array($e->context) ? json_encode($e->context, JSON_UNESCAPED_UNICODE) : $e->context }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endsection
