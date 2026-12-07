<?php

namespace App\Modules\Fiscal\Support;

use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Services\FiscalReleaseService;

/**
 * Visão administrativa de uma empresa emitente (RootAdmin): situação, liberação e diagnóstico, sem dados fiscais do
 * cliente. Usada pela central fiscal e pela página de detalhes da empresa.
 */
final class RootAdminFiscalPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function company(FiscalSetting $setting, FiscalReleaseService $release): array
    {
        return [
            'id' => $setting->id,
            'company_id' => $setting->company_id,
            'company' => $setting->company?->name,
            'environment' => $setting->environment,
            'is_registered' => $setting->isRegistered(),
            'registration_error' => $setting->registration_error,
            'certificate_expires_at' => $setting->certificate_expires_at?->toIso8601String(),
            'tax_settings_confirmed' => $setting->tax_settings_confirmed_at !== null,
            'tax_regime' => $setting->tax_regime,
            'ibs_cbs_mode' => $setting->ibsCbsMode(),
            'production_released_at' => $setting->production_released_at?->toIso8601String(),
            'production_released_by' => $setting->production_released_by,
            'allowed_types' => $setting->allowed_types,
            'released_types' => $setting->released_types ?? [],
            'blocked_at' => $setting->issuance_blocked_at?->toIso8601String(),
            'block_reason' => $setting->issuance_block_reason,
            'responsible' => $setting->responsible === null ? null : ['name' => $setting->responsible->name, 'email' => $setting->responsible->email, 'email_verified' => $setting->responsible->email_verified_at !== null],
            'identity_verified_at' => $setting->identity_verified_at?->toIso8601String(),
            'identity_verified_by' => $setting->identity_verified_by,
            'documents' => FiscalDocument::query()->where('company_id', $setting->company_id)->count(),
            ...$release->diagnostics($setting),
        ];
    }
}
