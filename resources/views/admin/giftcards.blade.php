@extends('layouts.portal')

@section('page-actions')
<form method="POST" action="{{ route('admin.giftcards.sync') }}" style="display:inline;">
    @csrf
    <button type="submit" class="cta secondary">&#8635; Sincronizza il catalogo</button>
</form>
@endsection

@section('content')
@include('admin.partials.giftcards-tabs', ['tab' => 'catalogo'])
@php
    $eur = fn (?int $c) => $c === null ? '—' : number_format($c / 100, 2, ',', '.');
    $pillStato = [
        'draft' => ['warn', 'Bozza'], 'published' => ['success', 'In vendita'], 'unavailable' => ['danger', 'Non più nel catalogo'],
    ];
    $pillOrdine = [
        'awaiting_payment' => ['warn', 'In attesa del pagamento in euro'], 'pending' => ['warn', 'In attesa del fornitore'], 'reserved' => ['warn', 'Prenotata'], 'completed' => ['success', 'Consegnata'],
        'failed' => ['danger', 'Fallita, rimborso da fare'], 'refunded' => ['info', 'Rimborsata'],
    ];
@endphp

{{-- ── Fornitori e saldo ─────────────────────────────────────────────── --}}
<section class="grid-cards" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr));margin-bottom:16px;">
    @foreach($fornitori as $f)
    @php
        $soglia = \App\Services\GiftCards\GiftCardSettings::lowBalanceCents();
        $basso = $f['saldo']['cents'] !== null && $f['saldo']['cents'] < $soglia;
    @endphp
    <article class="stat-card">
        <div class="eyebrow">{{ $f['label'] }} · {{ $f['env'] === 'live' ? 'PRODUZIONE' : 'prova (sandbox)' }}</div>
        <div class="section-title" style="{{ $basso ? 'color:var(--danger);' : '' }}">€ {{ $eur($f['saldo']['cents']) }}</div>
        <div class="table-muted" style="font-size:12px;margin-top:4px;">
            euro disponibili presso il fornitore
            @if(! $f['saldo']['live']) · <strong>ultimo saldo noto</strong>@if(! empty($f['saldo']['checked_at'])) ({{ $f['saldo']['checked_at']->format('d/m H:i') }})@endif @endif
        </div>
        <div style="margin-top:6px;"><a href="{{ request()->fullUrlWithQuery(['aggiorna' => 1]) }}" style="font-size:12px;">Aggiorna saldo ora</a></div>
        @if($f['saldo']['error'])
            <div style="font-size:12px;color:var(--danger);margin-top:6px;">{{ $f['saldo']['error'] }}</div>
        @endif
        @if($basso)
            <div style="font-size:12px;color:var(--danger);margin-top:6px;">Sotto la soglia di € {{ $eur($soglia) }}: ricarica il saldo.</div>
        @endif
        @if(($f['saldo']['reserved'] ?? null) !== null && $f['saldo']['reserved'] > 0)
        <div class="table-muted" style="font-size:12px;margin-top:4px;">di cui € {{ $eur($f['saldo']['reserved']) }} riservati a prenotazioni</div>
        @endif
        <div class="table-muted" style="font-size:12px;margin-top:6px;">
            Premi accumulati: <strong>€ {{ $eur($f['saldo']['rewards'] ?? null) }}</strong>
            @if(\App\Services\GiftCards\GiftCardSettings::useRewards()) · usati sugli acquisti @else · non usati (si accumulano) @endif
            @if(! empty($f['saldo']['plan'])) <br>Piano presso il fornitore: <strong>{{ $f['saldo']['plan'] }}</strong> @endif
            @if($f['row']?->last_reconciled_at) <br>Conti riconciliati: {{ $f['row']->last_reconciled_at->format('d/m/Y H:i') }} @endif
        </div>
        <div class="table-muted" style="font-size:11.5px;margin-top:6px;">
            Catalogo aggiornato: {{ $f['row']?->last_synced_at?->format('d/m/Y H:i') ?? 'mai' }}
        </div>
    </article>
    @endforeach
    <article class="stat-card">
        <div class="eyebrow">In vendita</div>
        <div class="section-title" style="color:var(--success);">{{ (int) ($conteggi['published'] ?? 0) }}</div>
    </article>
    <article class="stat-card">
        <div class="eyebrow">Bozze da approvare</div>
        <div class="section-title" style="color:var(--warning);">{{ (int) ($conteggi['draft'] ?? 0) }}</div>
    </article>
    <article class="stat-card">
        <div class="eyebrow">Acquisti da seguire</div>
        <div class="section-title" style="{{ $aperti > 0 ? 'color:var(--danger);' : '' }}">{{ $aperti }}</div>
    </article>
