<?php

namespace App\Http\Controllers\Fiscal;

use App\Models\User;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use App\Modules\Fiscal\Providers\Spedy\SpedyPayloadBuilder;
use App\Modules\Fiscal\Services\FiscalModule;
use App\Modules\Fiscal\Services\FiscalReleaseService;
use App\Modules\Fiscal\Services\FiscalSettingsService;
use App\Modules\Fiscal\Support\FiscalPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuração fiscal da empresa: emitente, regime, tipos, séries, padrões tributários confirmados, cadastro no
 * provedor e certificado A1 (enviado direto ao provedor; arquivo e senha não são gravados nem registrados em log).
 */
class FiscalSettingsController extends FiscalController
{
    public function __construct(private FiscalSettingsService $settings, private FiscalModule $module) {}

    public function edit(Request $request, FiscalPresenter $presenter, FiscalProviderRegistry $providers): Response
    {
        $setting = $this->module->settings($this->company($request));
        $availability = $providers->availability($setting->provider ?? 'spedy');
        $checklist = $this->settings->checklist($setting);

        return Inertia::render('fiscal/settings', [
            'settings' => $presenter->settings($setting),
            'types' => $presenter->types(),
            'platform' => [
                'available' => $availability?->is_available === true && $availability->ownerKey() !== null,
                'environment' => $availability?->environment,
                'types' => $availability === null ? [] : ($availability->document_types ?? []),
                'provider' => $availability?->name,
            ],
            'readiness' => array_map(fn (DocumentType $type): array => ['type' => $type->value, 'label' => $type->shortLabel(), 'blockers' => $this->settings->blockers($setting, $type)], DocumentType::cases()),
            'checklist' => $checklist,
            'categories' => $this->settings->categories($setting, $checklist),
            'responsible' => [
                'name' => $setting->responsible?->name,
                'is_me' => $setting->responsible_user_id === $request->user()->id,
                'email_verified' => $setting->responsible?->email_verified_at !== null,
                'identity_verified_at' => $setting->identity_verified_at?->toIso8601String(),
                'my_email_verified' => $request->user()->email_verified_at !== null,
            ],
            'taxRegimes' => [
                ['value' => 'simplesNacional', 'label' => 'Simples Nacional'],
                ['value' => 'simplesNacionalExcessoSublimite', 'label' => 'Simples Nacional — excesso de sublimite'],
                ['value' => 'simplesNacionalMEI', 'label' => 'MEI'],
                ['value' => 'regimeNormal', 'label' => 'Regime Normal (Lucro Presumido ou Real)'],
            ],
            'taxationTypes' => array_map(fn (string $value): array => ['value' => $value, 'label' => match ($value) {
                'taxationInMunicipality' => 'Tributado no município',
                'taxationOutsideMunicipality' => 'Tributado fora do município',
                'exemption' => 'Isento',
                'immune' => 'Imune',
                'suspendedByCourt' => 'Exigibilidade suspensa por decisão judicial',
                'suspendedByAdministrativeProcedure' => 'Exigibilidade suspensa por procedimento administrativo',
                'exportation' => 'Exportação',
                default => 'Não incidência',
            }], SpedyPayloadBuilder::TAXATION_TYPES),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'legal_name' => ['sometimes', 'required', 'string', 'max:80'],
            'trade_name' => ['nullable', 'string', 'max:80'],
            'cnpj' => ['sometimes', 'required', 'string', 'regex:/^\D*(\d\D*){14}$/'],
            'state_registration' => ['nullable', 'string', 'max:20'],
            'municipal_registration' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'required', 'array'],
            'address.postal_code' => ['required_with:address', 'string', 'max:10'],
            'address.street' => ['required_with:address', 'string', 'max:100'],
            'address.number' => ['required_with:address', 'string', 'max:10'],
            'address.complement' => ['nullable', 'string', 'max:150'],
            'address.district' => ['required_with:address', 'string', 'max:100'],
            'address.city' => ['required_with:address', 'string', 'max:100'],
            'address.state' => ['required_with:address', 'string', 'size:2'],
            'city_code' => ['sometimes', 'required', 'digits:7'],
            'tax_regime' => ['sometimes', 'required', Rule::in(SpedyPayloadBuilder::TAX_REGIMES)],
            'environment' => ['sometimes', 'required', Rule::in(['homologation', 'production'])],
            'enabled_types' => ['sometimes', 'array'],
            'enabled_types.*' => [Rule::enum(DocumentType::class)],
            'series' => ['sometimes', 'array'],
            'series.*' => ['nullable', 'string', 'regex:/^\d{1,3}$/'],
            'nfse' => ['sometimes', 'array'],
            'nfse.service_code' => ['nullable', 'regex:/^\d{1,2}\.?\d{2}$/'],
            'nfse.iss_rate' => ['nullable', 'decimal:0,4', 'between:0,5'],
            'nfse.taxation_type' => ['nullable', Rule::in(SpedyPayloadBuilder::TAXATION_TYPES)],
            'nfse.issue_type' => ['nullable', Rule::in(['annfs', 'normal'])],
            'product_defaults' => ['sometimes', 'array'],
            'product_defaults.unit' => ['nullable', 'string', 'max:6'],
            'product_defaults.tax_unit' => ['nullable', 'string', 'max:6'],
            'product_defaults.origin' => ['nullable', 'integer', 'between:0,8'],
            'product_defaults.cfop' => ['nullable', 'regex:/^5\d{3}$/'],
            'product_defaults.icms_situation' => ['nullable', 'regex:/^(\d{2}|\d{3})$/'],
            'product_defaults.pis_situation' => ['nullable', 'digits:2'],
            'product_defaults.cofins_situation' => ['nullable', 'digits:2'],
            'nfce_csc_id' => ['nullable', 'string', 'max:10'],
            'nfce_csc' => ['nullable', 'string', 'max:60'],
            'ibs_cbs' => ['sometimes', 'array'],
            'ibs_cbs.mode' => ['nullable', Rule::in([FiscalSetting::IBS_CBS_SEND, FiscalSetting::IBS_CBS_NOT_REQUIRED])],
            'ibs_cbs.cst' => ['nullable', 'digits:3'],
            'ibs_cbs.classification' => ['nullable', 'digits:6'],
            'ibs_cbs.nfse_cst' => ['nullable', 'digits:3'],
            'ibs_cbs.nfse_classification' => ['nullable', 'digits:6'],
            'ibs_cbs.nfse_operation_indicator' => ['nullable', 'digits_between:1,6'],
            'readiness' => ['sometimes', 'array'],
            'readiness.sefaz_accreditation' => ['nullable', 'boolean'],
            'readiness.city_accreditation' => ['nullable', 'boolean'],
        ], [
            'ibs_cbs.cst.digits' => 'O CST do IBS/CBS tem 3 dígitos.',
            'ibs_cbs.classification.digits' => 'A classificação tributária (cClassTrib) tem 6 dígitos.',
            'ibs_cbs.nfse_cst.digits' => 'O CST do IBS/CBS tem 3 dígitos.',
            'ibs_cbs.nfse_classification.digits' => 'A classificação tributária (cClassTrib) tem 6 dígitos.',
            'ibs_cbs.nfse_operation_indicator.digits_between' => 'O indicador da operação é numérico (informado pelo contador).', 'cnpj.regex' => 'Informe um CNPJ com 14 dígitos.', 'city_code.digits' => 'O código IBGE do município tem 7 dígitos.', 'product_defaults.cfop.regex' => 'CFOP padrão: operação interna de saída (5xxx). O interestadual é ajustado na emissão.']);
        $this->settings->save($this->company($request), $request->user(), $validated);
        $this->toast('Configuração fiscal salva.');

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $this->settings->confirmTaxSettings($this->company($request), $request->user());
        $this->toast('Dados tributários confirmados.');

