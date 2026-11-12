@extends('layouts.portal')

@section('content')

@auth
<div style="display:flex;align-items:center;justify-content:flex-end;gap:6px;flex-wrap:wrap;font-size:12.5px;color:var(--text-muted);margin-bottom:14px;">
    <span>Stai pagando come <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})</span>
    <form method="POST" action="{{ route('portal.pay-request.switch-user', $pr->token) }}" style="display:inline;margin:0;">
        @csrf
        <button type="submit" style="background:none;border:none;padding:0;margin:0;color:var(--primary);text-decoration:underline;cursor:pointer;font:inherit;">Non sei tu?</button>
    </form>
</div>
@endauth

@if(session('portal_error'))
    <div class="alert alert-error" style="margin-bottom:24px;">{{ session('portal_error') }}</div>
@endif

<div class="portal-grid" style="--grid-cols:2;">

    {{-- Riquadro principale --}}
    <div class="stack">
        @if($pr->isPaid())
            {{-- Già pagata --}}
            <section class="card card-pad" style="text-align:center;">
                <div style="font-size:56px;margin-bottom:12px;">✅</div>
                <h3 style="margin-bottom:8px;">Già pagato</h3>
                @php($returnToShop = $pr->returnUrlAfterPayment())
                @if($returnToShop && session('pay_request_return_to_shop'))
                    {{-- Appena pagato: si torna al negozio da soli. Il meta refresh e'
                         una navigazione, non l'invio di un form, quindi la CSP
                         form-action non lo ferma (vedi PaymentRequestController::pay). --}}
                    @push('head')
                        <meta http-equiv="refresh" content="2;url={{ $returnToShop }}">
                    @endpush
                    <p style="color:var(--text-muted);margin-bottom:24px;">Pagamento eseguito. Ti stiamo riportando al negozio…</p>
                @else
                    <p style="color:var(--text-muted);margin-bottom:24px;">Questa richiesta di pagamento è già stata saldata.</p>
                @endif
                @if($returnToShop)
                    <a href="{{ $returnToShop }}" class="cta">Torna al negozio</a>
                @else
                    <a href="{{ route('portal.dashboard') }}" class="cta">Vai al conto</a>
                @endif
            </section>

        @elseif($pr->isExpired())
            {{-- Scaduta --}}
            <section class="card card-pad" style="text-align:center;">
                <div style="font-size:56px;margin-bottom:12px;">⏰</div>
                <h3 style="margin-bottom:8px;">{{ ($mandateOrder ?? null) ? 'Conferma scaduta' : 'QR scaduto' }}</h3>
                @if($mandateOrder ?? null)
                    <p style="color:var(--text-muted);margin-bottom:24px;">
                        Questa conferma non è più valida e <strong>non è stato addebitato niente</strong>.
                        Torna su {{ $appName ?? 'l\'applicazione' }} e riprova l'acquisto.
                    </p>
                    @if($pr->return_url)
                        <a href="{{ $pr->return_url }}" class="cta">Torna a {{ $appName ?? 'il negozio' }}</a>
                    @endif
                @else
                    <p style="color:var(--text-muted);margin-bottom:24px;">Questo QR non è più valido. Chiedi al commerciante di generarne uno nuovo.</p>
                @endif
                <a href="{{ route('portal.dashboard') }}" class="cta secondary">Vai al conto</a>
            </section>

        @elseif($pr->status === 'cancelled')
            {{-- Annullata --}}
            <section class="card card-pad" style="text-align:center;">
                <div style="font-size:56px;margin-bottom:12px;">🚫</div>
                <h3 style="margin-bottom:8px;">Richiesta annullata</h3>
                <p style="color:var(--text-muted);margin-bottom:24px;">Il commerciante ha annullato questa richiesta di pagamento.</p>
                <a href="{{ route('portal.dashboard') }}" class="cta secondary">Vai al conto</a>
            </section>

        @else
            {{-- Pagabile --}}
            <section class="card card-pad">
                @if($mandateOrder ?? null)
                    {{-- Avviso d'azione, in cima a tutto: chi arriva qui deve capire
                         in un secondo che il pagamento NON e' ancora partito e che
                         tocca a lui, entro quando. --}}
                    <div role="alert" style="background:#fef3c7;border:3px solid #f59e0b;border-radius:12px;padding:16px;margin-bottom:20px;text-align:center;">
                        <div style="font-size:20px;font-weight:800;color:#92400e;margin-bottom:6px;">
                            ⚠️ Serve la tua conferma
                        </div>
                        <div style="font-size:14px;color:#78350f;line-height:1.5;">
                            <strong>Il pagamento non è ancora stato fatto.</strong>
                            Premi <strong>«Conferma e paga»</strong> qui sotto per completare l'acquisto.
                        </div>
                        <div style="margin-top:8px;font-size:15px;font-weight:800;color:#b91c1c;">
                            <span data-countdown>caricamento...</span>
                        </div>
                    </div>
                                    {{-- Un ordine di un'applicazione del circuito. Prima di
                         qualsiasi cifra, l'utente deve sapere DUE cose: chi sta
                         chiedendo, e perché gliela stiamo chiedendo invece di
                         addebitare in automatico come al solito. Senza la
                         seconda, la richiesta sembra un guasto. --}}
                    <div style="background:rgba(109,40,217,.06);border:1px solid rgba(109,40,217,.15);border-radius:10px;padding:14px;margin-bottom:20px;">
                        <div style="font-size:14px;font-weight:700;margin-bottom:6px;">
                            {{ $appName ?? 'Un\'applicazione del circuito' }} chiede di addebitarti questo acquisto
                        </div>
                        <div style="font-size:13px;color:var(--text-muted);line-height:1.6;">
                            {{ $mandateOrder->reasonLabel() }}
                            Per questo te lo stiamo chiedendo invece di pagarlo in un clic.
                        </div>
                    </div>
                @endif

                <div class="k-tag" style="margin-bottom:20px;">{{ ($mandateOrder ?? null) ? 'Conferma acquisto' : 'Riepilogo pagamento' }}</div>

                {{-- Importo in evidenza --}}
                <div style="text-align:center;padding:24px 0;border-bottom:1px solid var(--border);margin-bottom:24px;">
                    <div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">Importo da pagare</div>
                    <div style="font-size:52px;font-weight:800;letter-spacing:-1.5px;line-height:1;">
                        {{ ky_format($pr->amount) }}
                        <span style="font-size:26px;font-weight:600;color:var(--text-muted);">KY</span>
                    </div>
                    @if($pr->description)
                        <div style="margin-top:10px;font-size:14px;color:var(--text-muted);font-style:italic;">"{{ $pr->description }}"</div>
                    @endif
                </div>

                {{-- Da → A --}}
                <div style="display:grid;gap:14px;margin-bottom:28px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px;background:var(--bg-subtle, rgba(0,0,0,.03));border-radius:10px;">
                        <div style="font-size:13px;color:var(--text-muted);">Da (tu)</div>
                        <div style="text-align:right;">
                            <div style="font-size:14px;font-weight:700;">{{ $fromAccount->company?->name ?? $fromAccount->display_name }}</div>
                            <div style="font-size:11px;color:var(--text-muted);font-family:monospace;">{{ $fromAccount->account_number }}</div>
                            <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
                                Disponibile: <strong>{{ ky_format($fromAccount->saldoDisponibile()) }} KY</strong>
                            </div>
                        </div>
                    </div>

                    <div style="text-align:center;font-size:22px;color:var(--text-muted);">↓</div>

                    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px;background:rgba(109,40,217,.06);border-radius:10px;border:1px solid rgba(109,40,217,.15);">
                        <div style="font-size:13px;color:var(--text-muted);">A (commerciante)</div>
                        <div style="text-align:right;">
                            <div style="font-size:14px;font-weight:700;">{{ $pr->toAccount->company?->name ?? $pr->toAccount->display_name }}</div>
                            <div style="font-size:11px;color:var(--text-muted);font-family:monospace;">{{ $pr->toAccount->account_number }}</div>
                        </div>
                    </div>
                </div>

                {{-- Scadenza --}}
                <div style="font-size:12px;color:var(--text-muted);text-align:center;margin-bottom:20px;" id="expiry-note">
                    {{ ($mandateOrder ?? null) ? 'Conferma valida fino alle' : 'QR valido fino alle' }} {{ $pr->expires_at->format('H:i:s') }}
                    (<span id="expiry-countdown">caricamento...</span>)
                </div>

                {{-- Pulsante paga --}}
                @if($fromAccount->saldoDisponibile() >= $pr->amount)
                    <form method="POST" action="{{ route('portal.pay-request.pay', $pr->token) }}" id="pay-form">
                        @csrf

                        @if(($mandateOrder ?? null) && $mandateOrder->mandate?->isActive())
                            {{-- Già spuntata (decisione di Laura, 25/08/2026):
                                 il "un clic e paghi" deve restare un clic, ma il
                                 permesso che si sta dando dev'essere visibile e
                                 togliibile prima di darlo — non scoperto dopo,
                                 nella pagina "App collegate". --}}
                            <label style="display:flex;align-items:flex-start;gap:10px;margin-bottom:16px;font-size:13px;line-height:1.5;cursor:pointer;">
                                <input type="checkbox" name="authorize_seller" value="1" checked style="margin-top:2px;flex:0 0 auto;">
                                <span>
                                    Non chiedermelo più per gli acquisti da
                                    <strong>{{ $pr->toAccount->company?->name ?? $pr->toAccount->display_name }}</strong>
                                    entro il tetto di {{ ky_format($mandateOrder->mandate->max_per_transaction) }} KY.
                                    <span style="color:var(--text-muted);">Puoi tornare indietro quando vuoi da "App collegate".</span>
                                </span>
                            </label>
                        @endif

                        <button
                            type="submit"
                            class="cta"
                            style="width:100%;justify-content:center;font-size:18px;padding:16px;"
                            id="pay-btn"
                            onclick="this.disabled=true;this.textContent='Pagamento in corso...';this.form.submit();"
                        >
                            {{ ($mandateOrder ?? null) ? 'Conferma e paga' : 'Paga' }} {{ ky_format($pr->amount) }} KY {{ ($mandateOrder ?? null) ? '' : 'ora' }}
                        </button>
                    </form>
                    @if($pr->cancel_url)
                        <a href="{{ $pr->cancel_url }}" class="cta secondary" style="width:100%;justify-content:center;margin-top:10px;">Annulla e torna al negozio</a>
                    @endif
                @else
                    <div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:10px;padding:14px;text-align:center;margin-bottom:12px;">
                        <strong style="color:#dc2626;">Saldo insufficiente</strong>
                        <div style="font-size:13px;color:#b91c1c;margin-top:4px;">
                            Il tuo saldo disponibile ({{ ky_format($fromAccount->saldoDisponibile()) }} KY) non copre l'importo richiesto.
                        </div>
                    </div>
                    {{-- redirect_to riporta qui in automatico appena la ricarica va a buon
                         fine (Stripe/PayPal): vedi KyCardController::success(). Il QR ha una
                         scadenza breve, quindi teniamo comunque i link manuali come rete di
                         sicurezza se la ricarica richiede più tempo (es. bonifico). --}}
                    <a href="{{ route('portal.ky-cards.index', ['redirect_to' => route('portal.pay-request.show', $pr->token, false)]) }}" class="cta" style="width:100%;justify-content:center;margin-bottom:10px;">Ricarica ora</a>
                    <a href="{{ route('portal.pay-request.show', $pr->token) }}" class="cta secondary" style="width:100%;justify-content:center;margin-bottom:10px;">Ho ricaricato, riprova</a>
                    <a href="{{ route('portal.dashboard') }}" class="cta secondary" style="width:100%;justify-content:center;">Torna al conto</a>
                @endif
            </section>
        @endif
    </div>

    {{-- Info laterale --}}
    <div class="stack">
        <section class="card light-card card-pad">
            <div class="k-tag">Pagamento sicuro</div>
            <div style="margin-top:14px;font-size:14px;color:var(--text-muted);line-height:1.7;">
                <p style="margin-bottom:10px;">Il pagamento avviene direttamente nel circuito KMoney. Nessun dato di carta o bancario coinvolto.</p>
                <p style="margin-bottom:10px;">Il QR e' monouso: dopo il pagamento non puo' essere riutilizzato.</p>
                <p>In caso di problemi puoi richiedere un rimborso dal tuo storico movimenti.</p>
            </div>
        </section>

        @unless($pr->isClosed())
        <section class="card light-card card-pad">
            <div class="k-tag">Saldo dopo il pagamento</div>
            <div style="margin-top:12px;">
                <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;">
                    <span style="color:var(--text-muted);">Saldo attuale</span>
                    <strong>{{ ky_format($fromAccount->saldoDisponibile()) }} KY</strong>
                </div>
                <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;">
                    <span style="color:var(--text-muted);">Importo</span>
                    <strong style="color:#dc2626;">− {{ ky_format($pr->amount) }} KY</strong>
                </div>
                <div style="border-top:1px solid var(--border);padding-top:8px;display:flex;justify-content:space-between;font-size:15px;">
                    <span style="font-weight:600;">Saldo residuo</span>
                    <strong style="{{ ($fromAccount->saldoDisponibile() - $pr->amount) < 0 ? 'color:#dc2626' : 'color:#059669' }}">
                        {{ ky_format($fromAccount->saldoDisponibile() - $pr->amount) }} KY
                    </strong>
                </div>
            </div>
        </section>
        @endunless
    </div>

