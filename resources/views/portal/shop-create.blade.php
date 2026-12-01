@extends('layouts.portal')

@section('content')
<x-shop.styles />
<section class="page-intro--row page-intro">
    <span class="eyebrow">{{ $editingListing ? 'Modifica prodotto' : 'Nuovo prodotto' }}</span>
    <h2>{{ $editingListing ? 'Modifica: ' . $editingListing->title : 'Pubblica nello shop' }}</h2>
    <p>Inserisci le informazioni del prodotto o servizio che vuoi offrire nel circuito KMoney.</p>
</section>

{{-- 12/08/2026: mancava margin:0 auto — il form restava ancorato a sinistra
     invece di centrarsi come admin/listing-create.blade.php (che usa
     "max-width:760px;margin:0 auto;"). Bug segnalato da Laura. --}}
<div style="max-width:720px;margin:0 auto;">
<section class="card light-card">
    @if($errors->any())
    <div style="background:var(--danger-soft);border:1px solid var(--danger-line);border-radius:10px;padding:14px 18px;margin-bottom:20px;">
        @foreach($errors->all() as $error)
            <p style="color:var(--danger);font-size:14px;margin:2px 0;">• {{ $error }}</p>
        @endforeach
    </div>
    @endif

    <form method="POST"
          action="{{ $editingListing ? route('portal.shop.update', $editingListing) : route('portal.shop.store') }}"
          enctype="multipart/form-data">
        @csrf
        @if($editingListing) @method('PUT') @endif

        <div class="field-grid" style="grid-template-columns:1fr;gap:18px;">

            {{-- ── Azienda proprietaria ─────────────────────────────────────
                 08/09/2026, segnalato dai colleghi di Laura: un prodotto
                 caricato sotto l'azienda sbagliata non si poteva spostare,
                 andava cancellato e rifatto (foto comprese). Il selettore
                 arriva solo a chi ha accesso al backoffice — $companies e'
                 null per tutti gli altri, vedi ListingController::edit() — e
                 solo in modifica: in creazione il prodotto nasce sotto
                 l'azienda di chi pubblica, e per conto di un'altra c'e'
                 "Nuovo prodotto per conto azienda". --}}
            @if($editingListing && $companies)
            <div>
                <label class="field-label">Azienda proprietaria *</label>
                <select name="company_id" id="listing-company-select" required class="field-input"
                        onchange="applyPortalKyRules()">
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}"
                            @selected((int) old('company_id', $editingListing->company_id) === (int) $company->id)>{{ $company->name }}</option>
                    @endforeach
                </select>
                <small style="color:var(--ink-muted);font-size:12px;display:block;margin-top:5px;line-height:1.45;">
                    Cambiandola, il prodotto passa a quell'azienda: da quel momento comparira' nel suo
                    negozio e gli ordini futuri arriveranno sul suo conto. Gli ordini gia' fatti restano
                    dove sono. Se l'azienda scelta ha il saldo negativo, il mix pagamento qui sotto si
                    blocca al 100% KY.
                </small>
            </div>
            @endif

            <div>
                <label class="field-label">Titolo prodotto / servizio *</label>
                <input type="text" name="title" value="{{ old('title', $editingListing?->title) }}"
                    required maxlength="160" placeholder="es. Consulenza SEO mensile"
                    class="field-input">
            </div>

            <div>
                <label class="field-label">Descrizione *</label>
                <textarea name="description" required maxlength="2000" rows="5"
                    placeholder="Descrivi il prodotto/servizio in dettaglio: cosa include, modalità di erogazione, eventuali prerequisiti..."
                    class="field-input" style="resize:vertical;">{{ old('description', $editingListing?->description) }}</textarea>
                <small style="color:var(--ink-muted);font-size:12px;">Massimo 2000 caratteri</small>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div>
                    <label class="field-label">Categoria *</label>
                    <select name="category" id="category-select" required class="field-input">
                        @foreach($categories as $cat)
                            <option value="{{ $cat->slug }}" @selected(old('category', $editingListing?->category) === $cat->slug)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label">Sotto-categoria <span style="font-weight:400;color:var(--text-muted);">(facoltativa)</span></label>
                    <select name="subcategory" id="subcategory-select" class="field-input">
                        <option value="">— Nessuna —</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">Prezzo totale (KY) *</label>
                    {{-- 12/08/2026: price_ky è salvato in centesimi (vedi ky_to_cents()
                         in validateListing()), ma qui mancavano step="0.01" e ky_input()
                         per il precompilamento — l'input, di fatto un numero intero,
                         scartava la virgola digitata (es. "17,00" diventava "1700") e in
                         modifica mostrava il valore grezzo in centesimi invece che in KY.
                         Bug segnalato da Laura il 12/08. --}}
                    <input type="number" name="price_ky" min="0.01" max="99999.99" step="0.01"
                        value="{{ old('price_ky', $editingListing ? ky_input($editingListing->price_ky) : '') }}"
                        required placeholder="es. 10.00" class="field-input">
                    <div style="font-size:11px;color:var(--text-muted);margin-top:4px;">
                        Il prezzo in KY rappresenta il valore totale dell'offerta.
                    </div>
                </div>
                <div>
                    <label class="field-label">Mix pagamento KY/EUR *</label>

                    @php
                        // Ordine di visualizzazione invertito (2026-07-30, richiesta di Laura):
                        // dal 100% KY fino allo 0% KY (100% EUR), invece che dallo 0% al 100%.
                        $allowed = array_reverse($allowedKyPercentages ?? \App\Models\Listing::KY_PERCENTAGES);
                        $required = $requiredKyPercentage ?? null;
                        $currentPct = old('ky_percentage', $editingListing?->ky_percentage ?? 100);
                    @endphp

                    @if($required !== null)
                        {{-- Forzato: saldo negativo --}}
                        <input type="hidden" name="ky_percentage" value="100">
                        <div style="background:var(--warning-soft);border:1px solid var(--warning-line);border-radius:8px;padding:10px 14px;font-size:13px;color:var(--warning);">
                            <strong>100% KY obbligatorio</strong> — il tuo saldo reale è
                            {{-- available_balance è in centesimi: number_format() diretto lo mostrava
                                 grezzo (senza /100), stesso bug ×100 del 24/07. --}}
                            <strong>{{ ky_format($currentAccount->available_balance) }} KY</strong>
                            (negativo). Devi incassare KY per recuperare il saldo prima di poter offrire un mix EUR.<br>
                            <span style="font-size:12px;opacity:.8;">Nota: il saldo "Disponibile" che vedi in dashboard include l'eventuale fido/massimale concesso, ma il saldo reale del circuito è negativo.</span>
                        </div>
                    @else
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            @foreach($allowed as $pct)
                                @php
                                    $eur = 100 - $pct;
                                    $label = $pct === 100 ? '100% KY' : ($pct === 0 ? '100% EUR' : "{$pct}% KY + {$eur}% EUR");
                                @endphp
                                <label style="cursor:pointer;">
                                    <input type="radio" name="ky_percentage" value="{{ $pct }}"
                                        {{ (int)$currentPct === $pct ? 'checked' : '' }}
                                        style="display:none;" class="ky-pct-radio">
                                    <span class="ky-pct-btn"
                                        style="display:inline-block;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;
                                               border:2px solid var(--line-strong);cursor:pointer;transition:all .15s;
                                               {{ (int)$currentPct === $pct ? 'background:var(--primary);color:#fff;border-color:var(--primary);' : 'background:var(--surface);color:var(--ink);' }}">
                                        {{ $label }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        {{-- Riempito dal JS quando l'azienda scelta col selettore qui
                             sopra e' in debito (companyKyRules), stesso meccanismo di
                             admin/listing-create.blade.php. --}}
                        <div id="portal-ky-pct-forced-msg" style="display:none;margin-top:8px;background:var(--warning-soft);border:1px solid var(--warning-line);border-radius:8px;padding:10px 14px;font-size:13px;color:var(--warning);"></div>
                        <div style="font-size:11px;color:var(--ink-muted);margin-top:6px;">
                            La quota in euro l'acquirente la paga dalla pagina dell'ordine, con i metodi che hai
                            configurato (carta, PayPal o bonifico): quei soldi arrivano sul tuo conto, il circuito
                            non li intermedia. In KY il circuito ti accredita solo la parte in KY.
                        </div>
                    @endif
                </div>
            </div>

            <div>
                <label class="field-label">Disponibilità *</label>
                @php
                    $stockMode = old('stock_mode', $editingListing?->hasLimitedStock() ? 'limited' : 'unlimited');
                @endphp
                <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;">
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px;">
                        <input type="radio" name="stock_mode" value="unlimited" {{ $stockMode === 'unlimited' ? 'checked' : '' }}
                            onchange="document.getElementById('stock-quantity-field').style.display='none'">
                        Illimitata (servizio o prodotto sempre disponibile)
                    </label>
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px;">
                        <input type="radio" name="stock_mode" value="limited" {{ $stockMode === 'limited' ? 'checked' : '' }}
                            onchange="document.getElementById('stock-quantity-field').style.display='block'">
                        Scorta limitata
                    </label>
                </div>
                <div id="stock-quantity-field" style="margin-top:10px;{{ $stockMode === 'limited' ? '' : 'display:none;' }}">
                    <input type="number" name="stock_quantity" min="0" max="999999"
                        value="{{ old('stock_quantity', $editingListing?->stock_quantity) }}"
                        placeholder="es. 20" class="field-input" style="max-width:160px;">
                    <div style="font-size:11px;color:var(--text-muted);margin-top:4px;">
                        Il prodotto risulta "Esaurito" quando arriva a 0 e non è più acquistabile finché non lo aggiorni.
                    </div>
                </div>
            </div>

            <div>
                <label class="field-label">Tipo di consegna / erogazione *</label>
                @php
                    $deliveryType = old('delivery_type', $editingListing?->delivery_type ?? \App\Models\Listing::DELIVERY_TYPE_SERVIZIO);
                @endphp
                <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;">
                    @foreach(\App\Models\Listing::DELIVERY_TYPES as $typeValue => $typeLabel)
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px;">
                        <input type="radio" name="delivery_type" value="{{ $typeValue }}" {{ $deliveryType === $typeValue ? 'checked' : '' }}
                            onchange="document.getElementById('shipping-cost-field').style.display = this.value === 'spedizione' ? 'block' : 'none'; document.getElementById('pickup-address-note').style.display = this.value === 'ritiro' ? 'block' : 'none';">
                        {{ $typeLabel }}
                    </label>
                    @endforeach
                </div>
                @php
                    $sedeVenditore = ($editingListing?->company ?? $currentAccount?->company)?->pickupAddressLabel();
                @endphp
                <div id="pickup-address-note" style="margin-top:10px;font-size:12px;{{ $deliveryType === \App\Models\Listing::DELIVERY_TYPE_RITIRO ? '' : 'display:none;' }}">
                    @if($sedeVenditore)
                        <div style="color:var(--text-muted);">I clienti vedranno questo indirizzo di ritiro, preso dal profilo azienda: <strong>{{ $sedeVenditore }}</strong>. Usa la nota qui sotto per orari o istruzioni.</div>
                    @else
                        <div style="padding:8px 12px;border-radius:8px;background:#fef3c7;border:1px solid #fde68a;color:#92400e;">
                            ⚠ Nel profilo azienda manca l'indirizzo: i clienti non sapranno dove ritirare. <a href="{{ route('portal.profile.edit') }}" target="_blank" rel="noopener">Completa il profilo</a>.
                        </div>
                    @endif
                </div>
                <div id="shipping-cost-field" style="margin-top:10px;{{ $deliveryType === \App\Models\Listing::DELIVERY_TYPE_SPEDIZIONE ? '' : 'display:none;' }}">
                    <label class="field-label" style="font-size:12px;">Costo di spedizione (KY, opzionale)</label>
                    <input type="number" name="shipping_cost" min="0" max="99999.99" step="0.01"
                        value="{{ old('shipping_cost', $editingListing?->shipping_cost ? ky_input($editingListing->shipping_cost) : '') }}"
                        placeholder="es. 5.00 (lascia vuoto se gratuita)" class="field-input" style="max-width:220px;">
                    <div style="font-size:11px;color:var(--text-muted);margin-top:4px;">
                        Si aggiunge al prezzo del prodotto seguendo lo stesso mix KY/EUR scelto sopra. Il cliente dovrà avere un indirizzo di spedizione compilato nel proprio profilo per poter acquistare.
                    </div>
                </div>
            </div>

            <div>
                <label class="field-label">Nota consegna / erogazione</label>
                <input type="text" name="delivery_note" maxlength="120"
                    value="{{ old('delivery_note', $editingListing?->delivery_note) }}"
                    placeholder="es. Consegna in 48h, ritiro in via X, link della call..." class="field-input">
            </div>

            {{-- Campo "Scadenza offerta" nascosto su richiesta di Laura (2026-07-30).
                 Resta un input hidden (invece di rimuovere del tutto il dato) cosi'
                 un'eventuale scadenza gia' impostata su un prodotto esistente non
                 viene azzerata al salvataggio del form di modifica. --}}
            <input type="hidden" name="expires_at"
                value="{{ old('expires_at', $editingListing?->expires_at?->format('Y-m-d')) }}">

            <div>
                <label class="field-label">Contatto diretto (email o telefono)</label>
                <input type="text" name="contact_info" maxlength="200"
                    value="{{ old('contact_info', $editingListing?->contact_info) }}"
                    placeholder="es. commerciale@azienda.it o +39 320 ..." class="field-input">
                <small style="color:var(--ink-muted);font-size:12px;">Visibile agli utenti del circuito interessati al prodotto</small>
            </div>

            {{-- ── Immagini ────────────────────────────────────────────────── --}}
            <div>
                <label class="field-label">Foto prodotto</label>

                {{-- Immagini esistenti (solo in modifica) --}}
                @if($editingListing && $editingListing->image_urls)
                <div id="existing-images" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                    @foreach($editingListing->images as $path)
                    <div class="img-thumb" style="position:relative;">
                        <img src="{{ Storage::disk('public')->url($path) }}"
                            alt="Immagine prodotto"
                            style="width:90px;height:90px;object-fit:cover;border-radius:8px;display:block;">
                        {{-- 12/08/2026: NON usare un <form> qui — era annidato dentro il form
                             principale di modifica prodotto (form-in-form, HTML non valido).
                             Il browser scartava il tag <form> interno ma manteneva i suoi campi
                             (incluso @method('DELETE')) come figli del form esterno, che quindi
                             si ritrovava con due input "_method" (PUT e DELETE): vince l'ultimo,
                             quindi "Salva modifiche" inviava DELETE invece di PUT verso lo stesso
                             URL /shop/{listing} → eliminava il prodotto invece di aggiornarlo.
                             Bug segnalato da Laura. Ora il bottone pilota un form indipendente,
                             fuori dal form principale (vedi fine pagina). --}}
                        <button type="button"
                            onclick="deleteListingImage('{{ $path }}')"
                            style="position:absolute;top:3px;right:3px;background:rgba(0,0,0,.55);color:#fff;border:none;border-radius:50%;
                                   width:20px;height:20px;font-size:13px;line-height:1;cursor:pointer;">×</button>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Carica nuove immagini --}}
                <input type="file" id="new-images-input" name="images[]" multiple accept="image/jpeg,image/png,image/webp"
                    class="field-input" style="padding:8px;">
                <small style="color:var(--ink-muted);font-size:12px;">
                    Massimo 6 immagini · JPG, PNG, WebP · max 3 MB ciascuna
                </small>

                {{-- 12/08/2026: anteprima delle immagini appena scelte — prima si vedeva
                     solo il nome del file (minuscolo, accanto al pulsante "Scegli i
                     file"), facile non notarlo e pensare che il caricamento non fosse
                     andato a buon fine. Bug segnalato da Laura. --}}
                <div id="new-images-preview" style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;"></div>
            </div>

            {{-- ── Varianti (2026-08-25, fase D) ────────────────────────────
                 Le combinazioni si appendono a un prodotto che esiste gia', per
                 questo vivono in una pagina loro e non in questo form. Ma e' qui
                 che uno le cerca — segnalato da Laura il 25/08, che le cercava
                 nel form di modifica. In creazione si dice solo dove saranno. --}}
            @if($editingListing)
            <div style="margin-top:10px;padding:14px 16px;border:1px solid var(--line);border-radius:10px;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;">
                <div>
                    <div style="font-size:13.5px;font-weight:700;color:var(--ink);">Taglie, colori, formati</div>
                    <div class="subtle" style="font-size:12.5px;margin-top:3px;">
                        @if($editingListing->has_variants)
                            Questo prodotto ha già delle varianti: prezzi e giacenze si gestiscono da lì.
                        @else
                            Vendi questo prodotto in più versioni? Puoi creare le combinazioni e dare a ognuna prezzo e giacenza.
                        @endif
                        <br>Le modifiche fatte qui sopra vengono salvate prima di aprire le varianti.
                    </div>
                </div>
                {{-- 08/09/2026, segnalato dai colleghi di Laura: qui c'era un
                     <a href>, e chi aveva appena cambiato il titolo lo perdeva
                     uscendo dal form — tornava a un prodotto con le varianti
                     nuove e il titolo vecchio. Ora questo pulsante manda QUESTO
                     form: ListingController::update() salva tutto e poi rimanda
                     alle varianti (campo `dopo_salvataggio`).

                     type="button" e non type="submit" DI PROPOSITO: l'invio da
                     tastiera (Enter dentro un campo di testo) sceglie il primo
                     pulsante di submit del form, che qui sarebbe questo — chi
                     preme Enter sul titolo si ritroverebbe nelle varianti senza
                     averlo chiesto. Cosi' invece Enter continua a fare "Salva
                     modifiche", e la validazione del browser resta in mezzo
                     grazie a requestSubmit(). --}}
                <input type="hidden" name="dopo_salvataggio" id="dopo-salvataggio" value="">
                <button type="button" class="btn-outline" style="white-space:nowrap;"
                        onclick="vaiAlleVarianti(this)">
                    {{ $editingListing->has_variants ? 'Salva e gestisci varianti' : 'Salva e aggiungi varianti' }}
                </button>
            </div>
            @else
            <p class="subtle" style="font-size:12.5px;line-height:1.55;margin:14px 0 0;">
                <strong>Taglie, colori o formati?</strong> Si aggiungono dopo aver salvato il prodotto,
                dal pulsante «Varianti» che troverai qui e in «I miei prodotti».
            </p>
            @endif

            {{-- ── Pulsante submit ─────────────────────────────────────────── --}}
            <div style="display:flex;gap:12px;justify-content:flex-end;padding-top:8px;">
                <a href="{{ route('portal.shop') }}" class="btn-outline">Annulla</a>
                <button type="submit" class="cta">
                    {{ $editingListing ? 'Salva modifiche' : 'Pubblica prodotto' }}
                </button>
            </div>

        </div>
    </form>

    {{-- Form indipendente per l'eliminazione di una singola immagine — DEVE
         restare fuori dal form di modifica prodotto qui sopra, vedi commento
         12/08/2026 nel blocco "Immagini". --}}
    @if($editingListing)
    <form id="delete-image-form" method="POST"
          action="{{ route('portal.shop.image.destroy', $editingListing) }}" style="display:none;">
        @csrf
        @method('DELETE')
        <input type="hidden" name="path" id="delete-image-path">
    </form>
    @endif
</section>
</div>

@push('scripts')
<script>
function deleteListingImage(path) {
    if (!confirm('Eliminare questa immagine?')) return;
    document.getElementById('delete-image-path').value = path;
    document.getElementById('delete-image-form').submit();
}
// Sotto-categoria dipendente dalla categoria scelta (2026-08-12): niente
// ricarica pagina, la lista sotto-categorie per ogni categoria arriva già
// pronta dal server (solo quelle attive + l'eventuale sotto-categoria già
// assegnata al prodotto, vedi ListingController::categoryFormOptions()).
(function() {
    var subcategoriesBySlug = @json($subcategoriesBySlug ?? []);
    var selectedCategory = @json(old('category', $editingListing?->category));
    var selectedSubcategory = @json(old('subcategory', $editingListing?->subcategory));

    var categorySelect = document.getElementById('category-select');
    var subcategorySelect = document.getElementById('subcategory-select');

    function renderSubcategories(categorySlug, preselect) {
        var options = subcategoriesBySlug[categorySlug] || [];
        subcategorySelect.innerHTML = '';

        var empty = document.createElement('option');
        empty.value = '';
        empty.textContent = '— Nessuna —';
        subcategorySelect.appendChild(empty);

        options.forEach(function(opt) {
            var el = document.createElement('option');
            el.value = opt.slug;
            el.textContent = opt.name;
            if (preselect && opt.slug === preselect) {
                el.selected = true;
            }
            subcategorySelect.appendChild(el);
        });

        // Disattiva la select se la categoria non ha sotto-categorie.
        subcategorySelect.disabled = options.length === 0;
    }

    renderSubcategories(categorySelect.value || selectedCategory, selectedSubcategory);

    categorySelect.addEventListener('change', function() {
        renderSubcategories(this.value, null);
    });
})();

// Anteprima immagini appena scelte (12/08/2026, vedi commento nel markup sopra):
// il campo file nativo mostra solo il nome del file in piccolo, qui invece
// mostriamo delle miniature reali cliccando "Scegli i file", cosi' si vede
// subito cosa si sta per pubblicare.
(function() {
    var input = document.getElementById('new-images-input');
    var preview = document.getElementById('new-images-preview');
    if (!input || !preview) return;

    var currentUrls = [];

    function clearPreview() {
        currentUrls.forEach(function(url) { URL.revokeObjectURL(url); });
        currentUrls = [];
        preview.innerHTML = '';
    }

    input.addEventListener('change', function() {
        clearPreview();

        var files = Array.from(input.files || []);
        files.forEach(function(file) {
            if (!file.type.startsWith('image/')) return;

            var url = URL.createObjectURL(file);
            currentUrls.push(url);

            var thumb = document.createElement('div');
            thumb.className = 'img-thumb';
            thumb.style.position = 'relative';

            var img = document.createElement('img');
            img.src = url;
            img.alt = file.name;
            img.title = file.name;
            img.style.cssText = 'width:90px;height:90px;object-fit:cover;border-radius:8px;display:block;';

            thumb.appendChild(img);
            preview.appendChild(thumb);
        });
    });
})();

// "Salva e gestisci varianti": marca la destinazione e manda il form di
// modifica.
//
// La validita' si controlla PRIMA di marcare la destinazione: se un campo
// obbligatorio e' vuoto il browser lo segnala e il campo nascosto resta vuoto,
// altrimenti chi corregge e poi preme "Salva modifiche" si ritroverebbe nelle
// varianti per una destinazione decisa un minuto prima.
function vaiAlleVarianti(bottone) {
    var form = bottone.form || bottone.closest('form');
    if (!form) return;

    if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
        return;
    }

    document.getElementById('dopo-salvataggio').value = 'varianti';

    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
    } else {
        form.submit();
    }
}

