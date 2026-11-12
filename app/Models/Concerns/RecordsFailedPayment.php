<?php

namespace App\Models\Concerns;

use App\Services\FailedPaymentRecorder;
use Illuminate\Database\Eloquent\Model;

/**
 * Per i modelli che hanno uno `status` e possono finire male (richieste di
 * pagamento, checkout in euro, programmati). Quando lo stato cambia e
 * failedPaymentPayload() restituisce qualcosa, il fatto finisce nel registro
 * dei pagamenti non riusciti.
 *
 * Si aggancia a `saved`, quindi vede update(), save() e forceFill()->save();
 * NON vede gli update di massa fatti dal query builder — ed e' voluto: quelli
 * sono operazioni amministrative (movimento eliminato dal backoffice, rate
 * chiuse insieme al loro piano), non pagamenti falliti.
 */
trait RecordsFailedPayment
{
    public static function bootRecordsFailedPayment(): void
    {
        static::saved(function (Model $model): void {
            if (! $model->wasRecentlyCreated && ! $model->wasChanged('status')) {
                return;
            }

            try {
                $payload = $model->failedPaymentPayload();
            } catch (\Throwable) {
                return;
            }

            if ($payload !== null) {
                FailedPaymentRecorder::fromModel($model, $payload);
            }
        });
    }

    /**
     * Null se lo stato attuale non e' un esito negativo; altrimenti i dati del
     * tentativo (vedi FailedPaymentRecorder::fromModel()).
     */
    abstract public function failedPaymentPayload(): ?array;
}
