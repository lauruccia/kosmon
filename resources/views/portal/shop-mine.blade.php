@extends('layouts.portal')

{{--
    "I miei prodotti" (2026-08-12): elenco dedicato dei prodotti della PROPRIA
    azienda, in qualunque stato (attivo/sospeso/bozza/scaduto). A differenza
    dello shop pubblico (portal.shop), qui non compaiono MAI prodotti di
    altre aziende — serve a chi pubblica prodotti per ritrovarli e
    verificarli senza scorrere l'intero catalogo del circuito.
    Vedi ListingController::mine().
--}}

@section('content')
<x-shop.styles />
@if(session('portal_success'))
    <div class="alert-banner success">{{ session('portal_success') }}</div>
@endif
@if(session('portal_error'))
    <div class="alert-banner error">{{ session('portal_error') }}</div>
@endif

<div style="margin-bottom:16px;">
    <a href="{{ route('portal.shop') }}" class="shop-back-link">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
        Torna allo shop
    </a>
    <a href="{{ route('portal.shop.csv.index') }}" class="shop-back-link" style="margin-left:16px;">Esporta / importa (WooCommerce)</a>
</div>

<section class="card light-card shop-toolbar-card">
    <form method="GET" action="{{ route('portal.shop.mine') }}" class="shop-toolbar">
        <div class="shop-toolbar-field shop-toolbar-field--grow">
            <label>Cerca</label>
            <div class="shop-search-input">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                <input type="text" name="q" value="{{ $searchQuery }}" placeholder="Titolo prodotto...">
            </div>
        </div>
        <div class="shop-toolbar-field" style="min-width:180px;">
            <label>Stato</label>
            <select name="status" class="km-select" data-no-search>
                <option value="">Tutti gli stati</option>
                @foreach($statuses as $s)
                    <option value="{{ $s }}" @selected($statusFilter === $s)>{{ \App\Models\Listing::statusLabel($s) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="cta">Filtra</button>
        @if($searchQuery || $statusFilter !== '')
            <a href="{{ route('portal.shop.mine') }}" class="cta secondary">✕ Reset</a>
        @endif
        <div class="shop-toolbar-actions">
            @if(auth()->user()->canAccessMarketplace() && auth()->user()->company?->isInDirectory())
                <a class="cta" href="{{ route('portal.shop.create') }}" style="white-space:nowrap;">Pubblica un nuovo prodotto</a>
            @endif
        </div>
    </form>
</section>

{{-- Selezione manuale per l'export CSV (formato WooCommerce). I checkbox stanno dentro le schede e puntano a questo
     form con l'attributo form="csv-sel": le schede hanno gia' i loro form, e i form non si annidano. --}}
<form id="csv-sel" method="POST" action="{{ url('/shop/i-miei-prodotti/csv/esporta') }}" style="display:none;">@csrf</form>
@if($listings->count() > 0)
<div style="margin-top:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
    <label style="display:flex;gap:6px;align-items:center;cursor:pointer;"><input type="checkbox" id="csv-all"> Seleziona tutti in questa pagina</label>
    <button type="submit" form="csv-sel" id="csv-go" class="cta secondary" disabled>Esporta selezionati (CSV)</button>
    <span class="subtle" id="csv-count" style="font-size:12px;"></span>
</div>
@endif

<div class="catalog-grid" style="margin-top:18px;">
    @forelse($listings as $listing)
    {{-- Qui il prezzo mostrato e' quello di LISTINO, non quello effettivo:
         questa e' la pagina del venditore, e il venditore deve vedere il
         prezzo che ha impostato lui, non quello scontato dall'offerta. Per lo
         stesso motivo niente badge "-X%" e niente "100% KY": al loro posto c'e'
         il badge di stato, che qui e' l'informazione che conta davvero. --}}
    <x-shop.product-card
        :listing="$listing"
        :href="$listing->status === 'active' ? route('portal.shop.show', $listing) : null"
        :price="$listing->price_ky"
        :old-price="null"
        :mix-label="$listing->ky_percentage !== 100 ? $listing->ky_badge_label : null"
        :mix-style="$listing->ky_badge_color"
        :inactive="$listing->status !== 'active'"
        :show-offer="false"
        :show-full-ky="false"
        :status-badge="['status' => $listing->status, 'label' => \App\Models\Listing::statusLabel($listing->status)]">

        <x-slot:meta>
            <span class="chip">{{ $listing->category_label }}</span>
            <span class="subtle" style="font-size:12px;">{{ $listing->views_count }} visualizzazioni</span>
        </x-slot:meta>

        <x-slot:extra>
            <label style="display:flex;gap:6px;align-items:center;font-size:12px;cursor:pointer;margin-bottom:4px;">
                <input type="checkbox" class="csv-pick" name="ids[]" value="{{ $listing->id }}" form="csv-sel"> Seleziona per l'export
            </label>
            <div class="subtle" style="font-size:12px;">
                {{ $listing->stock_label }}
                @if($listing->expires_at) · scade il {{ $listing->expires_at->locale('it')->isoFormat('D MMM YYYY') }} @endif
            </div>
        </x-slot:extra>

        <x-slot:actions>
            <a href="{{ route('portal.shop.edit', $listing) }}" class="cta secondary" style="flex:1;text-align:center;">Modifica</a>
            {{-- Varianti (2026-08-25, fase D): taglie, colori, formati. --}}
            <a href="{{ route('portal.shop.variants', $listing) }}" class="cta secondary" style="flex:1;text-align:center;">
                Varianti{{ $listing->has_variants ? ' ✓' : '' }}
            </a>
            @if(in_array($listing->status, ['active', 'suspended'], true))
            <form method="POST" action="{{ route('portal.shop.status', $listing) }}" style="flex:1;">
                @csrf
                <input type="hidden" name="status" value="{{ $listing->status === 'active' ? 'suspended' : 'active' }}">
                <button type="submit" class="cta secondary" style="width:100%;">{{ $listing->status === 'active' ? 'Sospendi' : 'Riattiva' }}</button>
            </form>
            @endif
            <form method="POST" action="{{ route('portal.shop.destroy', $listing) }}" onsubmit="return confirm('Rimuovere definitivamente questo prodotto dallo shop?')" style="flex:1;">
                @csrf @method('DELETE')
                <button type="submit" class="cta secondary shop-danger-btn" style="width:100%;">Elimina</button>
            </form>
        </x-slot:actions>
    </x-shop.product-card>
    @empty
    <x-shop.empty :message="($searchQuery || $statusFilter !== '')
        ? 'Nessun prodotto trovato con questi filtri.'
        : 'Non hai ancora pubblicato nessun prodotto nello shop.'">
        @if($searchQuery || $statusFilter !== '')
            <a href="{{ route('portal.shop.mine') }}" class="cta secondary" style="margin-top:6px;display:inline-block;">Rimuovi filtri</a>
        @elseif(auth()->user()->canAccessMarketplace() && auth()->user()->company?->isInDirectory())
            <a href="{{ route('portal.shop.create') }}" class="cta" style="margin-top:6px;display:inline-block;">Pubblica il primo prodotto</a>
        @endif
    </x-shop.empty>
    @endforelse
</div>

@if($listings->hasPages())
<div style="margin-top:24px;display:flex;justify-content:center;">
    {{ $listings->appends(request()->query())->links() }}
</div>
@endif

<script>
(function () {
    var all = document.getElementById('csv-all'), go = document.getElementById('csv-go'), cnt = document.getElementById('csv-count');
    var picks = Array.prototype.slice.call(document.querySelectorAll('.csv-pick'));
    if (!go || !picks.length) return;
    function refresh() {
        var n = picks.filter(function (c) { return c.checked; }).length;
        go.disabled = n === 0;
        if (cnt) cnt.textContent = n ? n + ' selezionati' : 'Spunta i prodotti da esportare.';
        if (all) all.checked = n === picks.length;
    }
    picks.forEach(function (c) { c.addEventListener('change', refresh); });
    if (all) all.addEventListener('change', function () { picks.forEach(function (c) { c.checked = all.checked; }); refresh(); });
    refresh();
})();
</script>

@endsection
