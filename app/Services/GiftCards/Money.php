<?php

namespace App\Services\GiftCards;

use InvalidArgumentException;

/**
 * Conversioni fra le stringhe decimali dei fornitori ("48.50") e gli interi del
 * database (4850). Nessun float da nessuna parte: e' il bug x100 del 24/07 che
 * non deve tornare, e con i soldi veri un 0,1 + 0,2 sbagliato costa.
 */
final class Money
{
    /**
     * "48.50" -> 4850 (scala 2). Con scala 3: "1.000" -> 1000.
     *
     * Accetta anche int/float gia' numerici (alcune API li mandano cosi' al
     * posto delle stringhe): in quel caso si passa da sprintf, mai da una
     * moltiplicazione per 100.
     *
     * @throws InvalidArgumentException se il valore non e' un importo valido
     */
    public static function scaled(string|int|float|null $value, int $scale = 2, bool $allowNegative = false): int
    {
        if ($value === null) {
            throw new InvalidArgumentException('Importo mancante.');
        }

        if (is_int($value) || is_float($value)) {
            $value = sprintf('%.' . $scale . 'f', $value);
        }

        $value = trim((string) $value);

        $segno = $allowNegative ? '(-?)' : '()';

        if (! preg_match('/^' . $segno . '(\d{1,12})(?:\.(\d{1,' . $scale . '}))?$/', $value, $m)) {
            throw new InvalidArgumentException('Importo non valido: "' . $value . '".');
        }

        $decimali = str_pad($m[3] ?? '', $scale, '0');

        return (int) ($m[1] . $m[2] . $decimali);
    }

    /** Come scaled() ma torna null se il valore e' assente. */
    public static function scaledOrNull(string|int|float|null $value, int $scale = 2): ?int
    {
        return ($value === null || $value === '') ? null : self::scaled($value, $scale);
    }

    /** 4850 -> "48.50" */
    public static function toDecimalString(int $scaledValue, int $scale = 2): string
    {
        $negativo = $scaledValue < 0;
        $cifre    = str_pad((string) abs($scaledValue), $scale + 1, '0', STR_PAD_LEFT);
        $intero   = substr($cifre, 0, -$scale);
        $decimali = substr($cifre, -$scale);

        return ($negativo ? '-' : '') . $intero . '.' . $decimali;
    }
}
