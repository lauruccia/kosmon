@extends('layouts.portal')

@section('content')
@php
    $inp = 'border:1px solid var(--line);border-radius:8px;padding:7px 10px;font-size:13px;background:var(--surface-soft);color:var(--ink);outline:none;';
    $lbl = 'font-size:11px;font-weight:700;color:var(--ink-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:4px;';
@endphp

<section class="card light-card">
    <div class="section-head" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
        <div>
            <div class="k-tag">Movimenti</div>
            <h2 class="card-title" style="margin-top:6px;">Pagamenti non riusciti</h2>
            <p class="subtle" style="margin:6px 0 0;font-size:13px;max-width:640px;line-height:1.5;">
                Pagamenti rifiutati, richieste scadute o annullate, pagamenti in euro non conclusi.
                Nessuna di queste operazioni ha modificato il tuo saldo.
            </p>
        </div>
        <a class="cta secondary" href="{{ route('portal.movements') }}">← Torna ai movimenti</a>
    </div>

    <form method="GET" action="{{ route('portal.movements.failed') }}" style="margin:12px 0;">
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
            <div>
                <label style="{{ $lbl }}">Esito</label>
                <select name="outcome" onchange="this.form.submit()" style="{{ $inp }}">
                    <option value="">Tutti</option>
                    @foreach(\App\Models\FailedPaymentAttempt::OUTCOME_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['outcome'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Direzione</label>
                <select name="direction" onchange="this.form.submit()" style="{{ $inp }}">
                    <option value="">Tutte</option>
                    <option value="out" @selected($filters['direction'] === 'out')>Dovevo pagare</option>
                    <option value="in" @selected($filters['direction'] === 'in')>Dovevo incassare</option>
                </select>
            </div>
        </div>
    </form>

    <div class="table-scroll">
    <table class="transactions-table">
        <thead>
            <tr>
                <th>Quando</th>
                <th>Esito</th>
                <th>Controparte</th>
                <th>Tipo</th>
                <th style="text-align:right;">Importo</th>
                <th>Motivo</th>
            </tr>
        </thead>
        <tbody>
            @forelse($attempts as $attempt)
                @php
                    $isPayer = $attempt->from_account_id !== null && in_array((int) $attempt->from_account_id, $accountIds, true);
                    $other   = $isPayer ? $attempt->toAccount : $attempt->fromAccount;
                @endphp
                <tr>
                    <td style="white-space:nowrap;font-size:12px;">
                        <div style="font-weight:600;">{{ $attempt->occurred_at->format('d/m/Y') }}</div>
                        <div style="color:var(--ink-muted);">{{ $attempt->occurred_at->format('H:i') }}</div>
                    </td>
                    <td><span class="chip {{ in_array($attempt->outcome, ['rejected', 'blocked', 'failed'], true) ? 'pink' : '' }}" style="font-size:11px;white-space:nowrap;">{{ $attempt->outcomeLabel() }}</span></td>
                    <td style="font-size:13px;">
                        <div style="font-size:11px;color:var(--ink-muted);">{{ $isPayer ? 'Dovevi pagare a' : 'Dovevi incassare da' }}</div>
                        <div style="font-weight:600;">
                            @if($other)
                                {{ $other->display_name }}
                            @elseif($isPayer && $attempt->isEuro())
                                KMoney
                            @else
                                —
                            @endif
                        </div>
                    </td>
                    <td style="font-size:12px;">
                        <div>{{ $attempt->channelLabel() }}</div>
                        @if($attempt->description)
                            <div style="color:var(--ink-muted);font-size:11px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $attempt->description }}">{{ $attempt->description }}</div>
                        @endif
                    </td>
                    <td style="text-align:right;white-space:nowrap;font-weight:700;">{{ $attempt->amountLabel() }}</td>
                    <td style="font-size:12px;max-width:340px;">{{ $attempt->reasonLabelFor($accountIds) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="subtle" style="text-align:center;padding:32px;">Nessun pagamento non riuscito.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>

    <div style="padding:16px 0 4px;">
        {{ $attempts->links() }}
    </div>
</section>
@endsection
