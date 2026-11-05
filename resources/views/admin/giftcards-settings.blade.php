@extends('layouts.portal')

@section('content')
@include('admin.partials.giftcards-tabs', ['tab' => 'opzioni'])
@php
    use App\Services\GiftCards\GiftCardSettings as S;
    $eur = fn (?int $c) => $c === null ? '—' : number_format($c / 100, 2, ',', '.');
    $usaPremi = old('_token') !== null ? (bool) old('use_rewards') : S::useRewards();
    $etichette = [
        'use_rewards' => 'Usa i premi', 'low_balance_cents' => 'Soglia saldo basso (centesimi)',
        'quiet_minutes' => 'Silenzio fra avvisi (minuti)', 'reconcile_days' => 'Giorni di riconciliazione',
    ];
@endphp

@if(! $tabellaOk)
<div class="notice" style="margin-bottom:16px;">
    La tabella delle opzioni non esiste ancora su questo database: finché non esegui lo script SQL <code>migrazione_prod_2026-11-04_gift_card_opzioni.sql</code> valgono i valori del <code>.env</code> e il salvataggio è disattivato.
</div>
@endif

<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head"><div><span class="eyebrow">Opzioni</span><h3 class="section-title">Come lavorano le gift card</h3></div></div>

    <form method="POST" action="{{ route('admin.giftcards.settings.save') }}" style="display:grid;gap:18px;max-width:720px;">
        @csrf

        <div>
            <label style="display:flex;gap:10px;align-items:center;font-weight:700;">
                <input type="checkbox" name="use_rewards" value="1" @checked($usaPremi)> Usa i premi del fornitore per pagare gli acquisti
            </label>
            <div class="table-muted" style="font-size:12.5px;margin-top:4px;">
                Acceso: ogni acquisto a taglio fisso copre il costo con i premi disponibili (fino al costo intero), quindi escono meno euro.
                Spento: i premi si accumulano. Le card a importo variabile non usano mai i premi.
                @if(S::eModificata('use_rewards')) <strong>Modificata dal pannello.</strong> @else Valore del .env. @endif
            </div>
            @if(! S::useRewards())
            <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-top:6px;">
                <input type="checkbox" name="conferma_premi" value="1"> Confermo: se lo accendo, i prossimi acquisti consumeranno i premi.
            </label>
            @endif
        </div>

        <div class="field">
            <label>Soglia di saldo basso presso il fornitore (euro)</label>
            <input type="text" name="low_balance_eur" inputmode="decimal" value="{{ old('low_balance_eur', number_format(S::lowBalanceCents() / 100, 2, '.', '')) }}">
            <div class="table-muted" style="font-size:12.5px;margin-top:4px;">Sotto questa cifra scatta l'avviso agli admin e il saldo diventa rosso. {{ S::eModificata('low_balance_cents') ? 'Modificata dal pannello.' : 'Valore del .env.' }}</div>
        </div>

        <div class="field">
            <label>Silenzio fra due avvisi uguali (minuti)</label>
            <input type="text" name="quiet_minutes" inputmode="numeric" value="{{ old('quiet_minutes', S::quietMinutes()) }}">
            <div class="table-muted" style="font-size:12.5px;margin-top:4px;">Da 5 a 10080. Lo stesso problema non ripete l'email prima di questo tempo. {{ S::eModificata('quiet_minutes') ? 'Modificata dal pannello.' : 'Valore del .env.' }}</div>
        </div>

        <div class="field">
            <label>Giorni indietro della riconciliazione notturna</label>
            <input type="text" name="reconcile_days" inputmode="numeric" value="{{ old('reconcile_days', S::reconcileDays()) }}">
            <div class="table-muted" style="font-size:12.5px;margin-top:4px;">Da 3 a 90. Quanti giorni di transazioni si confrontano con quelle del fornitore. {{ S::eModificata('reconcile_days') ? 'Modificata dal pannello.' : 'Valore del .env.' }}</div>
        </div>

        <div><button type="submit" class="cta" @disabled(! $tabellaOk)>Salva le opzioni</button></div>
    </form>
</section>

<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head"><div><span class="eyebrow">Solo lettura</span><h3 class="section-title">Regole fisse (si cambiano dal .env)</h3></div></div>
    <div class="table-scroll">
        <table class="admin-table">
            <tbody>
                <tr><th>Azienda venditrice</th><td>{{ $venditore?->name ?? 'NON IMPOSTATA' }} @if($venditore) (id {{ $venditore->id }}) @endif</td></tr>
                <tr><th>Categoria shop</th><td>{{ config('giftcards.category_slug') ?: 'scelta al momento di pubblicare' }}</td></tr>
                <tr><th>Prezzo</th><td>{{ config('giftcards.pricing.ky_per_eur') }} KY per euro di valore nominale + ricarico {{ config('giftcards.pricing.margin_percent') }}%</td></tr>
                <tr><th>Importi variabili</th><td>multipli di € {{ $eur((int) config('giftcards.variable_step_cents')) }}</td></tr>
                <tr><th>Pagamento</th><td>100% KY, nessun cashback né punti agenti, nessun annullo dopo la consegna</td></tr>
                @foreach($fornitori as $f)
                <tr><th>Fornitore</th><td>{{ $f['label'] }} · {{ $f['env'] === 'live' ? 'PRODUZIONE' : 'prova (sandbox)' }} · {{ $f['ok'] ? 'chiavi presenti' : 'NON configurato' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="table-muted" style="margin-top:10px;font-size:12px;">Il prezzo e il venditore non si cambiano da qui perché toccano subito tutte le card in vendita.</div>
</section>

<section class="card light-card">
    <div class="section-head"><div><span class="eyebrow">Tracciabilità</span><h3 class="section-title">Storico delle modifiche</h3></div></div>
    @if($storico->isEmpty())
        <p class="table-muted">Nessuna opzione modificata dal pannello.</p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Quando</th><th>Chi</th><th>Opzione</th><th>Prima</th><th>Dopo</th></tr></thead>
            <tbody>
            @foreach($storico as $e)
                @php
                    $c = is_array($e->context) ? $e->context : [];
                    $k = $c['key'] ?? '';
                    $fmt = fn ($v) => is_bool($v) ? ($v ? 'sì' : 'no') : ($k === 'low_balance_cents' ? '€ ' . $eur((int) $v) : (string) $v);
                @endphp
                <tr>
                    <td style="white-space:nowrap;">{{ $e->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $e->actor?->name ?? '—' }}</td>
                    <td>{{ $etichette[$k] ?? $k }}</td>
                    <td>{{ $fmt($c['from'] ?? '') }}</td>
                    <td><strong>{{ $fmt($c['to'] ?? '') }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endsection