        return back();
    }

    public function register(Request $request): RedirectResponse
    {
        $this->settings->registerIssuer($this->company($request), $request->user());
        $this->toast('Empresa cadastrada como emissora no provedor fiscal.');

        return back();
    }

    /** O usuário atual passa a ser o responsável pela emissão; sem e-mail confirmado, recebe o link. */
    public function responsible(Request $request, FiscalReleaseService $release): RedirectResponse
    {
        $company = $this->company($request);
        $release->assignResponsible($company, $this->module->settings($company), $request->user());
        $this->toast($request->user()->email_verified_at === null ? "Enviamos um link de confirmação para {$request->user()->email}. Ele vale por 60 minutos." : 'Você é o responsável pela emissão fiscal desta empresa.');

        return back();
    }

    /** Link assinado do e-mail de confirmação do responsável. */
    public function verifyResponsible(Request $request, User $user, string $hash, FiscalReleaseService $release): RedirectResponse
    {
        abort_unless($request->user()?->id === $user->id, 403);
        $release->confirmEmail($user, $hash);
        $this->toast('E-mail confirmado. A plataforma ainda confere a identidade do responsável antes de liberar a produção.');

        return to_route('fiscal.dashboard');
    }

    public function certificate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'certificate' => ['required', 'file', 'max:100', 'extensions:pfx,p12'],
            'password' => ['required', 'string', 'max:100'],
        ], ['certificate.required' => 'Selecione o arquivo do certificado A1 (.pfx).', 'password.required' => 'Informe a senha do certificado.']);
        $contents = (string) file_get_contents($validated['certificate']->getRealPath());
        $setting = $this->settings->uploadCertificate($this->company($request), $request->user(), $contents, (string) $validated['password']);
        $this->toast('Certificado aceito, válido até '.$setting->certificate_expires_at?->format('d/m/Y').'.');

        return back();
    }
}
