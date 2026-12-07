<?php

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\ModuleManager\Models\CompanyModule;
use Carbon\CarbonImmutable;
use Database\Factories\Modules\Tenancy\Models\CompanyFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property CarbonImmutable|null $subscription_paid_until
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
        return ['settings' => 'array', 'commercial_status' => CommercialStatus::class, 'trial_started_at' => 'datetime', 'trial_ends_at' => 'datetime', 'trial_reminder_sent_at' => 'datetime', 'trial_ended_notified_at' => 'datetime', 'contracted_at' => 'datetime', 'subscription_paid_until' => 'immutable_datetime'];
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

    /**
     * Situação comercial efetiva, com a mesma regra de TrialService::status(): um teste vencido conta como encerrado
     * mesmo antes da rotina diária de expiração. Equivalência verificada em testes.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWhereEffectiveCommercialStatus(Builder $query, CommercialStatus $status): void
    {
        $now = now();

        match ($status) {
            CommercialStatus::Trial => $query->where('commercial_status', CommercialStatus::Trial)
                ->where(fn (Builder $trial) => $trial->whereNull('trial_ends_at')->orWhere('trial_ends_at', '>=', $now)),
            CommercialStatus::Active => $query->where('commercial_status', CommercialStatus::Active)
                ->where(fn (Builder $active) => $active->whereNull('subscription_paid_until')->orWhere('subscription_paid_until', '>=', $now)),
            CommercialStatus::Expired => $query->where(fn (Builder $expired) => $expired
                ->where('commercial_status', CommercialStatus::Expired)
                ->orWhere(fn (Builder $overdue) => $overdue->where('commercial_status', CommercialStatus::Trial)
                    ->whereNotNull('trial_ends_at')->where('trial_ends_at', '<', $now))
                ->orWhere(fn (Builder $overdue) => $overdue->where('commercial_status', CommercialStatus::Active)
                    ->where('subscription_paid_until', '<', $now))),
        };
    }

    /**
     * Expressão SQL da situação efetiva (para ordenação), equivalente a scopeWhereEffectiveCommercialStatus().
     *
     * @return literal-string
     */
    public static function effectiveCommercialStatusSql(): string
    {
        return "CASE WHEN commercial_status = 'trial' AND trial_ends_at IS NOT NULL AND trial_ends_at < ? THEN 'expired' WHEN commercial_status = 'active' AND subscription_paid_until < ? THEN 'expired' ELSE commercial_status END";
    }

    /**
     * Empresas com a aplicação ativa (atribuição não desativada).
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithActiveModule(Builder $query, int $moduleId): void
    {
        $query->whereHas('moduleAssignments', fn (Builder $assignment) => $assignment->whereNull('deactivated_at')->where('platform_module_id', $moduleId));
    }

    /**
     * Busca por nome ou identificador, com os curingas do LIKE escapados.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWhereSearch(Builder $query, string $term): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term));
        $pattern = "%{$escaped}%";
        $query->where(fn (Builder $search) => $search->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("slug LIKE ? ESCAPE '!'", [$pattern]));
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
