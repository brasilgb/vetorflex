<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Providers\FiscalProvider;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use App\Modules\Fiscal\Providers\FiscalValidationException;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Configuração fiscal da empresa: dados do emitente, regime, tipos habilitados, séries, padrões confirmados pelo
 * responsável, cadastro no provedor e certificado. Alterar dados tributários exige nova confirmação. Nenhum código
 * fiscal é preenchido por aproximação: o que não for informado aparece como pendência.
 */
class FiscalSettingsService
{
    /** Campos cuja alteração invalida a confirmação dos padrões tributários. */
    private const TAX_FIELDS = ['tax_regime', 'nfse', 'product_defaults', 'city_code', 'ibs_cbs'];

    public function __construct(private FiscalModule $module, private FiscalProviderRegistry $providers, private AuditService $audit) {}

    /** @param array<string, mixed> $data */
    public function save(Company $company, User $user, array $data): FiscalSetting
    {
        $setting = $this->module->settings($company);

        // Atualização parcial: cada categoria envia só os próprios campos. Ausente = preservado (nunca zerado).
        $attributes = collect($data)->only(['legal_name', 'trade_name', 'state_registration', 'municipal_registration', 'email', 'phone', 'city_code', 'tax_regime', 'environment', 'nfce_csc_id'])->all();

        if (array_key_exists('cnpj', $data)) {
            $attributes['cnpj'] = preg_replace('/\D+/', '', (string) $data['cnpj']) ?: null;
        }

        if (array_key_exists('address', $data)) {
            $attributes['address'] = array_replace($setting->address ?? [], (array) $data['address']);
        }

        if (array_key_exists('enabled_types', $data)) {
            $attributes['enabled_types'] = array_values(array_intersect(array_map(fn (DocumentType $type): string => $type->value, DocumentType::cases()), (array) $data['enabled_types']));
        }

        if (array_key_exists('series', $data)) {
            $attributes['series'] = array_replace($setting->series ?? [], (array) $data['series']);
        }

        if (array_key_exists('nfse', $data)) {
            $attributes['nfse'] = (array) $data['nfse'];
        }

        if (array_key_exists('product_defaults', $data)) {
            $attributes['product_defaults'] = (array) $data['product_defaults'];
        }

        if (array_key_exists('ibs_cbs', $data)) {
            $attributes['ibs_cbs'] = $this->ibsCbs((array) $data['ibs_cbs']);
        }

        if (array_key_exists('readiness', $data)) {
            $attributes['readiness'] = ['sefaz_accreditation' => (bool) ($data['readiness']['sefaz_accreditation'] ?? false), 'city_accreditation' => (bool) ($data['readiness']['city_accreditation'] ?? false)];
        }

        $setting->fill([...$attributes, 'provider' => $data['provider'] ?? $setting->provider ?? 'spedy']);

        // CSC só é substituído quando informado; nunca é devolvido às telas.
        if (filled($data['nfce_csc'] ?? null)) {
            $setting->nfce_csc = (string) $data['nfce_csc'];
        }

        if ($setting->isDirty(self::TAX_FIELDS) && $setting->tax_settings_confirmed_at !== null) {
            $setting->forceFill(['tax_settings_confirmed_at' => null, 'tax_settings_confirmed_by' => null]);
        }

        $changed = array_keys($setting->getDirty());
        $setting->save();
        $this->audit->record('fiscal.settings_updated', $company, $user, $setting, ['fields' => array_values(array_diff($changed, ['nfce_csc', 'updated_at']))]);

        return $setting;
    }

    /** O responsável confirma que regime, padrões e códigos informados foram revisados (preferencialmente pelo contador). */
    public function confirmTaxSettings(Company $company, User $user): FiscalSetting
    {
        $setting = $this->module->settings($company);

        if (blank($setting->tax_regime)) {
            throw ValidationException::withMessages(['tax_regime' => 'Informe o regime tributário antes de confirmar.']);
        }

        $setting->forceFill(['tax_settings_confirmed_at' => now(), 'tax_settings_confirmed_by' => $user->name])->save();
        $this->audit->record('fiscal.tax_settings_confirmed', $company, $user, $setting);

        return $setting;
    }

