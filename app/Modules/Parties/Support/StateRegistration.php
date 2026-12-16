<?php

namespace App\Modules\Parties\Support;

use Illuminate\Support\Str;

/**
 * Inscrição estadual: sempre texto (zeros à esquerda fazem parte do número). O tamanho é conferido em todas as UFs; o
 * dígito verificador, somente nas UFs com algoritmo implementado aqui. Não consulta a situação cadastral na SEFAZ.
 */
class StateRegistration
{
    /** Quantidades de dígitos aceitas por UF. */
    private const LENGTHS = [
        'AC' => [13], 'AL' => [9], 'AM' => [9], 'AP' => [9], 'BA' => [8, 9], 'CE' => [9], 'DF' => [13], 'ES' => [9], 'GO' => [9],
        'MA' => [9], 'MG' => [13], 'MS' => [9], 'MT' => [9, 11], 'PA' => [9], 'PB' => [9], 'PE' => [9, 14], 'PI' => [9], 'PR' => [10],
        'RJ' => [8], 'RN' => [9, 10], 'RO' => [9, 14], 'RR' => [9], 'RS' => [10], 'SC' => [9], 'SE' => [9], 'SP' => [12], 'TO' => [9, 11],
    ];

    /** Um dígito verificador final, módulo 11 (resto 0 ou 1 → 0). */
    private const WEIGHTS = [
        'CE' => [9, 8, 7, 6, 5, 4, 3, 2], 'ES' => [9, 8, 7, 6, 5, 4, 3, 2], 'PB' => [9, 8, 7, 6, 5, 4, 3, 2], 'SC' => [9, 8, 7, 6, 5, 4, 3, 2],
        'SE' => [9, 8, 7, 6, 5, 4, 3, 2], 'RJ' => [2, 7, 6, 5, 4, 3, 2], 'RS' => [2, 9, 8, 7, 6, 5, 4, 3, 2],
    ];

    /** Somente os dígitos, preservando zeros à esquerda; nulo quando vazia ou "ISENTO". */
    public static function digits(mixed $value): ?string
    {
        return preg_replace('/\D+/', '', (string) $value) ?: null;
    }

    public static function isExemptText(mixed $value): bool
    {
        return str_starts_with(Str::upper(trim((string) $value)), 'ISENT');
    }

    public static function isValid(mixed $value, string $state): bool
    {
        $digits = self::digits($value);
        $state = Str::upper(trim($state));

        if ($digits === null || preg_match('/^0+$/', $digits) === 1) {
            return false;
        }

        if (! isset(self::LENGTHS[$state])) {
            return strlen($digits) >= 2 && strlen($digits) <= 14;
        }

        if (! in_array(strlen($digits), self::LENGTHS[$state], true)) {
            return false;
        }

        if ($state === 'SP') {
            return (int) $digits[8] === self::sum($digits, [1, 3, 4, 5, 6, 7, 8, 10]) % 11 % 10
                // Produtor rural (prefixo P) não tem o segundo dígito verificador.
                && (str_starts_with(Str::upper(trim((string) $value)), 'P') || (int) $digits[11] === self::sum($digits, [3, 2, 10, 9, 8, 7, 6, 5, 4, 3, 2]) % 11 % 10);
        }

        if ($state === 'PR') {
            return (int) $digits[8] === self::modulo11($digits, [3, 2, 7, 6, 5, 4, 3, 2])
                && (int) $digits[9] === self::modulo11($digits, [4, 3, 2, 7, 6, 5, 4, 3, 2]);
        }

        $weights = self::WEIGHTS[$state] ?? null;

        return $weights === null || (int) $digits[count($weights)] === self::modulo11($digits, $weights);
    }

    /** @param list<int> $weights */
    private static function modulo11(string $digits, array $weights): int
    {
        $digit = 11 - self::sum($digits, $weights) % 11;

        return $digit >= 10 ? 0 : $digit;
    }

    /** @param list<int> $weights */
    private static function sum(string $digits, array $weights): int
    {
        $sum = 0;

        foreach ($weights as $position => $weight) {
            $sum += (int) $digits[$position] * $weight;
        }

        return $sum;
    }
}
