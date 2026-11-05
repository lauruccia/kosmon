{{--
    «Come funziona la quota di iscrizione» — riquadro compatto in dashboard
    (05/11/2026). Tre righe: in euro / con saldo KY / pulsante. Importi e
    restituzione arrivano dal servizio (li decide l'admin; la restituzione
    puo' essere zero). Visibile solo a chi la quota la deve ancora.
--}}
@php
    $__feeSvc  = app(\App\Services\RegistrationFeeService::class);
    $__feeUser = auth()->user();
@endphp
@if ($__feeSvc->isDueFor($__feeUser))
@php
    $__feeAmount = (int) $__feeSvc->amountDueFor($__feeUser);
    $__feeCredit = (int) $__feeSvc->kyCreditFor($__feeUser);
@endphp
<div class="card" style="padding:14px 18px;margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;">
    <div style="font-size:13px;line-height:1.7;color:var(--ink);flex:1 1 420px;min-width:0;">
        <div style="font-size:14px;font-weight:800;">Come funziona la quota di iscrizione <span style="font-weight:500;color:var(--ink-soft);">&mdash; una tantum, scegli come pagarla</span></div>
        <div>
            &#128179; <strong>In euro:</strong> paghi {{ number_format($__feeAmount / 100, 2, ',', '.') }} &euro;
            @if ($__feeCredit > 0)
                e ricevi <strong style="color:#15803d;">+{{ ky_format($__feeCredit) }} KY</strong> sul conto.
            @else
                e la quota &egrave; saldata (nessun KY viene aggiunto al conto).
            @endif
        </div>
        <div>
            &#129689; <strong>Con il saldo KY:</strong> il conto va a
            <strong style="color:#b91c1c;">&minus;{{ ky_format($__feeAmount) }} KY</strong>
            e lo recuperi con i bonus degli inviti.
        </div>
    </div>
    <a class="cta" href="{{ route('portal.registration-fee.show') }}" style="padding:8px 16px;font-size:13px;white-space:nowrap;">Scegli come pagare</a>
</div>
@endif