    public function registerIssuer(Company $company, User $user): FiscalSetting
    {
        $setting = $this->module->settings($company);
        $provider = $this->provider($setting);

        try {
            $setting = $provider->registerIssuer($setting);
            $setting->forceFill(['registration_status' => FiscalSetting::REGISTRATION_REGISTERED, 'registration_error' => null, 'registered_at' => now()])->save();
        } catch (FiscalValidationException $exception) {
            throw $exception;
        } catch (FiscalProviderException $exception) {
            $setting->forceFill(['registration_status' => FiscalSetting::REGISTRATION_ERROR, 'registration_error' => Str::limit($exception->getMessage(), 990)])->save();
            $this->audit->record('fiscal.issuer_registration_failed', $company, $user, $setting, ['status' => $exception->status]);

            throw ValidationException::withMessages(['provider' => $exception->getMessage()]);
        }

        $this->audit->record('fiscal.issuer_registered', $company, $user, $setting, ['provider' => $provider->identifier()]);

        return $setting;
    }

    /** O certificado A1 vai direto ao provedor; aqui ficam só titular e validade. Arquivo e senha nunca são gravados. */
    public function uploadCertificate(Company $company, User $user, string $contents, string $password): FiscalSetting
    {
        $setting = $this->module->settings($company);
        $provider = $this->provider($setting);

        if (! $provider->capabilities()->certificateUpload) {
            throw ValidationException::withMessages(['certificate' => "{$provider->name()} não recebe certificado pela integração."]);
        }

        try {
            $certificate = $provider->uploadCertificate($setting, $contents, $password);
        } catch (FiscalProviderException $exception) {
            $this->audit->record('fiscal.certificate_rejected', $company, $user, $setting, ['status' => $exception->status]);

            throw ValidationException::withMessages(['certificate' => $exception->getMessage()]);
        }

        $setting->forceFill(['certificate_subject' => $certificate['subject'], 'certificate_expires_at' => $certificate['expires_at']])->save();
        $this->audit->record('fiscal.certificate_uploaded', $company, $user, $setting, ['expires_at' => $certificate['expires_at']->toIso8601String()]);

        return $setting;
    }

    /**
     * Pendências que impedem a emissão do tipo informado, em linguagem de negócio. Lista vazia: pronto para emitir.
     *
     * @return list<string>
     */
    public function blockers(FiscalSetting $setting, DocumentType $type): array
    {
        $identifier = $setting->provider ?? 'spedy';
        $availability = $this->providers->availability($identifier);
        $problems = [];

        if ($availability === null || ! $availability->is_available || $availability->ownerKey() === null) {
            return ['A emissão fiscal ainda não está disponível na plataforma. Contate o suporte.'];
        }

        if ($setting->isBlocked()) {
            return ['Emissão bloqueada pela plataforma'.($setting->issuance_block_reason ? ": {$setting->issuance_block_reason}" : '.').' Contate o suporte.'];
        }

        if (! $this->providers->allowsType($identifier, $type)) {
            return ["{$type->shortLabel()} não está liberada na plataforma."];
        }

        if (! $setting->allowsType($type)) {
            return ["{$type->shortLabel()} não está liberada para esta empresa. Contate o suporte para habilitar."];
        }

        if (! $setting->enables($type)) {
            $problems[] = "Habilite a {$type->shortLabel()} nas configurações fiscais.";
        }

        if ($setting->isProduction() && $availability->environment !== 'production') {
            $problems[] = 'A plataforma está em ambiente de testes (sandbox): emita em homologação.';
        }

        if ($setting->isProduction() && ! $setting->isReleasedFor($type)) {
            $problems[] = "A emissão de {$type->shortLabel()} em produção ainda não foi liberada pela plataforma para esta empresa (exige homologação concluída).";
        }

        if (! $setting->isRegistered()) {
            $problems[] = 'Cadastre a empresa como emissora no provedor fiscal.';
        }

        if (! $setting->hasValidCertificate()) {
            $problems[] = $setting->certificate_expires_at === null ? 'Envie o certificado digital A1 da empresa.' : 'O certificado digital está vencido. Envie um certificado vigente.';
        }

        if ($type !== DocumentType::Nfse && blank($setting->state_registration)) {
            $problems[] = 'Informe a inscrição estadual do emitente (obrigatória na NF-e e na NFC-e).';
        }

        if ($setting->tax_settings_confirmed_at === null) {
            $problems[] = 'Confirme os dados tributários (regime e padrões) nas configurações fiscais.';
        }

        $problems = [...$problems, ...$this->ibsCbsBlockers($setting, $type)];

        if ($type === DocumentType::Nfse && blank($setting->nfse['taxation_type'] ?? null)) {
            $problems[] = 'Informe o tipo de tributação da NFS-e.';
        }

        if ($type === DocumentType::Nfce && (blank($setting->nfce_csc_id) || blank($setting->nfce_csc))) {
            $problems[] = 'Informe o ID e o CSC da NFC-e (fornecidos pela SEFAZ).';
        }

        return $problems;
    }

