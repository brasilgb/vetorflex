<?php

namespace App\Modules\Sales\Enums;

/**
 * Origem do pedido. Somente origens que existem no produto (venda direta, orçamento e PDV); novas origens só
 * entram aqui quando forem implementadas, para não aparecerem nos filtros como funções operacionais.
 */
enum SaleOrigin: string
{
    case Direct = 'direct';
    case Quote = 'quote';
    case PointOfSale = 'pos';

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Venda direta',
            self::Quote => 'Orçamento',
            self::PointOfSale => 'PDV',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $origin): array => ['value' => $origin->value, 'label' => $origin->label()], self::cases());
    }
}
