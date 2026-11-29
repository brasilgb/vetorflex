<?php

namespace App\Modules\Parties\Models;

use App\Modules\Parties\Enums\AddressType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property AddressType $type
 * @property string|null $postal_code
 * @property string|null $street
 * @property string|null $number
 * @property string|null $complement
 * @property string|null $district
 * @property string|null $city
 * @property string|null $state
 * @property string|null $country
 */
class PartyAddress extends Model
{
    protected $fillable = ['company_id', 'party_id', 'type', 'postal_code', 'street', 'number', 'complement', 'district', 'city', 'state', 'country'];

    protected $attributes = ['country' => 'BR'];

    protected function casts(): array
    {
        return ['type' => AddressType::class];
    }

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
