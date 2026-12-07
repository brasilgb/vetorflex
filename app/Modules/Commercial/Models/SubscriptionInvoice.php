<?php

declare(strict_types=1);

namespace App\Modules\Commercial\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property string $reference
 * @property string $amount
 * @property list<array{name: string, amount: string}> $items
 * @property string $method
 * @property string|null $provider_charge_id
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $cancelled_at
 */
final class SubscriptionInvoice extends Model
{
    protected $fillable = ['company_id', 'reference', 'amount', 'items', 'method', 'provider_charge_id', 'paid_at', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'items' => 'array',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
