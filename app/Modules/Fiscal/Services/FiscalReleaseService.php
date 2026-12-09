<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use Illuminate\Validation\ValidationException;

class FiscalReleaseService
{
    public function __construct(private FiscalSettingsService $settings, private AuditService $audit) {}

    /** Link assinado do e-mail: confirma somente o e-mail atual do próprio usuário. */
    public function confirmEmail(User $user, string $hash): void
    {
        if (! hash_equals(sha1((string) $user->email), $hash)) {
            throw ValidationException::withMessages(['email' => 'O link de confirmação não corresponde ao e-mail atual. Peça um novo.']);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->audit->record('fiscal.responsible_email_verified', null, $user, $user);
        }
    }

    /**
     * Requisitos para liberar a produção do tipo. Lista vazia: pode liberar.
     *
     * @return list<string>
     */
    public function requirements(FiscalSetting $setting, DocumentType $type): array
    {
        if ($setting->isBlocked()) {
            return ['Emissão bloqueada: desbloqueie antes de liberar.'];
        }

        return $setting->allowsType($type) ? [] : ["Habilite a {$type->shortLabel()} para esta empresa antes de liberar a produção."];
    }

    /**
     * Libera a produção para os tipos informados (lista vazia revoga). Tipos já liberados podem ser mantidos; cada
     * tipo novo precisa cumprir os requisitos.
     *
     * @param  list<string>  $types
     */
    public function release(FiscalSetting $setting, User $admin, array $types): FiscalSetting
    {
        $types = array_values(array_unique(array_filter($types, fn (string $type): bool => DocumentType::tryFrom($type) !== null)));
        $current = $setting->released_types ?? [];

        foreach (array_diff($types, $current) as $type) {
            $problems = $this->requirements($setting, DocumentType::from($type));

            if ($problems !== []) {
                throw ValidationException::withMessages(['released_types' => DocumentType::from($type)->shortLabel().': '.implode(' ', $problems)]);
            }
        }

        $setting->forceFill($types === []
            ? ['released_types' => [], 'production_released_at' => null, 'production_released_by' => null]
            : ['released_types' => $types, 'production_released_at' => now(), 'production_released_by' => $admin->name])->save();
        $this->audit->record('fiscal.production_release_changed', $setting->company, $admin, $setting, ['from' => $current, 'to' => $types]);

        return $setting;
    }

    /** Bloqueia (com motivo) ou desbloqueia toda emissão da empresa. Documentos já enviados seguem sendo consultados. */
    public function block(FiscalSetting $setting, User $admin, ?string $reason): FiscalSetting
    {
        $reason = $reason === null ? null : trim($reason);

        if ($reason !== null && mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => 'Descreva o motivo do bloqueio (ao menos 10 caracteres).']);
        }

        $setting->forceFill($reason === null ? ['issuance_blocked_at' => null, 'issuance_block_reason' => null] : ['issuance_blocked_at' => now(), 'issuance_block_reason' => mb_substr($reason, 0, 255)])->save();
        $this->audit->record($reason === null ? 'fiscal.issuance_unblocked' : 'fiscal.issuance_blocked', $setting->company, $admin, $setting, ['reason' => $reason]);

        return $setting;
    }

    /**
     * Tipos liberados para a empresa (nulo: todos os da plataforma). Retirar um tipo também retira a produção dele.
     *
     * @param  list<string>|null  $types
     */
    public function access(FiscalSetting $setting, User $admin, ?array $types): FiscalSetting
    {
        $types = $types === null ? null : array_values(array_unique(array_filter($types, fn (string $type): bool => DocumentType::tryFrom($type) !== null)));
        $released = $types === null ? ($setting->released_types ?? []) : array_values(array_intersect($setting->released_types ?? [], $types));
        $setting->forceFill(['allowed_types' => $types, 'released_types' => $released, ...($released === [] ? ['production_released_at' => null, 'production_released_by' => null] : [])])->save();
        $this->audit->record('fiscal.company_access_changed', $setting->company, $admin, $setting, ['allowed_types' => $types]);

        return $setting;
    }

    /**
     * Diagnóstico para o RootAdmin: situação, pendências por tipo e documentos que pedem acompanhamento.
     *
     * @return array<string, mixed>
     */
    public function diagnostics(FiscalSetting $setting): array
    {
        $documents = FiscalDocument::query()->where('company_id', $setting->company_id);
        $warningDays = (int) config('fiscal.certificate_warning_days', 30);
        $expires = $setting->certificate_expires_at;

        return [
            'pending' => (clone $documents)->whereIn('status', [FiscalStatus::Queued, FiscalStatus::Processing, FiscalStatus::CancelRequested, FiscalStatus::CommunicationFailure])->count(),
            'stale' => (clone $documents)->whereIn('status', [FiscalStatus::Queued, FiscalStatus::Processing, FiscalStatus::CommunicationFailure])->where('updated_at', '<', now()->subHour())->count(),
            'rejected' => (clone $documents)->whereIn('status', [FiscalStatus::Rejected, FiscalStatus::Denied])->count(),
            'authorized_production' => (clone $documents)->where('environment', 'production')->where('status', FiscalStatus::Authorized)->count(),
            'certificate' => match (true) {
                $expires === null => 'missing',
                $expires->isPast() => 'expired',
                $expires->lt(now()->addDays($warningDays)) => 'expiring',
                default => 'valid',
            },
            'certificate_days' => $expires === null ? null : (int) now()->diffInDays($expires, false),
            'homologated_types' => $this->settings->homologatedTypes($setting),
            'types' => array_map(fn (DocumentType $type): array => [
                'type' => $type->value,
                'label' => $type->shortLabel(),
                'allowed' => $setting->allowsType($type),
                'enabled' => $setting->enables($type),
                'released' => $setting->isReleasedFor($type),
                'blockers' => $this->settings->blockers($setting, $type),
                'release_requirements' => $this->requirements($setting, $type),
            ], DocumentType::cases()),
        ];
    }
}