// Regole KY dell'azienda scelta nel selettore (solo modifica lato backoffice,
// vedi ListingController::edit()): un'azienda col saldo negativo puo' vendere
// solo al 100% KY, e va detto PRIMA dell'invio invece di far scoprire dopo
// "Il valore selezionato per ky percentage non e' valido.". Stesso meccanismo
// di admin/listing-create.blade.php.
var portalCompanyKyRules = @json($companyKyRules ?? []);

function applyPortalKyRules() {
    var select = document.getElementById('listing-company-select');
    var msgBox = document.getElementById('portal-ky-pct-forced-msg');
    if (!select || !msgBox) return;

    var rules = select.value ? portalCompanyKyRules[select.value] : null;
    var forced = !!(rules && rules.required);

    document.querySelectorAll('.ky-pct-radio').forEach(function(radio) {
        var btn = radio.nextElementSibling;
        radio.disabled = forced && radio.value !== '100';
        if (forced) {
            radio.checked = radio.value === '100';
        }
        var attivo = radio.checked;
        btn.style.background = attivo ? 'var(--primary)' : 'var(--surface)';
        btn.style.color = attivo ? '#fff' : 'var(--ink)';
        btn.style.borderColor = attivo ? 'var(--primary)' : 'var(--line-strong)';
        btn.style.opacity = radio.disabled ? '.45' : '1';
        btn.style.cursor = radio.disabled ? 'not-allowed' : 'pointer';
    });

    msgBox.textContent = forced ? rules.message : '';
    msgBox.style.display = forced ? 'block' : 'none';
}

applyPortalKyRules();

// Toggle radio button stile pill per il selettore KY/EUR
document.querySelectorAll('.ky-pct-radio').forEach(function(radio) {
    radio.addEventListener('change', function() {
        document.querySelectorAll('.ky-pct-btn').forEach(function(btn) {
            btn.style.background = 'var(--card)';
            btn.style.color = 'var(--text)';
            btn.style.borderColor = 'var(--border)';
        });
        if (this.checked) {
            var btn = this.nextElementSibling;
            btn.style.background = 'var(--primary)';
            btn.style.color = '#fff';
            btn.style.borderColor = 'var(--primary)';
        }
    });
});
</script>
@endpush

@endsection
