<?php

namespace App\Modules\Parties\Enums;

/**
 * Classificação da pessoa perante o ICMS (códigos do layout nacional da NF-e). É um dado cadastral, sem relação com
 * provedor de emissão; ter inscrição estadual não torna ninguém contribuinte automaticamente.
 */
enum IcmsTaxpayerIndicator: int
{
    case Taxpayer = 1;
    case Exempt = 2;
    case NonTaxpayer = 9;

    public function label(): string
    {
        return match ($this) {
            self::Taxpayer => 'Contribuinte do ICMS',
            self::Exempt => 'Contribuinte isento de inscrição',
            self::NonTaxpayer => 'Não contribuinte',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => (string) $case->value, 'label' => "{$case->value} — {$case->label()}"], self::cases());
    }
}