    /**
     * IBS/CBS (Reforma Tributária). Nenhum código é presumido: no Regime Normal, o tratamento precisa ser definido com
     * o contador (enviar os campos ou não exigido no momento); quando o envio é escolhido, CST e classificação
     * tributária são exigidos (na NFS-e, também o indicador da operação; nos itens, por item ou pelo padrão).
     *
     * @return list<string>
     */
    public function ibsCbsBlockers(FiscalSetting $setting, DocumentType $type): array
    {
        $mode = $setting->ibsCbsMode();

        if ($mode === null) {
            return $setting->isRegimeNormal() ? ['Defina com o contador o tratamento do IBS/CBS (Reforma Tributária) nas configurações fiscais.'] : [];
        }

        if ($mode !== FiscalSetting::IBS_CBS_SEND || $type !== DocumentType::Nfse) {
            return [];
        }

        $missing = array_filter(['CST' => $setting->ibs_cbs['nfse_cst'] ?? null, 'classificação tributária' => $setting->ibs_cbs['nfse_classification'] ?? null, 'indicador da operação' => $setting->ibs_cbs['nfse_operation_indicator'] ?? null], 'blank');

        return $missing === [] ? [] : ['Informe '.implode(', ', array_keys($missing)).' do IBS/CBS da NFS-e (fornecidos pelo contador).'];
    }

