<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FailedPaymentAttempt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * L'unico punto in cui si scrive il registro dei pagamenti non riusciti
 * (FailedPaymentAttempt). Arriva da due strade:
 *
 *  - fromAuditLog(): ogni `transfer.rejected` / `transfer.blocked` scritto in
 *    audit — dal motore (TransferBookingService) o dai controller che
 *    rifiutano prima ancora di chiamarlo (PIN) — diventa un tentativo. Si
 *    aggancia all'audit e non ai singoli punti perche' quelli sono gia' tanti
 *    e ne nasceranno altri: chi scrive il rifiuto in audit e' coperto da solo.
 *
 *  - fromModel(): una richiesta, un checkout in euro o un programmato che
 *    cambia stato in scaduto/annullato/fallito (vedi RecordsFailedPayment).
 *
 * REGOLA: qui dentro non si lancia mai. Questo registro racconta i pagamenti,
 * non li decide: un suo errore (la tabella che in produzione non c'e' ancora,
 * un dato inatteso) non deve mai far fallire o far riuscire un pagamento.
 */
class FailedPaymentRecorder
{
    /**
     * L'ultimo rifiuto del motore registrato in questo processo. Serve a non
     * contare due volte lo stesso fatto: un programmato che fallisce perche'
     * il motore ha rifiutato produrrebbe prima il rifiuto (dall'audit) e un
     * istante dopo il «fallito» del programmato. Il secondo, invece di
     * aggiungere una riga, completa la prima con la sua sorgente.
     */
    private static ?int $lastEngineAttemptId = null;

    public static function fromAuditLog(AuditLog $log): void
    {
        if (! in_array($log->event, ['transfer.rejected', 'transfer.blocked'], true)) {
            return;
        }

        $context = is_array($log->context) ? $log->context : [];
        $blocked = $log->event === 'transfer.blocked';
        $reason  = (string) ($context['reason'] ?? '');

        $reasonCode = $context['reason_code']
            ?? (array_key_exists($reason, FailedPaymentAttempt::REASON_CODE_LABELS) ? $reason : 'rifiutato');

        $attempt = self::write([
            'outcome'         => $blocked ? FailedPaymentAttempt::OUTCOME_BLOCKED : FailedPaymentAttempt::OUTCOME_REJECTED,
            'reason_class'    => $blocked ? TransferBookingService::RIFIUTO_SICUREZZA : ($context['reason_class'] ?? null),
            'reason_code'     => $reasonCode,
            'reason'          => array_key_exists($reason, FailedPaymentAttempt::REASON_CODE_LABELS) ? null : ($reason ?: null),
            'channel'         => $context['kind'] ?? null,
            'currency'        => 'KY',
            'amount'          => self::positiveInt($context['amount'] ?? null),
            'from_account_id' => self::positiveInt($context['from_account_id'] ?? null),
            'to_account_id'   => self::positiveInt($context['to_account_id'] ?? null),
            'user_id'         => $log->actor_user_id,
            'description'     => $context['description'] ?? null,
            'idempotency_key' => $context['idempotency_key'] ?? null,
            'ip_address'      => $log->ip_address,
            'context'         => ['audit_log_uuid' => $log->uuid],
        ]);

        self::$lastEngineAttemptId = $attempt?->id;
    }

    /**
     * @param  array{outcome:string, channel?:?string, currency?:string, amount?:?int,
     *     from_account_id?:?int, to_account_id?:?int, user_id?:?int, description?:?string,
     *     reason?:?string, reason_code?:?string, context?:array}  $payload
     */
    public static function fromModel(Model $source, array $payload): void
    {
        try {
            $already = FailedPaymentAttempt::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->where('outcome', $payload['outcome'])
                ->exists();

            if ($already) {
                return;
            }

            if (self::mergeIntoEngineAttempt($source, $payload)) {
                return;
            }
        } catch (Throwable $e) {
            self::swallow($e);

            return;
        }

        self::write(array_merge([
            'currency' => 'KY',
        ], $payload, [
            'source_type' => $source->getMorphClass(),
            'source_id'   => $source->getKey(),
            'amount'      => self::positiveInt($payload['amount'] ?? null),
        ]));
    }

    /**
     * Se il motore ha appena rifiutato proprio questo pagamento, la sorgente
     * si attacca a quella riga invece di crearne una seconda.
     */
    private static function mergeIntoEngineAttempt(Model $source, array $payload): bool
    {
        if (self::$lastEngineAttemptId === null || $payload['outcome'] !== FailedPaymentAttempt::OUTCOME_FAILED) {
            return false;
        }

        $engine = FailedPaymentAttempt::query()->find(self::$lastEngineAttemptId);

        if ($engine === null
            || $engine->source_id !== null
            || $engine->currency !== ($payload['currency'] ?? 'KY')
            || (int) $engine->amount !== (int) ($payload['amount'] ?? 0)
            || (int) $engine->from_account_id !== (int) ($payload['from_account_id'] ?? 0)
            || $engine->occurred_at->lt(now()->subMinute())) {
            return false;
        }

        $engine->forceFill([
            'source_type' => $source->getMorphClass(),
            'source_id'   => $source->getKey(),
            'channel'     => $engine->channel ?? ($payload['channel'] ?? null),
            'description' => $engine->description ?? ($payload['description'] ?? null),
        ])->save();

        self::$lastEngineAttemptId = null;

        return true;
    }

    private static function write(array $data): ?FailedPaymentAttempt
    {
        try {
            if (isset($data['description'])) {
                $data['description'] = mb_substr((string) $data['description'], 0, 255);
            }

            return FailedPaymentAttempt::create($data);
        } catch (Throwable $e) {
            self::swallow($e);

            return null;
        }
    }

    private static function swallow(Throwable $e): void
    {
        try {
            Log::warning('Pagamento non riuscito NON registrato: ' . $e->getMessage());
        } catch (Throwable) {
            // nemmeno il log deve poter fermare un pagamento
        }
    }

    private static function positiveInt(mixed $value): ?int
    {
        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    /** Solo per i test: azzera la memoria fra un caso e l'altro. */
    public static function forgetEngineAttempt(): void
    {
        self::$lastEngineAttemptId = null;
    }
}
