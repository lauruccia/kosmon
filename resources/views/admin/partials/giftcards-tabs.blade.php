@php $tab = $tab ?? 'catalogo'; @endphp
<nav style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px;">
    <a class="cta {{ $tab === 'catalogo' ? '' : 'secondary' }}" href="{{ route('admin.giftcards.index') }}">Catalogo e acquisti</a>
    <a class="cta {{ $tab === 'report' ? '' : 'secondary' }}" href="{{ route('admin.giftcards.report') }}">Report: vendite e guadagni</a>
    <a class="cta {{ $tab === 'opzioni' ? '' : 'secondary' }}" href="{{ route('admin.giftcards.settings') }}">Opzioni</a>
</nav>
