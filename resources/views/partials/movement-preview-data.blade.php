data-movement-preview="{{ json_encode([
    'name' => $counterparty?->display_name ?? 'N/D',
    'description' => $transfer->description ?: 'Movimento circuito',
    'reference' => $transfer->reference,
    'date' => optional($eventDate)->format('d/m/Y H:i'),
    'amount' => ($isOutgoing ? '−' : '+').ky_format($transfer->amount).' '.$transfer->currency_code,
    'status' => $statusLabel,
    'flow' => $flowLabel,
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) }}"