    /**
     * Roteiro de preparação da empresa, na ordem em que o cliente resolve: cada etapa com a situação, o motivo e onde
     * resolver. `done`: concluída; `pending`: impede a emissão; `attention`: não impede, mas pede ação; `skipped`:
     * não se aplica aos tipos habilitados.
     *
     * @return list<array{key: string, label: string, status: string, detail: string, anchor: string|null}>
     */
    public function checklist(FiscalSetting $setting): array
    {
        $types = array_values(array_filter(DocumentType::cases(), fn (DocumentType $type): bool => $setting->enables($type)));
        $sefaz = array_values(array_filter($types, fn (DocumentType $type): bool => $type !== DocumentType::Nfse));
        $nfse = in_array(DocumentType::Nfse, $types, true);
        $availability = $this->providers->availability($setting->provider ?? 'spedy');
        $step = fn (string $key, string $label, string $status, string $detail, ?string $anchor = null): array => ['key' => $key, 'label' => $label, 'status' => $status, 'detail' => $detail, 'anchor' => $anchor];
        $steps = [];

        $missing = array_keys(array_filter([
            'razão social' => $setting->legal_name, 'CNPJ' => strlen((string) $setting->cnpj) === 14 ? $setting->cnpj : null, 'CEP' => $setting->address['postal_code'] ?? null,
            'logradouro' => $setting->address['street'] ?? null, 'número' => $setting->address['number'] ?? null, 'bairro' => $setting->address['district'] ?? null,
            'código IBGE do município' => $setting->city_code,
        ], 'blank'));
        $steps[] = $step('company', 'Dados da empresa', $missing === [] ? 'done' : 'pending', $missing === [] ? 'Razão social, CNPJ e endereço fiscal informados.' : 'Falta: '.implode(', ', $missing).'.', 'emitente');

        if ($types === []) {
            $steps[] = $step('types', 'Documentos utilizados', 'pending', 'Escolha quais documentos a empresa vai emitir (NF-e, NFC-e e/ou NFS-e).', 'emissao');
        }

        $registrations = [];
        $status = 'done';

        if ($sefaz !== []) {
            $registrations[] = blank($setting->state_registration) ? 'Inscrição estadual não informada (obrigatória na NF-e e na NFC-e).' : 'Inscrição estadual informada.';
            $status = blank($setting->state_registration) ? 'pending' : $status;
        }

        if ($nfse) {
            $registrations[] = blank($setting->municipal_registration) ? 'Inscrição municipal não informada: a maioria das prefeituras exige para a NFS-e.' : 'Inscrição municipal informada.';
            $status = blank($setting->municipal_registration) && $status === 'done' ? 'attention' : $status;
        }

        $steps[] = $step('registrations', 'Inscrições fiscais', $types === [] ? 'skipped' : $status, $registrations === [] ? 'Depende dos documentos habilitados.' : implode(' ', $registrations), 'emitente');

        $accreditation = [];
        $status = 'done';

        if ($sefaz !== []) {
            $confirmed = (bool) ($setting->readiness['sefaz_accreditation'] ?? false);
            $accreditation[] = $confirmed ? 'Credenciamento na SEFAZ confirmado pela empresa.' : 'Confirme o credenciamento como emissor de NF-e/NFC-e na SEFAZ do estado (feito pelo contador).';
            $status = $confirmed ? $status : 'attention';
        }

        if ($nfse) {
            $confirmed = (bool) ($setting->readiness['city_accreditation'] ?? false);
            $accreditation[] = $confirmed ? 'Autorização para NFS-e na prefeitura confirmada pela empresa.' : 'Confirme a autorização para emitir NFS-e na prefeitura (ou no Emissor Nacional).';
            $status = $confirmed ? $status : 'attention';
        }

        $steps[] = $step('accreditation', 'Credenciamento', $types === [] ? 'skipped' : $status, $accreditation === [] ? 'Depende dos documentos habilitados.' : implode(' ', $accreditation), 'credenciamento');

        $warningDays = (int) config('fiscal.certificate_warning_days', 30);
        $steps[] = match (true) {
            $setting->certificate_expires_at === null => $step('certificate', 'Certificado digital', 'pending', 'Envie o certificado A1 (.pfx) da empresa. Ele vai direto ao provedor; o VetorFlex guarda só titular e validade.', 'certificado'),
            $setting->certificate_expires_at->isPast() => $step('certificate', 'Certificado digital', 'pending', 'Certificado vencido em '.$setting->certificate_expires_at->format('d/m/Y').'. Envie um certificado vigente.', 'certificado'),
            $setting->certificate_expires_at->lt(now()->addDays($warningDays)) => $step('certificate', 'Certificado digital', 'attention', 'Certificado vence em '.$setting->certificate_expires_at->format('d/m/Y').'. Renove antes para não interromper a emissão.', 'certificado'),
            default => $step('certificate', 'Certificado digital', 'done', 'Certificado válido até '.$setting->certificate_expires_at->format('d/m/Y').'.', 'certificado'),
        };

        $tax = [];
        $status = 'done';

        if (blank($setting->tax_regime)) {
            [$tax[], $status] = ['Selecione o regime tributário.', 'pending'];
        }

        if ($setting->tax_settings_confirmed_at === null) {
            [$tax[], $status] = ['Revise os padrões tributários com o contador e confirme.', 'pending'];
        }

        if ($setting->ibsCbsMode() === null) {
            $tax[] = $setting->isRegimeNormal() ? 'Defina com o contador o tratamento do IBS/CBS (obrigatório para o Regime Normal).' : 'IBS/CBS: confirme com o contador se a empresa já deve informar os campos.';
            $status = $setting->isRegimeNormal() ? 'pending' : ($status === 'done' ? 'attention' : $status);
        }

        $steps[] = $step('tax', 'Configuração tributária', $status, $tax === [] ? 'Regime, padrões e IBS/CBS confirmados'.($setting->tax_settings_confirmed_by ? " por {$setting->tax_settings_confirmed_by}" : '').'.' : implode(' ', $tax), $setting->tax_settings_confirmed_at !== null && filled($setting->tax_regime) ? 'ibs-cbs' : 'tributacao');

        $withoutSeries = array_map(fn (DocumentType $type): string => $type->shortLabel(), array_filter($types, fn (DocumentType $type): bool => blank($setting->series[$type->value] ?? null)));
        $steps[] = $step('series', 'Séries e numeração', $types === [] ? 'skipped' : ($withoutSeries === [] ? 'done' : 'attention'), $withoutSeries === []
            ? 'Séries definidas. A numeração é feita pelo provedor; confirme com o contador o próximo número se a empresa já emitia em outro sistema.'
            : 'Sem série definida para '.implode(', ', $withoutSeries).' (será usada a série 1).', 'emissao');

        $steps[] = in_array(DocumentType::Nfce, $types, true)
            ? $step('csc', 'CSC da NFC-e', blank($setting->nfce_csc_id) || blank($setting->nfce_csc) ? 'pending' : 'done', blank($setting->nfce_csc_id) || blank($setting->nfce_csc) ? 'Informe o ID e o CSC gerados no portal da SEFAZ do estado.' : 'ID e CSC informados.', 'nfce')
            : $step('csc', 'CSC da NFC-e', 'skipped', 'NFC-e não habilitada.', 'nfce');

        $nfseMissing = array_keys(array_filter(['item da lista de serviços' => $setting->nfse['service_code'] ?? null, 'alíquota de ISS' => $setting->nfse['iss_rate'] ?? null, 'tipo de tributação' => $setting->nfse['taxation_type'] ?? null, 'município (IBGE)' => $setting->city_code], 'blank'));
        $steps[] = $nfse
            ? $step('city', 'Município da NFS-e', $nfseMissing === [] ? 'done' : 'pending', $nfseMissing === [] ? 'Município e padrões da NFS-e informados. A cobertura do município é confirmada pelo provedor na homologação.' : 'Falta: '.implode(', ', $nfseMissing).'.', 'nfse')
            : $step('city', 'Município da NFS-e', 'skipped', 'NFS-e não habilitada.', 'nfse');

        $steps[] = match (true) {
            $availability === null || ! $availability->is_available || $availability->ownerKey() === null => $step('integration', 'Integração Spedy', 'pending', 'A emissão fiscal ainda não está disponível na plataforma. Contate o suporte.'),
            ! $setting->isRegistered() => $step('integration', 'Integração Spedy', 'pending', $setting->registration_error ? "Cadastro do emitente recusado: {$setting->registration_error}" : 'Cadastre a empresa como emissora no provedor (botão "Cadastrar emitente").', 'integracao'),
            default => $step('integration', 'Integração Spedy', 'done', 'Empresa cadastrada como emissora ('.($setting->provider_environment === 'production' ? 'conta de produção' : 'sandbox').').', 'integracao'),
        };

        $homologated = $this->homologatedTypes($setting);
        $pendingTypes = array_map(fn (DocumentType $type): string => $type->shortLabel(), array_filter($types, fn (DocumentType $type): bool => ! in_array($type->value, $homologated, true)));
        $released = array_map(fn (DocumentType $type): string => $type->shortLabel(), array_filter($types, fn (DocumentType $type): bool => $setting->isReleasedFor($type)));
        $steps[] = $step('homologation', 'Homologação', $types === [] ? 'skipped' : ($pendingTypes === [] ? 'done' : 'attention'), match (true) {
            $types === [] => 'Depende dos documentos habilitados.',
            $pendingTypes !== [] => 'Emita em homologação e confira o resultado: falta '.implode(', ', $pendingTypes).'. A produção é liberada pela plataforma depois disso.',
            $released !== [] => 'Homologação concluída. Produção liberada para '.implode(', ', $released).'.',
            default => 'Homologação concluída. Aguarde a liberação de produção pela plataforma.',
        });

        return $steps;
    }

