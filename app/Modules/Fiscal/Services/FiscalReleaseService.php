<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Notifications\FiscalResponsibleVerification;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Validation\ValidationException;

/**
 * Liberação comercial da emissão fiscal por empresa (RootAdmin) e responsável pela emissão.
 *
 * - Tipos liberados para a empresa (NF-e, NFC-e, NFS-e) e bloqueio da emissão em caso de inconsistência.
 * - Produção liberada por tipo, somente depois da homologação: documento autorizado em homologação, configuração
 *   completa, certificado vigente e responsável com e-mail confirmado e identidade conferida pela plataforma.
 * - A confirmação de e-mail do responsável é pedida só aqui; o cadastro inicial segue sem essa exigência.
 */
class FiscalReleaseService
{
    public function __construct(private FiscalSettingsService $settings, private AuditService $audit) {}

    /** O usuário passa a ser o responsável pela emissão; sem e-mail confirmado, recebe o link de confirmação. */
    public function assignResponsible(Company $company, FiscalSetting $setting, User $user): FiscalSetting
    {
        if ($setting->responsible_user_id !== $user->id) {
            // Outro responsável: a identidade conferida não vale para ele.
            $setting->forceFill(['responsible_user_id' => $user->id, 'identity_verified_at' => null, 'identity_verified_by' => null])->save();
            $this->audit->record('fiscal.responsible_assigned', $company, $user, $setting);
        }

        if ($user->email_verified_at === null) {
            $user->notify(new FiscalResponsibleVerification($company));
        }

        return $setting;
    }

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
        $problems = [];
        $responsible = $setting->responsible;

        if ($setting->isBlocked()) {
            $problems[] = 'Emissão bloqueada: desbloqueie antes de liberar.';
        }

        if (! $setting->allowsType($type) || ! $setting->enables($type)) {
            $problems[] = "{$type->shortLabel()} não está liberada e habilitada para a empresa.";
        }

        if (! $setting->isRegistered()) {
            $problems[] = 'Empresa não cadastrada como emissora no provedor.';
        }

        if (! $setting->hasValidCertificate()) {
            $problems[] = 'Certificado digital ausente ou vencido.';
        }

        if ($setting->tax_settings_confirmed_at === null) {
            $problems[] = 'Dados tributários não confirmados pela empresa.';
        }

        if ($this->settings->ibsCbsBlockers($setting, $type) !== []) {
            $problems[] = 'Tratamento do IBS/CBS pendente (definição do contador).';
        }

        if (! in_array($type->value, $this->settings->homologatedTypes($setting), true)) {
            $problems[] = "Nenhuma {$type->shortLabel()} autorizada em homologação: conclua o roteiro de homologação antes.";
        }

        if ($responsible === null) {
            $problems[] = 'A empresa ainda não indicou o responsável pela emissão.';
        } elseif ($responsible->email_verified_at === null) {
            $problems[] = "O responsável ({$responsible->name}) ainda não confirmou o e-mail.";
        }

        if ($setting->identity_verified_at === null) {
            $problems[] = 'Identidade do responsável ainda não conferida pela plataforma.';
        }

        return $problems;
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

    public function verifyIdentity(FiscalSetting $setting, User $admin, bool $verified): FiscalSetting
    {
        if ($verified && $setting->responsible?->email_verified_at === null) {
            throw ValidationException::withMessages(['identity' => 'O responsável precisa estar indicado e com e-mail confirmado antes da conferência de identidade.']);
        }

        $setting->forceFill($verified ? ['identity_verified_at' => now(), 'identity_verified_by' => $admin->name] : ['identity_verified_at' => null, 'identity_verified_by' => null])->save();
        $this->audit->record('fiscal.responsible_identity_changed', $setting->company, $admin, $setting, ['verified' => $verified, 'responsible' => $setting->responsible_user_id]);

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