</section>

@if($nascoste > 0)
<div class="notice" style="margin-bottom:16px;">
    Ci sono altre {{ $nascoste }} card importate in un altro ambiente (per esempio la sandbox): non si possono pubblicare con le chiavi di adesso e qui non compaiono.
</div>
@endif

{{-- ── Contabilità del mese ───────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:22px;">
    <div class="section-head">
        <div><span class="eyebrow">Contabilità</span><h3 class="section-title">Card consegnate da inizio mese</h3></div>
    </div>
    @if($contabilita->isEmpty())
        <p class="table-muted">Nessuna card consegnata questo mese.</p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead>
                <tr><th>IVA</th><th>Card</th><th>Valore venduto</th><th>KY incassati</th><th>Costo</th><th>Premi</th><th>Margine</th><th>IVA nel valore</th></tr>
            </thead>
            <tbody>
            @foreach($contabilita as $c)
                <tr>
                    <td>{{ $c['vat_type'] === 'SPV' ? 'Monouso (SPV)' : ($c['vat_type'] === 'MPV' ? 'Multiuso (MPV)' : '—') }} @if($c['vat_rate'] > 0) · {{ rtrim(rtrim(number_format($c['vat_rate'] / 100, 2, ',', ''), '0'), ',') }}% @endif</td>
                    <td>{{ $c['n'] }}</td>
                    <td>€ {{ $eur($c['venduto']) }}</td>
                    <td>{{ ky_format($c['ky']) }}</td>
                    <td>€ {{ $eur($c['costo']) }}</td>
                    <td>€ {{ $eur($c['premi']) }}</td>
                    <td><strong>€ {{ $eur($c['margine']) }}</strong></td>
                    <td>€ {{ $eur($c['iva']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <div class="table-muted" style="margin-top:10px;font-size:12px;">
        Margine = sconto sul valore nominale + premi guadagnati. I premi non sono euro sul conto: restano in un saldo presso il fornitore.
        «IVA nel valore» è la quota di IVA contenuta nel valore della card monouso: l'emissione della fattura resta a KMoney.
    </div>
</section>

{{-- ── Acquisti ──────────────────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:22px;">
    <div class="section-head">
        <div><span class="eyebrow">Acquisti</span><h3 class="section-title">Ultimi 50 acquisti</h3></div>
    </div>

    @if($ordini->isEmpty())
        <p class="table-muted">Nessun acquisto ancora.</p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead>
                <tr><th>Data</th><th>Cliente</th><th>Card</th><th>Importo</th><th>KY</th><th>Costo</th><th>Margine</th><th>Stato</th><th></th></tr>
            </thead>
            <tbody>
            @foreach($ordini as $o)
                @php [$cls, $lab] = $pillOrdine[$o->status] ?? ['info', $o->status]; @endphp
                <tr>
                    <td style="white-space:nowrap;"><a href="{{ route('admin.giftcards.order', $o) }}">{{ $o->created_at->format('d/m/Y H:i') }}</a></td>
                    <td>{{ $o->order?->buyerUser?->name ?? '—' }}</td>
                    <td>{{ $o->product?->name() ?? '—' }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($o->amount_cents) }}</td>
                    <td style="white-space:nowrap;">{{ ky_format((int) $o->ky_charged_cents) }}</td>
                    <td style="white-space:nowrap;">{{ $o->cost_cents !== null ? '€ ' . $eur($o->cost_cents) : '—' }}</td>
                    <td style="white-space:nowrap;">
                        @if($o->marginCents() !== null)
                            € {{ $eur($o->marginCents()) }}
                            <div class="table-muted" style="font-size:11px;">{{ $o->margin_type === 'discount' ? 'sconto' : ($o->margin_type === 'reward' ? 'premi' : '') }}@if($o->reward_used_cents) · premi usati € {{ $eur($o->reward_used_cents) }}@endif</div>
                        @else — @endif
                    </td>
                    <td>
                        <span class="pill {{ $cls }}">{{ $lab }}</span>
                        @if($o->last_error && $o->status !== 'completed')
                            <div class="table-muted" style="font-size:11.5px;margin-top:4px;max-width:340px;word-break:break-word;">{{ \Illuminate\Support\Str::limit($o->last_error, 160) }}</div>
                        @endif
                    </td>
                    <td>
                        @if(in_array($o->status, ['awaiting_payment', 'pending', 'reserved', 'failed'], true))
                        <form method="POST" action="{{ route('admin.giftcards.retry', $o) }}">
                            @csrf
                            <button type="submit" class="cta secondary" style="padding:6px 12px;">Riprova</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <div class="table-muted" style="margin-top:10px;font-size:12px;">
        Il codice delle card non si vede qui: lo vede solo il cliente nella sua pagina e nella mail che riceve.
    </div>
</section>

{{-- ── Catalogo ──────────────────────────────────────────────────────── --}}
<section class="card light-card">
    <div class="section-head">
        <div><span class="eyebrow">Catalogo del fornitore</span><h3 class="section-title">Card</h3></div>
        <span class="pill">{{ $prodotti->total() }} risultati</span>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
        @foreach(['draft' => 'Bozze', 'published' => 'In vendita', 'unavailable' => 'Non più nel catalogo', 'all' => 'Tutte'] as $k => $lab)
            <a class="cta {{ $stato === $k ? '' : 'secondary' }}" style="padding:6px 14px;"
               href="{{ route('admin.giftcards.index', ['stato' => $k, 'q' => $q ?: null]) }}">
                {{ $lab }}@if($k !== 'all') ({{ (int) ($conteggi[$k] ?? 0) }})@endif
            </a>
        @endforeach
    </div>

    <form method="get" action="{{ route('admin.giftcards.index') }}" style="margin-bottom:14px;display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
        <input type="hidden" name="stato" value="{{ $stato }}">
        <div class="field" style="min-width:260px;">
            <label>Cerca per nome o codice</label>
            <input type="text" name="q" value="{{ $q }}" placeholder="es. amazon">
        </div>
        <button type="submit" class="cta secondary">Cerca</button>
        @if($q)<a class="cta secondary" href="{{ route('admin.giftcards.index', ['stato' => $stato]) }}">Reset</a>@endif
    </form>

    @if(! $categoriaFissa)
    <div class="notice" style="margin-bottom:14px;">
        Non c'è una categoria predefinita nel <code>.env</code> (<code>GIFTCARD_CATEGORY_SLUG</code>): scegli qui la categoria dello shop per le card che pubblichi.
        <div class="field" style="max-width:320px;margin-top:8px;">
            <select id="categoria-gift-card">
                @foreach($categorie as $c)
                    <option value="{{ $c->slug }}">{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @endif

    @if(($conteggi['draft'] ?? 0) > 0 && in_array($stato, ['draft', 'all'], true))
    <form method="POST" action="{{ route('admin.giftcards.publish-all') }}" class="notice" style="margin-bottom:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
        @csrf
        @if(! $categoriaFissa)<input type="hidden" name="category" class="categoria-copia" value="{{ $categorie->first()?->slug }}">@endif
        <label style="display:flex;gap:8px;align-items:center;">
            <input type="checkbox" name="conferma" value="1" required>
            Ho controllato i prezzi: metti in vendita tutte le {{ (int) $conteggi['draft'] }} bozze
        </label>
        <button type="submit" class="cta">Pubblica tutte le bozze</button>
    </form>
    @endif

    @if($prodotti->isEmpty())
        <p class="table-muted">
            Nessuna card qui.
            @if(($conteggi->sum() ?? 0) === 0) Premi «Sincronizza il catalogo» per importare quelle del fornitore.@endif
        </p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead>
                <tr><th>Card</th><th>Tipo</th><th>Valore</th><th>Costo per noi</th><th>Margine</th><th>Prezzo in KY</th><th>% in KY / limite</th><th>Stato</th><th></th></tr>
            </thead>
            <tbody>
            @foreach($prodotti as $p)
                @php [$cls, $lab] = $pillStato[$p->status] ?? ['info', $p->status]; @endphp
                <tr>
                    <td>
                        <div style="font-weight:700;">{{ $p->name() }}</div>
                        <div class="table-muted" style="font-size:11.5px;">{{ $p->external_code }}@if($p->vat_type) · {{ $p->vat_type }}@if($p->vat_rate_bp > 0) {{ rtrim(rtrim(number_format($p->vat_rate_bp / 100, 2, ',', ''), '0'), ',') }}%@endif @endif @if($p->barcode_type) · barcode {{ $p->barcode_type }} @endif</div>
                        @php $paesi = (string) $p->country_language; $inItalia = $paesi === '' || preg_match('/(^|[ ,])(IT|EU)_/i', $paesi); @endphp
                        @if(! $inItalia)<div style="font-size:11.5px;color:var(--danger);">Paesi: {{ $paesi }} — non per l'Italia</div>@endif
                    </td>
                    <td>{{ $p->value_is_variable ? 'Importo variabile' : 'Taglio fisso' }}</td>
                    <td style="white-space:nowrap;">
                        @if($p->value_is_variable)
                            da € {{ $eur($p->variable_min_cents) }} a € {{ $eur($p->variable_max_cents) }}
                        @else
                            € {{ $eur($p->face_value_cents) }}
                        @endif
                    </td>
                    <td style="white-space:nowrap;">{{ $p->value_is_variable ? '—' : '€ ' . $eur($p->cost_cents) }}</td>
                    <td style="white-space:nowrap;font-size:12.5px;">
                        @if($p->margin_type === 'discount' && $p->discount_bp)
                            sconto {{ rtrim(rtrim(number_format($p->discount_bp / 100, 2, ',', ''), '0'), ',') }}%
                        @elseif($p->margin_type === 'reward' && $p->reward_bp)
                            premi {{ rtrim(rtrim(number_format($p->reward_bp / 100, 2, ',', ''), '0'), ',') }}%
                        @else — @endif
                    </td>
                    <td style="white-space:nowrap;">
                        @if($p->value_is_variable)
                            da {{ ky_format(\App\Services\GiftCards\GiftCardPricing::kyPriceCents((int) $p->variable_min_cents)) }}
                        @else
                            {{ ky_format((int) $p->ky_price_cents) }}
                        @endif
                    </td>
                    <td style="min-width:210px;">
                        @if(in_array($p->status, ['draft', 'published'], true))
                        <form method="POST" action="{{ route('admin.giftcards.product-settings', $p) }}" style="display:flex;flex-direction:column;gap:5px;font-size:12.5px;">
                            @csrf
                            <label>In KY:
                                <select name="ky_percentage" style="padding:3px 6px;">
                                    @foreach(\App\Models\Listing::KY_PERCENTAGES as $pc)
                                        <option value="{{ $pc }}" @selected($p->kyPercentage() === $pc)>{{ $pc }}%{{ $pc < 100 ? ' + ' . (100 - $pc) . '% € (Stripe)' : '' }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Limite:
                                <input type="number" name="purchase_limit_count" min="1" max="999" value="{{ $p->purchase_limit_count }}" placeholder="∞" style="width:56px;padding:3px 6px;">
                                <select name="purchase_limit_period" style="padding:3px 6px;">
                                    <option value="">nessun limite</option>
                                    @foreach(\App\Models\GiftCardProduct::PERIODS as $k => $nome)
                                        <option value="{{ $k }}" @selected($p->purchase_limit_period === $k)>{{ $nome }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button type="submit" class="cta secondary" style="padding:4px 10px;align-self:flex-start;">Salva</button>
                        </form>
                        @endif
                    </td>
                    <td><span class="pill {{ $cls }}">{{ $lab }}</span></td>
                    <td style="white-space:nowrap;">
                        @if($p->status === 'published')
                            @if($p->listing_id)
                                <a class="cta secondary" style="padding:6px 12px;" href="{{ route('portal.shop.show', $p->listing_id) }}">Vedi</a>
                            @endif
                            <form method="POST" action="{{ route('admin.giftcards.unpublish', $p) }}" style="display:inline;">
                                @csrf
                                <button type="submit" class="cta secondary" style="padding:6px 12px;">Ritira</button>
                            </form>
                        @elseif($p->status === 'draft')
                            <form method="POST" action="{{ route('admin.giftcards.publish', $p) }}" style="display:inline;">
                                @csrf
                                @if(! $categoriaFissa)<input type="hidden" name="category" class="categoria-copia" value="{{ $categorie->first()?->slug }}">@endif
                                <button type="submit" class="cta" style="padding:6px 14px;">Pubblica</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div style="margin-top:14px;">{{ $prodotti->links() }}</div>
    @endif
</section>

@if(! $categoriaFissa)
<script>
(function () {
    var scelta = document.getElementById('categoria-gift-card');
    if (! scelta) { return; }
    function copia() {
        document.querySelectorAll('.categoria-copia').forEach(function (el) { el.value = scelta.value; });
    }
    scelta.addEventListener('change', copia);
    copia();
})();
</script>
@endif

@endsection