    /**
     * Situação de cada categoria de edição da configuração fiscal (o roteiro completo continua em checklist()).
     * Prioridade: pendente > atenção > concluída > não se aplica.
     *
     * @param  list<array{key: string, label: string, status: string, detail: string, anchor: string|null}>  $checklist
     * @return list<array{key: string, label: string, status: string, detail: string}>
     */
    public function categories(FiscalSetting $setting, array $checklist): array
    {
        $step = fn (string $key): array => collect($checklist)->firstWhere('key', $key) ?? ['status' => 'skipped', 'detail' => ''];
        $types = array_values(array_filter(DocumentType::cases(), fn (DocumentType $type): bool => $setting->enables($type)));
        $sefazTypes = array_values(array_filter($types, fn (DocumentType $type): bool => $type !== DocumentType::Nfse));
        $identifier = $setting->provider ?? 'spedy';
        $notReleased = array_map(fn (DocumentType $type): string => $type->shortLabel(), array_filter($types, fn (DocumentType $type): bool => ! $this->providers->allowsType($identifier, $type)));
        $withoutSeries = array_map(fn (DocumentType $type): string => $type->shortLabel(), array_filter($sefazTypes, fn (DocumentType $type): bool => blank($setting->series[$type->value] ?? null)));
        $ibsMode = $setting->ibsCbsMode();
        $regimeConfirmed = filled($setting->tax_regime) && $setting->tax_settings_confirmed_at !== null;

        $categories = [
            ['key' => 'emitter', 'label' => 'Dados do emitente', 'status' => $this->worst([$step('company')['status'], $step('registrations')['status']]), 'detail' => $step('company')['status'] === 'done' ? $step('registrations')['detail'] : $step('company')['detail']],
            ['key' => 'modalities', 'label' => 'Modalidades fiscais', 'status' => match (true) {
                $types === [] => 'pending',
                $notReleased !== [] => 'attention',
                default => 'done',
            }, 'detail' => match (true) {
                $types === [] => 'Escolha ao menos uma modalidade (NF-e, NFC-e ou NFS-e).',
                $notReleased !== [] => 'Não liberadas pela plataforma: '.implode(', ', $notReleased).'.',
                default => 'Emitindo: '.implode(', ', array_map(fn (DocumentType $type): string => $type->shortLabel(), $types)).'.',
            }],
            ['key' => 'certificate', 'label' => 'Certificado digital', 'status' => $step('certificate')['status'], 'detail' => $step('certificate')['detail']],
            ['key' => 'tax', 'label' => 'Regime e configuração tributária', 'status' => match (true) {
                ! filled($setting->tax_regime) => 'pending',
                ! $regimeConfirmed => 'pending',
                default => 'done',
            }, 'detail' => match (true) {
                ! filled($setting->tax_regime) => 'Selecione o regime tributário.',
                ! $regimeConfirmed => 'Revise os padrões tributários com o contador e confirme.',
                default => 'Regime confirmado'.($setting->tax_settings_confirmed_by ? " por {$setting->tax_settings_confirmed_by}" : '').'.',
            }],
            ['key' => 'ibs_cbs', 'label' => 'Reforma tributária (IBS/CBS)', 'status' => match (true) {
                $ibsMode !== null => 'done',
                $setting->isRegimeNormal() => 'pending',
                default => 'attention',
            }, 'detail' => match (true) {
                $ibsMode !== null => 'Tratamento definido pelo contador.',
                $setting->isRegimeNormal() => 'Obrigatório no Regime Normal: defina com o contador.',
                default => 'Confirme com o contador se a empresa já deve informar IBS/CBS.',
            }],
            ['key' => 'nfse', 'label' => 'NFS-e', 'status' => $step('city')['status'], 'detail' => $step('city')['detail']],
            ['key' => 'sefaz', 'label' => 'NF-e e NFC-e', 'status' => $sefazTypes === [] ? 'skipped' : $this->worst([$withoutSeries === [] ? 'done' : 'attention', $step('csc')['status'], $step('accreditation')['status']]), 'detail' => match (true) {
                $sefazTypes === [] => 'NF-e e NFC-e não habilitadas.',
                $withoutSeries !== [] => 'Sem série definida para '.implode(', ', $withoutSeries).' (será usada a série 1).',
                $step('csc')['status'] === 'pending' => $step('csc')['detail'],
                default => $step('accreditation')['detail'],
            }],
        ];

        return $categories;
    }

