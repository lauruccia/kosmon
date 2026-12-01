@extends('layouts.portal')

@section('content')
@php $fmt = fn (int $cents) => number_format($cents / 100, 2, ',', '.'); @endphp
<div style="max-width:560px;margin:60px auto;text-align:center;">

    @if($order->isCompleted())
        <div style="width:72px;height:72px;border-radius:50%;background:#dcfce7;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:36px;">&#10003;</div>
        <h1 style="font-size:26px;font-weight:800;color:var(--ink);margin-bottom:8px;">Ricarica completata!</h1>
        <p style="color:var(--ink-soft);font-size:15px;margin-bottom:28px;">I tuoi KY sono stati accreditati sul conto.</p>
    @else
        <div style="width:72px;height:72px;border-radius:50%;background:#fef3c7;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:34px;">&#9203;</div>
        <h1 style="font-size:24px;font-weight:800;color:var(--ink);margin-bottom:8px;">Ricarica in attesa</h1>
        <p style="color:var(--ink-soft);font-size:15px;margin-bottom:28px;">Il pagamento è in fase di verifica. I KY saranno accreditati a breve.</p>
    @endif

    <div class="card" style="padding:24px;margin-bottom:24px;text-align:left;">
        @foreach($lines as $l)
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:12px;">
            <div style="font-size:14px;font-weight:700;">{{ $l['qty'] }} × {{ $l['card']->name ?? '—' }}</div>
            <div style="font-size:13px;color:var(--ink-soft);white-space:nowrap;">{{ $fmt($l['qty'] * $l['price']) }} €</div>
        </div>
        @endforeach
        <div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0;padding-top:12px;border-top:1px solid var(--line);">
            <div style="font-size:13px;color:var(--ink-muted);">Pagato</div>
            <div style="font-size:14px;font-weight:700;">{{ $fmt((int) $order->total_eur_cents) }} &euro;</div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
            <div style="font-size:14px;font-weight:700;color:var(--ink);">{{ $order->isCompleted() ? 'KY accreditati' : 'KY in arrivo' }}</div>
            <div style="font-size:22px;font-weight:800;color:#1d4ed8;">{{ $order->isCompleted() ? '+' : '' }}{{ ky_format($order->total_ky) }} KY</div>
        </div>
    </div>

    @if($redirectTo ?? null)
        @if($order->isCompleted())
            <meta http-equiv="refresh" content="3;url={{ $redirectTo }}">
            <p style="font-size:13px;color:var(--ink-muted);margin-bottom:14px;">Torni automaticamente al pagamento tra pochi secondi…</p>
        @endif
        <div style="display:flex;gap:12px;justify-content:center;">
            <a href="{{ $redirectTo }}" class="cta" style="min-width:160px;justify-content:center;">Torna al pagamento →</a>
            <a href="{{ route('portal.dashboard') }}" class="cta secondary">Vai al conto</a>
        </div>
    @else
        <div style="display:flex;gap:12px;justify-content:center;">
            <a href="{{ route('portal.dashboard') }}" class="cta" style="min-width:160px;justify-content:center;">Vai al conto</a>
            <a href="{{ route('portal.ky-cards.index') }}" class="cta secondary">Acquista ancora</a>
        </div>
    @endif
</div>
@endsection
