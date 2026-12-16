<?php

namespace App\Modules\Products\Support;

use Illuminate\Support\Str;

/**
 * Formato do código de benefício fiscal [cBenef] da NF-e/NFC-e: 8 ou 10 caracteres alfanuméricos, ou o texto
 * "SEM CBENEF" previsto no layout. Sempre texto (zeros à esquerda preservados). Se o código existe, está vigente e
 * combina com a tributação é conferido na emissão.
 */
class BenefitCode
{
    public const NONE = 'SEM CBENEF';

    /** Para validar o que foi digitado, antes de `normalize`. */
    public const RULE = 'regex:/^\s*([A-Z0-9]{8}|[A-Z0-9]{10}|SEM CBENEF)\s*$/i';

    public const MESSAGE = 'O código de benefício fiscal (cBenef) tem 8 ou 10 letras e números, sem pontos ou traços.';

    /** Maiúsculas e sem espaços externos; vazio vira nulo. */
    public static function normalize(mixed $value): ?string
    {
        $code = Str::upper(trim(is_scalar($value) ? (string) $value : ''));

        return $code === '' ? null : $code;
    }
}