    /**
     * Tipos com evidência de homologação: ao menos um documento autorizado no ambiente de homologação.
     *
     * @return list<string>
     */
    public function homologatedTypes(FiscalSetting $setting): array
    {
        return array_values(array_map('strval', FiscalDocument::query()->where('company_id', $setting->company_id)->where('environment', 'homologation')
            ->whereIn('status', [FiscalStatus::Authorized, FiscalStatus::CancelRequested, FiscalStatus::Cancelled])
            ->distinct()->pluck('type')->map(fn (mixed $type): string => $type instanceof DocumentType ? $type->value : (string) $type)->all()));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function ibsCbs(array $data): array
    {
        $mode = in_array($data['mode'] ?? null, [FiscalSetting::IBS_CBS_SEND, FiscalSetting::IBS_CBS_NOT_REQUIRED], true) ? $data['mode'] : null;
        $digits = fn (string $key): ?string => filled($data[$key] ?? null) ? (string) preg_replace('/\D+/', '', (string) $data[$key]) : null;

        return ['mode' => $mode, 'cst' => $digits('cst'), 'classification' => $digits('classification'), 'nfse_cst' => $digits('nfse_cst'), 'nfse_classification' => $digits('nfse_classification'), 'nfse_operation_indicator' => $digits('nfse_operation_indicator')];
    }

    /**
     * @param  list<string>  $statuses
     */
    private function worst(array $statuses): string
    {
        $priority = ['skipped' => 0, 'done' => 1, 'attention' => 2, 'pending' => 3];

        return collect($statuses)->sortByDesc(fn (string $status): int => $priority[$status] ?? 0)->first() ?? 'skipped';
    }

    private function provider(FiscalSetting $setting): FiscalProvider
    {
        $identifier = $setting->provider ?? 'spedy';

        if (! $this->providers->isAvailable($identifier)) {
            throw ValidationException::withMessages(['provider' => 'A emissão fiscal ainda não está disponível na plataforma. Contate o suporte.']);
        }

        return $this->providers->get($identifier);
    }
}
