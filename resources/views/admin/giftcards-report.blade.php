@extends('layouts.portal')

@section('page-actions')
<a class="cta secondary" href="{{ route('admin.giftcards.report.csv', $queryCsv) }}">&#11015; Esporta CSV (filtri attuali)</a>
@endsection

@section('content')
@include('admin.partials.giftcards-tabs', ['tab' => 'report'])
@php
    $eur = fn (?int $c) => $c === null ? '—' : number_format($c / 100, 2, ',', '.');
    $t = $r['t'];
    $pillOrdine = [
        'pending' => ['warn', 'In attesa del fornitore'], 'reserved' => ['warn', 'Prenotata'], 'completed' => ['success', 'Consegnata'],
        'failed' => ['danger', 'Fallita, rimborso da fare'], 'refunded' => ['info', 'Rimborsata'],
    ];
    $pct = fn (int $a, int $b) => $b > 0 ? number_format($a / $b * 100, 2, ',', '') . '%' : '—';
    $maxGiorno = max(1, collect($r['giorni'])->max('nominale') ?? 1);
@endphp

{{-- ── Filtri ──────────────────────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:18px;">
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
        @foreach($scorciatoie as $nome => $p)
            <a class="cta {{ $f['da'] === $p['da'] && $f['a'] === $p['a'] ? '' : 'secondary' }}" style="padding:5px 12px;"
               href="{{ route('admin.giftcards.report', array_merge(request()->except('page', 'da', 'a'), $p)) }}">{{ $nome }}</a>
        @endforeach
    </div>

    <form method="get" action="{{ route('admin.giftcards.report') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
        <div class="field"><label>Dal</label><input type="date" name="da" value="{{ $f['da'] }}"></div>
        <div class="field"><label>Al</label><input type="date" name="a" value="{{ $f['a'] }}"></div>
        <div class="field">
            <label>Stato</label>
            <select name="stato">
                @foreach(['tutti' => 'Tutti', 'consegnate' => 'Consegnate', 'aperte' => 'Da seguire (in attesa / fallite)', 'rimborsate' => 'Rimborsate'] as $k => $lab)
                    <option value="{{ $k }}" @selected($f['stato'] === $k)>{{ $lab }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="min-width:200px;">
            <label>Card</label>
            <select name="card">
                <option value="">Tutte</option>
                @foreach($carte as $c)
                    <option value="{{ $c->id }}" @selected($f['card'] === $c->id)>{{ $c->name() }} ({{ $c->external_code }})</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label>Margine</label>
            <select name="margine">
                <option value="">Tutti</option>
                <option value="discount" @selected($f['margine'] === 'discount')>Sconto</option>
                <option value="reward" @selected($f['margine'] === 'reward')>Premi</option>
            </select>
        </div>
        <div class="field">
            <label>IVA</label>
            <select name="iva">
                <option value="">Tutte</option>
                <option value="MPV" @selected($f['iva'] === 'MPV')>Multiuso (MPV)</option>
                <option value="SPV" @selected($f['iva'] === 'SPV')>Monouso (SPV)</option>
            </select>
        </div>
        <div class="field" style="min-width:200px;">
            <label>Cliente, email, n. ordine</label>
            <input type="text" name="q" value="{{ $f['q'] }}" placeholder="es. rossi, ORD-000112, a681fff6">
        </div>
        <button type="submit" class="cta">Applica</button>
        <a class="cta secondary" href="{{ route('admin.giftcards.report') }}">Reset</a>
    </form>
    <div class="table-muted" style="margin-top:10px;font-size:12px;">
        Periodo: <strong>{{ \Illuminate\Support\Carbon::parse($f['da'])->format('d/m/Y') }}</strong> – <strong>{{ \Illuminate\Support\Carbon::parse($f['a'])->format('d/m/Y') }}</strong>,
        in base alla data dell'acquisto. {{ $t['totale'] }} acquisti trovati.
    </div>
</section>

{{-- ── Numeri chiave ───────────────────────────────────────────────────── --}}
<section class="grid-cards" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));margin-bottom:18px;">
    <article class="stat-card"><div class="eyebrow">Card consegnate</div><div class="section-title">{{ $t['consegnate'] }}</div>
        <div class="table-muted" style="font-size:12px;">valore nominale € {{ $eur($t['nominale']) }}</div></article>
    <article class="stat-card"><div class="eyebrow">KY incassati</div><div class="section-title">{{ ky_format($t['ky']) }}</div>
        <div class="table-muted" style="font-size:12px;">pagati dai clienti</div></article>
    <article class="stat-card"><div class="eyebrow">Costo presso il fornitore</div><div class="section-title">€ {{ $eur($t['costo']) }}</div>
        <div class="table-muted" style="font-size:12px;">euro usciti</div></article>
    <article class="stat-card"><div class="eyebrow">Sconto ottenuto</div><div class="section-title">€ {{ $eur($t['sconto']) }}</div>
        <div class="table-muted" style="font-size:12px;">nominale − costo</div></article>
    <article class="stat-card"><div class="eyebrow">Premi guadagnati</div><div class="section-title" style="color:var(--success);">€ {{ $eur($t['premi']) }}</div>
        <div class="table-muted" style="font-size:12px;">usati: € {{ $eur($t['premi_usati']) }}</div></article>
    <article class="stat-card"><div class="eyebrow">Guadagno (margine)</div><div class="section-title" style="color:var(--success);">€ {{ $eur($t['margine']) }}</div>
        <div class="table-muted" style="font-size:12px;">{{ $pct($t['margine'], $t['nominale']) }} del nominale</div></article>
    <article class="stat-card"><div class="eyebrow">IVA nel valore</div><div class="section-title">€ {{ $eur($t['iva']) }}</div>
        <div class="table-muted" style="font-size:12px;">card monouso (SPV)</div></article>
    <article class="stat-card"><div class="eyebrow">Rimborsate</div><div class="section-title">{{ $t['rimborsate'] }}</div>
        <div class="table-muted" style="font-size:12px;">{{ ky_format($t['ky_rimborsati']) }} KY restituiti</div></article>
    <article class="stat-card"><div class="eyebrow">Da seguire</div><div class="section-title" style="{{ $t['aperte'] > 0 ? 'color:var(--danger);' : '' }}">{{ $t['aperte'] }}</div>
        <div class="table-muted" style="font-size:12px;">{{ ky_format($t['ky_aperti']) }} KY in sospeso</div></article>
</section>
<div class="table-muted" style="font-size:12px;margin:-6px 0 18px;">
    Guadagno = sconto sul valore nominale + premi guadagnati. I premi non sono euro sul conto: restano in un saldo presso il fornitore.
    I numeri vengono dalla foto salvata alla consegna di ogni card, non si ricalcolano.
</div>

@if($t['consegnate'] > 0)
{{-- ── Per giorno ──────────────────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head"><div><span class="eyebrow">Andamento</span><h3 class="section-title">Per giorno</h3></div></div>
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Giorno</th><th>Card</th><th>Valore venduto</th><th style="min-width:160px;"></th><th>Costo</th><th>Premi</th><th>Guadagno</th></tr></thead>
            <tbody>
            @foreach($r['giorni'] as $g => $d)
                <tr>
                    <td style="white-space:nowrap;">{{ \Illuminate\Support\Carbon::parse($g)->format('d/m/Y') }}</td>
                    <td>{{ $d['n'] }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($d['nominale']) }}</td>
                    <td><div style="background:var(--accent,#0f766e);height:8px;border-radius:4px;width:{{ max(2, (int) round($d['nominale'] / $maxGiorno * 100)) }}%;"></div></td>
                    <td style="white-space:nowrap;">€ {{ $eur($d['costo']) }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($d['premi']) }}</td>
                    <td style="white-space:nowrap;"><strong>€ {{ $eur($d['margine']) }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- ── Per card ────────────────────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head"><div><span class="eyebrow">Classifica</span><h3 class="section-title">Per card (dalla più redditizia)</h3></div></div>
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Card</th><th>Vendute</th><th>Valore venduto</th><th>KY</th><th>Costo</th><th>Premi</th><th>Guadagno</th><th>% sul nominale</th></tr></thead>
            <tbody>
            @foreach($r['carte'] as $id => $c)
                <tr>
                    <td><a href="{{ route('admin.giftcards.report', array_merge(request()->except('page'), ['card' => $id])) }}">{{ $c['nome'] }}</a>
                        <div class="table-muted" style="font-size:11.5px;">{{ $c['codice'] }}</div></td>
                    <td>{{ $c['n'] }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($c['nominale']) }}</td>
                    <td style="white-space:nowrap;">{{ ky_format($c['ky']) }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($c['costo']) }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($c['premi']) }}</td>
                    <td style="white-space:nowrap;"><strong>€ {{ $eur($c['margine']) }}</strong></td>
                    <td>{{ $pct($c['margine'], $c['nominale']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- ── IVA e tipo di margine ───────────────────────────────────────────── --}}
<section class="card light-card" style="margin-bottom:18px;">
    <div class="section-head"><div><span class="eyebrow">Fiscale e margine</span><h3 class="section-title">Per tipo di IVA e di margine</h3></div></div>
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Tipo</th><th>Card</th><th>Valore venduto</th><th>Costo</th><th>Premi</th><th>Guadagno</th><th>IVA nel valore</th></tr></thead>
            <tbody>
            @foreach($r['iva'] as $v)
                <tr>
                    <td>IVA: {{ $v['tipo'] === 'SPV' ? 'monouso (SPV)' : ($v['tipo'] === 'MPV' ? 'multiuso (MPV)' : '—') }}@if($v['aliquota'] > 0) · {{ rtrim(rtrim(number_format($v['aliquota'] / 100, 2, ',', ''), '0'), ',') }}%@endif</td>
                    <td>{{ $v['n'] }}</td><td>€ {{ $eur($v['nominale']) }}</td><td>€ {{ $eur($v['costo']) }}</td>
                    <td>€ {{ $eur($v['premi']) }}</td><td><strong>€ {{ $eur($v['margine']) }}</strong></td><td>€ {{ $eur($v['iva']) }}</td>
                </tr>
            @endforeach
            @foreach($r['tipi'] as $k => $v)
                <tr>
                    <td>Margine: {{ $k === 'discount' ? 'sconto' : ($k === 'reward' ? 'premi' : '—') }}</td>
                    <td>{{ $v['n'] }}</td><td>€ {{ $eur($v['nominale']) }}</td><td>€ {{ $eur($v['costo']) }}</td>
                    <td>€ {{ $eur($v['premi']) }}</td><td><strong>€ {{ $eur($v['margine']) }}</strong></td><td>—</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="table-muted" style="margin-top:10px;font-size:12px;">L'emissione delle fatture resta a KMoney: qui l'IVA è solo la quota contenuta nel valore delle card monouso.</div>
</section>
@endif

{{-- ── Dettaglio ───────────────────────────────────────────────────────── --}}
<section class="card light-card">
    <div class="section-head">
        <div><span class="eyebrow">Tracciabilità</span><h3 class="section-title">Ogni acquisto</h3></div>
        <span class="pill">{{ $ordini->total() }} risultati</span>
    </div>
    @if($ordini->isEmpty())
        <p class="table-muted">Nessun acquisto con questi filtri.</p>
    @else
    <div class="table-scroll">
        <table class="admin-table">
            <thead><tr><th>Data</th><th>Cliente</th><th>Card</th><th>Ordine fornitore</th><th>Nominale</th><th>KY</th><th>Costo</th><th>Premi</th><th>Guadagno</th><th>Stato</th></tr></thead>
            <tbody>
            @foreach($ordini as $o)
                @php [$cls, $lab] = $pillOrdine[$o->status] ?? ['info', $o->status]; @endphp
                <tr>
                    <td style="white-space:nowrap;"><a href="{{ route('admin.giftcards.order', $o) }}">{{ $o->created_at->format('d/m/Y H:i') }}</a></td>
                    <td>{{ $o->order?->buyerUser?->name ?? '—' }}</td>
                    <td>{{ $o->product?->name() ?? '—' }}</td>
                    <td style="white-space:nowrap;">{{ $o->external_order_number ?? '—' }}</td>
                    <td style="white-space:nowrap;">€ {{ $eur($o->amount_cents) }}</td>
                    <td style="white-space:nowrap;">{{ ky_format((int) $o->ky_charged_cents) }}</td>
                    <td style="white-space:nowrap;">{{ $o->cost_cents !== null ? '€ ' . $eur($o->cost_cents) : '—' }}</td>
                    <td style="white-space:nowrap;">{{ $o->reward_earned_cents !== null ? '€ ' . $eur($o->reward_earned_cents) : '—' }}</td>
                    <td style="white-space:nowrap;"><strong>{{ $o->marginCents() !== null ? '€ ' . $eur($o->marginCents()) : '—' }}</strong></td>
                    <td><span class="pill {{ $cls }}">{{ $lab }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div style="margin-top:14px;">{{ $ordini->links() }}</div>
    @endif
    <div class="table-muted" style="margin-top:10px;font-size:12px;">Il codice delle card non compare mai in questo report né nel CSV.</div>
</section>
@endsection
