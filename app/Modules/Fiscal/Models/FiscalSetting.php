<?php

namespace App\Modules\Fiscal\Models;

use App\Models\User;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuração fiscal da empresa. A chave da empresa emissora no provedor e o CSC da NFC-e ficam criptografados e
 * ocultos; o certificado digital vai direto ao provedor e só titular e validade ficam aqui.
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $legal_name
 * @property string|null $trade_name
 * @property string|null $cnpj
 * @property string|null $state_registration
 * @property string|null $municipal_registration
 * @property string|null $email
 * @property string|null $phone
 * @property array{street?: string, number?: string, district?: string, postal_code?: string, complement?: string|null, city?: string, state?: string}|null $address
 * @property string|null $city_code
 * @property string|null $tax_regime
 * @property string|null $provider
 * @property string $environment `homologation` ou `production`.
 * @property list<string>|null $enabled_types
 * @property string|null $provider_company_id
 * @property array{api_key?: string}|null $provider_credentials
 * @property string|null $provider_environment
 * @property string $registration_status
 * @property string|null $registration_error
 * @property CarbonImmutable|null $registered_at
 * @property string|null $certificate_subject
 * @property CarbonImmutable|null $certificate_expires_at
 * @property array<string, string>|null $series
 * @property array{service_code?: string|null, iss_rate?: string|null, taxation_type?: string|null, city_code?: string|null, issue_type?: string|null}|null $nfse
 * @property array{unit?: string|null, tax_unit?: string|null, origin?: string|null, icms_situation?: string|null, pis_situation?: string|null, cofins_situation?: string|null, cfop?: string|null}|null $product_defaults
 * @property array{mode?: string|null, cst?: string|null, classification?: string|null, nfse_cst?: string|null, nfse_classification?: string|null, nfse_operation_indicator?: string|null}|null $ibs_cbs
 * @property array{sefaz_accreditation?: bool, city_accreditation?: bool}|null $readiness
 * @property string|null $nfce_csc
 * @property string|null $nfce_csc_id
 * @property CarbonImmutable|null $tax_settings_confirmed_at
 * @property string|null $tax_settings_confirmed_by
 * @property CarbonImmutable|null $production_released_at
 * @property string|null $production_released_by
 * @property list<string>|null $allowed_types Tipos liberados pela plataforma para a empresa (nulo: todos os da plataforma).
 * @property list<string>|null $released_types Tipos autorizados para produção pelo RootAdmin.
 * @property CarbonImmutable|null $issuance_blocked_at
 * @property string|null $issuance_block_reason
 * @property int|null $responsible_user_id
 * @property CarbonImmutable|null $identity_verified_at
 * @property string|null $identity_verified_by
 * @property-read Company|null $company
 * @property-read User|null $responsible
 */
class FiscalSetting extends Model
{
    public const REGISTRATION_PENDING = 'pending';

    public const REGISTRATION_REGISTERED = 'registered';

    public const REGISTRATION_ERROR = 'error';

    protected $fillable = [
        'company_id', 'legal_name', 'trade_name', 'cnpj', 'state_registration', 'municipal_registration', 'email', 'phone', 'address', 'city_code',
        'tax_regime', 'provider', 'environment', 'enabled_types', 'provider_company_id', 'provider_credentials', 'provider_environment',
        'registration_status', 'registration_error', 'registered_at', 'certificate_subject', 'certificate_expires_at', 'series', 'nfse',
        'product_defaults', 'ibs_cbs', 'readiness', 'nfce_csc', 'nfce_csc_id', 'tax_settings_confirmed_at', 'tax_settings_confirmed_by', 'production_released_at',
        'production_released_by',
    ];

    /** Tratamento do IBS/CBS definido com o contador: enviar os campos ou não exigido para a operação no momento. */
    public const IBS_CBS_SEND = 'send';

    public const IBS_CBS_NOT_REQUIRED = 'not_required';

    protected $hidden = ['provider_credentials', 'nfce_csc'];

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'enabled_types' => 'array',
            'provider_credentials' => 'encrypted:array',
            'series' => 'array',
            'nfse' => 'array',
            'product_defaults' => 'array',
            'ibs_cbs' => 'array',
            'readiness' => 'array',
            'allowed_types' => 'array',
            'released_types' => 'array',
            'nfce_csc' => 'encrypted',
            'registered_at' => 'datetime',
            'certificate_expires_at' => 'datetime',
            'tax_settings_confirmed_at' => 'datetime',
            'production_released_at' => 'datetime',
            'issuance_blocked_at' => 'datetime',
            'identity_verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function apiKey(): ?string
    {
        $key = $this->provider_credentials['api_key'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function isRegistered(): bool
    {
        return $this->registration_status === self::REGISTRATION_REGISTERED && filled($this->provider_company_id) && $this->apiKey() !== null;
    }

    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }

    public function hasValidCertificate(): bool
    {
        return $this->certificate_expires_at !== null && $this->certificate_expires_at->isFuture();
    }

    public function enables(DocumentType $type): bool
    {
        return in_array($type->value, $this->enabled_types ?? [], true);
    }

    /** Liberado pela plataforma para esta empresa (RootAdmin). */
    public function allowsType(DocumentType $type): bool
    {
        return $this->allowed_types === null || in_array($type->value, $this->allowed_types, true);
    }

    /** Autorização administrativa para emitir este tipo em produção. */
    public function isReleasedFor(DocumentType $type): bool
    {
        return $this->production_released_at !== null && in_array($type->value, $this->released_types ?? [], true);
    }

    public function isBlocked(): bool
    {
        return $this->issuance_blocked_at !== null;
    }

    public function ibsCbsMode(): ?string
    {
        $mode = $this->ibs_cbs['mode'] ?? null;

        return in_array($mode, [self::IBS_CBS_SEND, self::IBS_CBS_NOT_REQUIRED], true) ? $mode : null;
    }

    public function isRegimeNormal(): bool
    {
        return $this->tax_regime === 'regimeNormal';
    }

    /** Simples Nacional e MEI informam CSOSN; os demais regimes, CST. */
    public function usesCsosn(): bool
    {
        return in_array($this->tax_regime, ['simplesNacional', 'simplesNacionalExcessoSublimite', 'simplesNacionalMEI'], true);
    }

    public function seriesFor(DocumentType $type): string
    {
        return (string) ($this->series[$type->value] ?? '1');
    }
}
