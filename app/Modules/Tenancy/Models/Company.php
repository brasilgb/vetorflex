<?php

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\ModuleManager\Models\CompanyModule;
use Carbon\CarbonImmutable;
use Database\Factories\Modules\Tenancy\Models\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $status
 * @property string $timezone
 * @property string $currency
 * @property array<string, mixed>|null $settings
 * @property string|null $document
 * @property CommercialStatus $commercial_status
 * @property CarbonImmutable|null $trial_started_at
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $trial_reminder_sent_at
 * @property CarbonImmutable|null $trial_ended_notified_at
 * @property CarbonImmutable|null $contracted_at
 * @property string $origin `public`, `admin` ou `demo`.
 * @property string|null $provisioning_key
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'status', 'timezone', 'currency', 'settings', 'document', 'commercial_status', 'trial_started_at', 'trial_ends_at', 'trial_reminder_sent_at', 'trial_ended_notified_at', 'contracted_at', 'origin', 'provisioning_key'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'commercial_status' => CommercialStatus::class, 'trial_started_at' => 'datetime', 'trial_ends_at' => 'datetime', 'trial_reminder_sent_at' => 'datetime', 'trial_ended_notified_at' => 'datetime', 'contracted_at' => 'datetime'];
    }

    /** @return BelongsToMany<User, $this, CompanyMembership, 'pivot'> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(CompanyMembership::class)->withPivot(['role', 'is_active', 'permissions'])->withTimestamps();
    }

    /**
     * Responsáveis ativos (destinatários das mensagens comerciais da empresa).
     *
     * @return BelongsToMany<User, $this, CompanyMembership, 'pivot'>
     */
    public function owners(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'owner')->wherePivot('is_active', true);
    }

    /** @return HasMany<CompanyModule, $this> */
    public function moduleAssignments(): HasMany
    {
        return $this->hasMany(CompanyModule::class);
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
