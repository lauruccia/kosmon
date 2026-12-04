<dialog class="movement-drawer" id="movement-preview" aria-labelledby="movement-preview-title">
    <div class="movement-drawer-head">
        <h2 id="movement-preview-title">Dettaglio movimento</h2>
        <button type="button" class="cta secondary" data-close-preview aria-label="Chiudi dettaglio movimento">Chiudi</button>
    </div>
    <p class="movement-drawer-name" data-preview-field="name"></p>
    <p class="movement-drawer-amount" data-preview-field="amount"></p>
    <dl>
        <div><dt>Data</dt><dd data-preview-field="date"></dd></div>
        <div><dt>Stato</dt><dd data-preview-field="status"></dd></div>
        <div><dt>Tipo</dt><dd data-preview-field="flow"></dd></div>
        <div><dt>Causale</dt><dd data-preview-field="description"></dd></div>
        <div><dt>Riferimento</dt><dd data-preview-field="reference"></dd></div>
    </dl>
    <a class="cta" data-preview-full href="#">Apri dettaglio completo e azioni</a>
</dialog>
@push('scripts')
<script>
(function () {
    var dialog = document.getElementById('movement-preview');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    var trigger;
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-movement-preview]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        var data;
        try { data = JSON.parse(link.dataset.movementPreview); } catch (_) { return; }
        dialog.querySelectorAll('[data-preview-field]').forEach(function (field) { field.textContent = data[field.dataset.previewField] || '—'; });
        dialog.querySelector('[data-preview-full]').href = link.href;
        event.preventDefault(); trigger = link; dialog.showModal();
    });
    dialog.querySelector('[data-close-preview]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () { if (trigger && trigger.isConnected) trigger.focus(); });
    dialog.addEventListener('click', function (event) {
        if (event.target !== dialog) return;
        var box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
})();
</script>
@endpush
