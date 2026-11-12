@extends('layouts.portal')

@section('content')
@php
    $lbl = 'font-size:11px;font-weight:700;color:var(--ink-muted);text-transform:uppercase;letter-spacing:.06em;display:block;margin-bottom:4px;';
    $inp = 'border:1px solid var(--line);border-radius:8px;padding:7px 10px;font-size:13px;background:var(--surface-soft);color:var(--ink);outline:none;';
    $outcomeChip = [
        'rejected' => 'pink', 'blocked' => 'pink', 'failed' => 'pink',
        'expired' => '', 'cancelled' => '', 'declined' => '',
    ];
    $totalInPeriod = $countsByOutcome->sum();
@endphp

<div class="card card-pad" style="padding:12px 16px;margin-bottom:10px;">
    <p class="subtle" style="margin:0;font-size:13px;line-height:1.5;">
        Qui finisce tutto ciò che <strong>non</strong> è diventato un movimento: pagamenti rifiutati per limite, saldo o PIN,
        richieste scadute senza essere saldate, richieste annullate o rifiutate, pagamenti in euro non conclusi,
        programmati e rate non eseguiti. Nessuna di queste righe ha mosso KY.
    </p>
</div>

{{-- Linguette per esito: seguono il periodo scelto --}}
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
    <a href="{{ route('admin.failed-payments.index', array_filter(array_merge($filters, ['outcome' => null]))) }}"
       class="chip {{ $filters['outcome'] === '' ? 'success' : '' }}" style="text-decoration:none;">
        Tutti · {{ $totalInPeriod }}
    </a>
    @foreach(\App\Models\FailedPaymentAttempt::OUTCOME_LABELS as $key => $label)
        <a href="{{ route('admin.failed-payments.index', array_filter(array_merge($filters, ['outcome' => $key]))) }}"
           class="chip {{ $filters['outcome'] === $key ? 'success' : '' }}" style="text-decoration:none;">
            {{ $label }} · {{ (int) ($countsByOutcome[$key] ?? 0) }}
        </a>
    @endforeach
</div>

<form method="GET" action="{{ route('admin.failed-payments.index') }}" id="fp-filters" style="margin-bottom:10px;">
    <input type="hidden" name="outcome" value="{{ $filters['outcome'] }}">
    <div class="card card-pad" style="padding:10px 16px;">
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
            <div style="flex:1 1 220px;">
                <label style="{{ $lbl }}">Cerca conto, azienda o causale</label>
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Nome, numero di conto, causale…" style="{{ $inp }}width:100%;">
            </div>
            <div>
                <label style="{{ $lbl }}">Motivo</label>
                <select name="reason" onchange="this.form.submit()" style="{{ $inp }}min-width:200px;">
                    <option value="">Tutti i motivi</option>
                    @foreach(\App\Models\FailedPaymentAttempt::REASON_CODE_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['reason'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Valuta</label>
                <select name="currency" onchange="this.form.submit()" style="{{ $inp }}">
                    <option value="">Tutte</option>
                    <option value="KY" @selected($filters['currency'] === 'KY')>KY</option>
                    <option value="EUR" @selected($filters['currency'] === 'EUR')>Euro</option>
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Da</label>
                <input type="date" name="from" value="{{ $filters['from'] }}" onchange="this.form.submit()" style="{{ $inp }}">
            </div>
            <div>
                <label style="{{ $lbl }}">A</label>
                <input type="date" name="to" value="{{ $filters['to'] }}" onchange="this.form.submit()" style="{{ $inp }}">
            </div>
            <button type="submit" class="cta" style="align-self:flex-end;">Filtra</button>
            @if(array_filter($filters))
                <a href="{{ route('admin.failed-payments.index') }}"
                   style="padding:7px 14px;border-radius:8px;font-size:13px;background:var(--danger-soft);color:var(--danger);border:1px solid #fecdd3;text-decoration:none;font-weight:600;align-self:flex-end;">
                    Azzera filtri
                </a>
            @endif
            <span style="margin-left:auto;align-self:flex-end;font-size:13px;color:var(--ink-muted);">{{ $attempts->total() }} risultati</span>
        </div>
    </div>
</form>

<section class="card light-card">
    <div class="table-scroll">
    <table class="transactions-table">
        <thead>
            <tr>
                <th>Quando</th>
                <th>Esito</th>
                <th>Doveva pagare</th>
                <th>Doveva incassare</th>
                <th style="text-align:right;">Importo</th>
                <th>Tipo</th>
                <th>Motivo</th>
            </tr>
        </thead>
        <tbody>
            @forelse($attempts as $attempt)
                <tr>
                    <td style="white-space:nowrap;font-size:12px;">
                        <div style="font-weight:600;">{{ $attempt->occurred_at->format('d/m/Y') }}</div>
                        <div style="color:var(--ink-muted);">{{ $attempt->occurred_at->format('H:i:s') }}</div>
                    </td>
                    <td>
                        <span class="chip {{ $outcomeChip[$attempt->outcome] ?? '' }}" style="font-size:11px;white-space:nowrap;">{{ $attempt->outcomeLabel() }}</span>
                    </td>
                    <td style="font-size:13px;">
                        @if($attempt->fromAccount)
                            <a href="{{ route('admin.accounts.show', $attempt->fromAccount) }}" style="font-weight:600;color:inherit;">{{ $attempt->fromAccount->display_name }}</a>
                            <div style="color:var(--ink-muted);font-size:11px;">{{ $attempt->fromAccount->account_number }}</div>
                        @else
                            <span style="color:var(--ink-muted);">{{ $attempt->from_account_id ? 'Conto #' . $attempt->from_account_id . ' (eliminato)' : 'Non indicato' }}</span>
                        @endif
                    </td>
                    <td style="font-size:13px;">
                        @if($attempt->toAccount)
                            <a href="{{ route('admin.accounts.show', $attempt->toAccount) }}" style="font-weight:600;color:inherit;">{{ $attempt->toAccount->display_name }}</a>
                            <div style="color:var(--ink-muted);font-size:11px;">{{ $attempt->toAccount->account_number }}</div>
                        @elseif($attempt->isEuro())
                            <span style="color:var(--ink-muted);">Circuito (pagamento in euro)</span>
                        @else
                            <span style="color:var(--ink-muted);">{{ $attempt->to_account_id ? 'Conto #' . $attempt->to_account_id . ' (eliminato)' : '—' }}</span>
                        @endif
                    </td>
                    <td style="text-align:right;white-space:nowrap;font-weight:700;">{{ $attempt->amountLabel() }}</td>
                    <td style="font-size:12px;">
                        <div>{{ $attempt->channelLabel() }}</div>
                        @if($attempt->description)
                            <div style="color:var(--ink-muted);font-size:11px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $attempt->description }}">{{ $attempt->description }}</div>
                        @endif
                    </td>
                    <td style="font-size:12px;max-width:340px;">
                        {{ $attempt->reasonLabel() }}
                        @if($attempt->user)
                            <div style="color:var(--ink-muted);font-size:11px;">Operatore: {{ $attempt->user->name }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="subtle" style="text-align:center;padding:32px;">Nessun pagamento non riuscito con i filtri applicati.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>

    <div style="padding:16px 0 4px;">
        {{ $attempts->links() }}
    </div>
</section>
@endsection
