@extends('layouts.portal')

{{--
    Esporta / importa prodotti in formato WooCommerce (05/11/2026).
    Vedi ListingCsvController. Serve sia al venditore (i suoi prodotti) sia al
    backoffice (sceglie l'azienda). Niente sincronizzazione: il file si porta
    a mano, e la tabella "Da riallineare" dice cosa e' cambiato dall'ultimo.
--}}

@section('content')
@if(session('portal_success'))
    <div class="alert-banner success">{{ session('portal_success') }}</div>
@endif
@if(session('portal_error'))
    <div class="alert-banner error">{{ session('portal_error') }}</div>
@endif
@if($errors->any())
    <div class="alert-banner error">{{ $errors->first() }}</div>
@endif
@if(session('csv_errors'))
    <section class="card light-card" style="margin-bottom:16px;">
        <div class="section-title" style="font-size:1rem;">Righe non importate</div>
        <ul style="margin:8px 0 0 18px;">
            @foreach(session('csv_errors') as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </section>
@endif

@if($admin)
<section class="card light-card" style="margin-bottom:16px;">
    <form method="GET" action="{{ $urls['index'] }}" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
        <div style="min-width:260px;flex:1;">
            <label for="company_id"><strong>Azienda</strong></label>
            <select name="company_id" id="company_id" style="width:100%;">
                <option value="">— scegli —</option>
                @foreach($companies as $c)
                    <option value="{{ $c->id }}" @selected($company && $company->id === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="cta">Apri</button>
    </form>
</section>

@unless($company)
<section class="card light-card" style="margin-bottom:16px;">
    <div class="section-title">Esporta tutte le aziende</div>
    <p style="margin:6px 0 12px;">Un solo file con i prodotti di tutte le aziende, oppure di una sola categoria. Per importare un file serve invece scegliere l'azienda qui sopra.</p>
    <form method="GET" action="{{ $urls['export_base'] }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
        <input type="hidden" name="tutte" value="1">
        <div style="min-width:240px;">
            <label for="categoria_tutte"><strong>Categoria</strong></label>
            <select name="categoria" id="categoria_tutte" style="width:100%;">
                <option value="">Tutte le categorie</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->slug }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="cta">Scarica</button>
        <button type="submit" name="solo_modificati" value="1" class="cta secondary">Solo da riallineare</button>
    </form>
</section>
@endunless
@endif

@if($company)

@if(isset($plan) && $plan)
    {{-- ── Anteprima dell'import ─────────────────────────────────────────── --}}
    <section class="card light-card" style="margin-bottom:16px;">
        <div class="section-title">Anteprima import — {{ $company->name }}</div>
        <p style="margin:6px 0 12px;">
            <strong>{{ $plan['counts']['create'] }}</strong> nuovi ·
            <strong>{{ $plan['counts']['update'] }}</strong> da aggiornare ·
            <strong>{{ $plan['counts']['same'] }}</strong> già uguali ·
            <strong style="color:var(--danger);">{{ $plan['counts']['error'] }}</strong> con errori (non verranno importati).
            Non è stato ancora salvato nulla.
        </p>

        <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:.9rem;">
            <thead>
                <tr style="text-align:left;border-bottom:1px solid var(--border, #ddd);">
                    <th style="padding:6px 8px;">Riga</th>
                    <th style="padding:6px 8px;">Prodotto</th>
                    <th style="padding:6px 8px;">Esito</th>
                    <th style="padding:6px 8px;">Prezzo</th>
                    <th style="padding:6px 8px;">% KY</th>
                    <th style="padding:6px 8px;">Cosa cambia / note</th>
                </tr>
            </thead>
            <tbody>
            @foreach(array_slice($plan['items'], 0, 300) as $it)
                <tr style="border-bottom:1px solid var(--border, #eee);vertical-align:top;">
                    <td style="padding:6px 8px;">{{ $it['line'] }}</td>
                    <td style="padding:6px 8px;">{{ $it['title'] }}@if($it['sku'])<br><small>{{ $it['sku'] }}</small>@endif</td>
                    <td style="padding:6px 8px;white-space:nowrap;">
                        @switch($it['action'])
                            @case('create') <strong style="color:var(--success);">Nuovo</strong> @break
                            @case('update') <strong style="color:var(--warning);">Aggiorna</strong> @break
                            @case('same') Già uguale @break
                            @default <strong style="color:var(--danger);">Errore</strong>
                        @endswitch
                    </td>
                    <td style="padding:6px 8px;white-space:nowrap;">
                        @if(! empty($it['data']['price_ky'])){{ number_format($it['data']['price_ky'] / 100, 2, ',', '.') }}@if($it['variants']) <small>(da)</small>@endif @else — @endif
                    </td>
                    <td style="padding:6px 8px;">{{ $it['data']['ky_percentage'] ?? '—' }}@if(isset($it['data']['ky_percentage']))%@endif</td>
                    <td style="padding:6px 8px;">
                        @foreach($it['errors'] as $e)<div style="color:var(--danger);">{{ $e }}</div>@endforeach
                        @foreach($it['diff'] as $d)<div>{{ $d }}</div>@endforeach
                        @foreach($it['warnings'] as $w)<div style="color:var(--warning);">⚠ {{ $w }}</div>@endforeach
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if(count($plan['items']) > 300)
            <p style="margin-top:8px;"><small>Mostrate le prime 300 righe su {{ count($plan['items']) }}.</small></p>
        @endif

        @if($plan['counts']['create'] + $plan['counts']['update'] > 0)
        <form method="POST" action="{{ $urls['import'] }}" style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">
            @csrf
            @if($admin)<input type="hidden" name="company_id" value="{{ $company->id }}">@endif
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="default_category" value="{{ $opts['default_category'] }}">
            <input type="hidden" name="default_percentage" value="{{ $opts['default_percentage'] }}">
            <input type="hidden" name="images" value="{{ $opts['images'] ? 1 : 0 }}">
            <button type="submit" class="cta">Conferma e importa</button>
            <a class="cta secondary" href="{{ $urls['index'] }}{{ $admin ? '?company_id=' . $company->id : '' }}">Annulla</a>
        </form>
        @else
        <p style="margin-top:12px;"><a class="cta secondary" href="{{ $urls['index'] }}{{ $admin ? '?company_id=' . $company->id : '' }}">Torna indietro</a></p>
        @endif
    </section>
@else

    {{-- ── Esporta ───────────────────────────────────────────────────────── --}}
    <section class="card light-card" style="margin-bottom:16px;">
        <div class="section-title">Esporta — {{ $company->name }}</div>
        <p style="margin:6px 0 12px;">
            Un file CSV nel formato di WooCommerce, con la percentuale pagabile in KY di ogni prodotto.
            Lo importi in WooCommerce da <em>Prodotti › Importa</em> (la percentuale va nel campo
            <code>_kmoney_ky_percentage</code>) e nell'altro portale (ksm). Il prezzo è il prezzo base: le offerte della settimana non escono.
        </p>
        <form method="GET" action="{{ $urls['export_base'] }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
            @if($admin)<input type="hidden" name="company_id" value="{{ $company->id }}">@endif
            <div style="min-width:220px;">
                <label for="categoria"><strong>Categoria</strong></label>
                <select name="categoria" id="categoria" style="width:100%;">
                    <option value="">Tutte le categorie</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->slug }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="cta">Scarica ({{ $total }} prodotti)</button>
            <button type="submit" name="solo_modificati" value="1" class="cta secondary">Solo da riallineare ({{ count($changed) }})</button>
        </form>
    </section>

    {{-- ── Da riallineare ────────────────────────────────────────────────── --}}
    <section class="card light-card" style="margin-bottom:16px;">
        <div class="section-title">Da riallineare sugli altri portali</div>
        @if(count($changed) === 0)
            <p style="margin:6px 0 0;">Nessuna differenza: prezzi, giacenze e percentuali sono uguali all'ultimo file.</p>
        @else
            <p style="margin:6px 0 12px;">Prodotti mai esportati o cambiati (prezzo, giacenza, percentuale KY) dall'ultimo file esportato o importato.</p>
            <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:.9rem;">
                <tbody>
                @foreach(array_slice($changed, 0, 200) as $row)
                    <tr style="border-bottom:1px solid var(--border, #eee);vertical-align:top;">
                        <td style="padding:6px 8px;"><a href="{{ route('portal.shop.show', $row['listing']) }}">{{ $row['listing']->title }}</a></td>
                        <td style="padding:6px 8px;">
                            @foreach($row['diff'] as $d)<div @if($row['never']) style="opacity:.7" @endif>{{ $d }}</div>@endforeach
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @if(count($changed) > 200)<p><small>Mostrati i primi 200 su {{ count($changed) }}.</small></p>@endif
        @endif
    </section>

    {{-- ── Importa ───────────────────────────────────────────────────────── --}}
    <section class="card light-card" style="margin-bottom:16px;">
        <div class="section-title">Importa da WooCommerce</div>
        <p style="margin:6px 0 12px;">
            Carica il CSV esportato da WooCommerce (<em>Prodotti › Esporta</em>), anche in italiano. Prima ti mostro cosa cambierebbe, poi confermi.
            I prodotti già presenti si riconoscono dallo SKU (o dal file esportato da qui) e vengono aggiornati; gli altri sono creati. Le varianti si importano
            solo se attributi e valori esistono già fra quelli del sito.
        </p>
        <form method="POST" action="{{ $urls['analyze'] }}" enctype="multipart/form-data" style="display:grid;gap:12px;max-width:560px;">
            @csrf
            @if($admin)<input type="hidden" name="company_id" value="{{ $company->id }}">@endif
            <div>
                <label for="csv"><strong>File CSV</strong> (max 5 MB, 1000 righe)</label>
                <input type="file" name="csv" id="csv" accept=".csv,text/csv,text/plain" required>
            </div>
            <div>
                <label for="default_category"><strong>Categoria se non riconosciuta</strong></label>
                <select name="default_category" id="default_category" required style="width:100%;">
                    @foreach($categories as $cat)
                        <option value="{{ $cat->slug }}" @selected(old('default_category') === $cat->slug)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="default_percentage"><strong>% pagabile in KY se il file non la indica</strong></label>
                <select name="default_percentage" id="default_percentage" style="width:100%;">
                    <option value="">La più alta consentita al conto</option>
                    @foreach([25, 50, 75, 100] as $p)
                        <option value="{{ $p }}" @selected((int) old('default_percentage') === $p)>{{ $p }}%</option>
                    @endforeach
                </select>
            </div>
            <label style="display:flex;gap:8px;align-items:center;">
                <input type="checkbox" name="images" value="1" checked>
                Scarica le immagini dai link del file (max 6 per prodotto)
            </label>
            <div><button type="submit" class="cta">Controlla il file</button></div>
        </form>
    </section>
@endif

@endif
@endsection