</div>


@if($pr->isPending() && $fromAccount->saldoDisponibile() >= $pr->amount)
<script type="module">
import { initPayButton } from '{{ Vite::asset("resources/js/ky-payment-request.js") }}';
// Progressive enhancement: se il browser ha un Payment Handler registrato,
// il bottone "Paga" mostra il native payment sheet con conferma biometrica.
initPayButton({
    amount:      {{ number_format($pr->amount / 100, 2, '.', '') }},
    label:       @json($pr->toAccount->company?->name ?? 'KMoney'),
    description: @json($pr->description ?? ''),
    prToken:     @json($pr->token),
    secondsLeft: {{ max(0, $pr->expires_at->diffInSeconds(now())) }},
    redirectUrl: @json(route('portal.movements')),
});
</script>
@endif

@push('scripts')
<script>
(function () {
    const expiresAt = {{ $pr->expires_at->timestamp }};
    const els = Array.from(document.querySelectorAll('#expiry-countdown, [data-countdown]'));
    if (!els.length) return;
    const isOrder = {{ ($mandateOrder ?? null) ? 'true' : 'false' }};

    function tick() {
        const left = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
        if (left <= 0) {
            els.forEach(function (el) { el.textContent = 'scaduto'; el.style.color = '#dc2626'; });
            const btn = document.getElementById('pay-btn');
            if (btn) { btn.disabled = true; btn.textContent = isOrder ? 'Conferma scaduta' : 'QR scaduto'; }
            return;
        }
        const mm = String(Math.floor(left / 60)).padStart(2, '0');
        const ss = String(left % 60).padStart(2, '0');
        els.forEach(function (el) {
            el.textContent = (isOrder && el.hasAttribute('data-countdown') ? 'Hai ancora ' + mm + ':' + ss + ' per confermare' : 'scade in ' + mm + ':' + ss);
            if (left <= 60) el.style.color = '#dc2626';
        });
        setTimeout(tick, 1000);
    }
    tick();
})();
</script>
@endpush
@endsection
