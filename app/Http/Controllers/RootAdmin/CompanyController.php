<?php

namespace App\Http\Controllers\RootAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RootAdmin\StoreCompanyRequest;
use App\Models\User;
use App\Modules\Commercial\Data\ProvisioningRequest;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Notifications\CompanyCreatedNotification;
use App\Modules\Commercial\Notifications\CompanyInvitation;
use App\Modules\Commercial\Services\CompanyProvisioning;
use App\Modules\Commercial\Services\TrialService;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Services\FiscalModule;
use App\Modules\Fiscal\Services\FiscalReleaseService;
use App\Modules\Fiscal\Support\RootAdminFiscalPresenter;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Payments\Models\PaymentCharge;
use App\Modules\Payments\Models\PaymentProviderAccount;
use App\Modules\Tenancy\Enums\CompanyRole;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Models\CompanyMembership;
use App\Modules\Tenancy\Services\MemberAdministrationService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Empresas da plataforma: cadastro, edição, suspensão e reativação. Suspender bloqueia o acesso dos usuários da
 * empresa (as rotas empresariais respondem 404) e preserva todos os dados.
 */
class CompanyController extends Controller
{
    public const STATUSES = ['active', 'suspended'];

    public function index(Request $request, TrialService $trials): Response
    {
        Gate::authorize('viewAny', Company::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'commercial' => ['nullable', Rule::in(['trial', 'active', 'expired', 'suspended'])],
            'module' => ['nullable', 'integer', Rule::exists('platform_modules', 'id')],
            'sort' => ['nullable', Rule::in(['name', 'status', 'commercial', 'trial_ends_at', 'users'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $modules = PlatformModule::query()->orderBy('sort_order')->get(['id', 'identifier', 'name', 'development_status', 'dependencies', 'optional_integrations', 'monthly_price']);
        $commercial = $filters['commercial'] ?? null;
        $direction = $filters['direction'] ?? 'asc';
        $sort = $filters['sort'] ?? 'name';
        $now = now();

        $companies = Company::query()
            ->with(['moduleAssignments' => fn (HasMany $query) => $query->whereNull('deactivated_at')])
            ->withCount('users')
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->whereSearch($term))
            ->when($commercial === 'suspended', fn (Builder $query) => $query->where('status', 'suspended'))
            ->when(in_array($commercial, ['trial', 'active', 'expired'], true), fn (Builder $query) => $query->whereEffectiveCommercialStatus(CommercialStatus::from($commercial)))
            ->when($filters['module'] ?? null, fn (Builder $query, int $moduleId) => $query->withActiveModule($moduleId))
            ->when($sort === 'status', fn (Builder $query) => $query->orderBy('status', $direction))
            ->when($sort === 'commercial', fn (Builder $query) => $query->orderByRaw(Company::effectiveCommercialStatusSql().($direction === 'asc' ? ' ASC' : ' DESC'), [$now]))
            ->when($sort === 'trial_ends_at', fn (Builder $query) => $query->orderByRaw($direction === 'asc' ? 'trial_ends_at IS NULL, trial_ends_at ASC' : 'trial_ends_at IS NULL, trial_ends_at DESC'))
            ->when($sort === 'users', fn (Builder $query) => $query->orderBy('users_count', $direction))
            ->when($sort === 'name', fn (Builder $query) => $query->orderBy('name', $direction))
            ->orderBy('id')
            ->paginate(20)->withQueryString()
            ->through(function (Company $company) use ($trials, $modules): array {
                $active = $company->moduleAssignments->pluck('platform_module_id');
                $prices = $modules->whereIn('id', $active)->pluck('monthly_price')->filter(fn (mixed $price): bool => $price !== null);

                return [
                    ...$company->only(['id', 'name', 'slug', 'status', 'timezone', 'origin']),
                    'users_count' => $company->users_count,
                    'active_modules' => $active,
                    'subscription' => $trials->summary($company),
                    'contracted_at' => $company->contracted_at?->toIso8601String(),
                    'monthly_total' => $prices->isEmpty() ? null : CommercialMath::money((string) $prices->reduce(fn (BigDecimal $sum, mixed $price): BigDecimal => $sum->plus((string) $price), BigDecimal::zero())),
                ];
            });

        return Inertia::render('root-admin/companies', [
            'companies' => $companies,
            'counts' => [
                'trial' => Company::query()->whereEffectiveCommercialStatus(CommercialStatus::Trial)->count(),
                'active' => Company::query()->whereEffectiveCommercialStatus(CommercialStatus::Active)->count(),
                'expired' => Company::query()->whereEffectiveCommercialStatus(CommercialStatus::Expired)->count(),
                'suspended' => Company::query()->where('status', 'suspended')->count(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? null,
                'commercial' => $commercial,
                'module' => $filters['module'] ?? null,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'modules' => $modules,
            'trialDays' => (int) config('commercial.trial_days'),
        ]);
    }

    /** Categorias da página de detalhes da empresa. Cada uma reaproveita o cadastro, a ação ou o componente já existente. */
    public const TABS = ['details', 'modules', 'users', 'subscription', 'payments', 'fiscal', 'history'];

    /**
     * Administração individual da empresa, por categoria. Apresenta o que já existe; a única exceção é a configuração
     * fiscal, preparada com os padrões quando o módulo fiscal está ativo, para que a plataforma autorize os tipos de
     * nota antes de a empresa cadastrar o emitente.
     */
    public function show(Request $request, Company $company, TrialService $trials, RootAdminFiscalPresenter $fiscal, FiscalReleaseService $release, FiscalModule $fiscalModule): Response
    {
        Gate::authorize('viewAny', Company::class);
        $tab = $request->validate(['tab' => ['nullable', Rule::in(self::TABS)]])['tab'] ?? 'details';
        $modules = PlatformModule::query()->orderBy('sort_order')->get(['id', 'identifier', 'name', 'development_status', 'dependencies', 'optional_integrations', 'monthly_price']);
        $active = $company->moduleAssignments()->whereNull('deactivated_at')->pluck('platform_module_id');
        $setting = $fiscalModule->isEnabled($company)
            ? $fiscalModule->settings($company)->load('company:id,name')
            : FiscalSetting::query()->with('company:id,name')->where('company_id', $company->id)->first();

        return Inertia::render('root-admin/company-show', [
            'tab' => $tab,
            'company' => [
                ...$company->only(['id', 'name', 'slug', 'status', 'timezone', 'currency', 'document', 'origin']),
                'created_at' => $company->created_at?->toIso8601String(),
                'contracted_at' => $company->contracted_at?->toIso8601String(),
                'users_count' => $company->users()->count(),
                'owners_count' => $company->owners()->count(),
                'subscription' => $trials->summary($company),
                'active_modules' => $active->values()->all(),
                'monthly_total' => $this->monthlyTotal($modules, $active),
            ],
            'modules' => $modules->map(fn (PlatformModule $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                'dependencies' => $module->dependencies ?? [],
                'optional_integrations' => $module->optional_integrations ?? [],
                'active' => $active->contains($module->id),
            ])->values()->all(),
            'members' => CompanyMembership::query()->where('company_id', $company->id)->with('user:id,name,email')->orderBy('id')->limit(100)->get()
                ->map(fn (CompanyMembership $membership): array => [
                    'id' => $membership->user_id,
                    'name' => $membership->user->name,
                    'email' => $membership->user->email,
                    'role' => ['value' => $membership->role->value, 'label' => $membership->role->label()],
                    'is_active' => (bool) $membership->is_active,
                    'can_manage' => $membership->role !== CompanyRole::Owner,
                ])->values()->all(),
            'member_roles' => array_map(fn (CompanyRole $role): array => ['value' => $role->value, 'label' => $role->label()], app(MemberAdministrationService::class)->assignableRoles(null)),
            'members_total' => CompanyMembership::query()->where('company_id', $company->id)->count(),
            'payments' => [
                'accounts' => PaymentProviderAccount::query()->where('company_id', $company->id)->orderBy('provider')->get()
                    ->map(fn (PaymentProviderAccount $account): array => [
                        'id' => $account->id,
                        'provider' => $account->provider,
                        'environment' => $account->environment,
                        'status_label' => $account->status->label(),
                        'status' => $account->status->value,
                        'last_error' => $account->last_error,
                        'is_active' => (bool) $account->is_active,
                    ])->values()->all(),
                'charges_last_30_days' => PaymentCharge::query()->where('company_id', $company->id)->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'fiscal' => $setting === null ? null : $fiscal->company($setting, $release),
            'history' => AuditLog::query()->with(['user:id,name', 'company:id,name'])->where('company_id', $company->id)
                ->latest('occurred_at')->latest('id')->limit(50)->get()
                ->map(fn (AuditLog $log): array => AuditLogController::present($log))->values()->all(),
            'trialDays' => (int) config('commercial.trial_days'),
        ]);
    }

    /** Referência mensal das aplicações ativas (soma dos valores configurados; nulo se nenhum tiver valor). */
    /**
     * @param  Collection<int, PlatformModule>  $modules
     * @param  Collection<int, int>  $active
     */
    private function monthlyTotal(Collection $modules, Collection $active): ?string
    {
        $prices = $modules->whereIn('id', $active)->pluck('monthly_price')->filter(fn (mixed $price): bool => $price !== null);

        return $prices->isEmpty() ? null : CommercialMath::money((string) $prices->reduce(fn (BigDecimal $sum, mixed $price): BigDecimal => $sum->plus((string) $price), BigDecimal::zero()));
    }

    /** Cadastro administrativo pelo mesmo serviço do cadastro público: empresa, proprietário, aplicações e teste. */
    public function store(StoreCompanyRequest $request, CompanyProvisioning $provisioning, TrialService $trials): RedirectResponse
    {
        $owner = null;
        $invite = false;

        if ($request->filled('owner_email')) {
            $email = Str::lower(trim((string) $request->validated('owner_email')));
            $owner = User::query()->where('email', $email)->first();

            if ($owner === null) {
                // O e-mail é informado pela plataforma; o responsável define a senha pelo link enviado a ele.
                $owner = User::create(['name' => (string) $request->validated('owner_name'), 'email' => $email, 'password' => Str::password(40)]);
                $owner->forceFill(['email_verified_at' => now()])->save();
                $invite = true;
            }
        }

        $trialDays = $request->validated('trial_days');
        $company = $provisioning->provision(new ProvisioningRequest(
            key: 'admin:'.$request->validated('idempotency_key', (string) Str::uuid()),
            owner: $owner,
            actor: $request->user(),
            companyName: (string) $request->validated('name'),
            modules: array_values($request->validated('modules') ?? []),
            document: $request->validated('document'),
            timezone: $request->validated('timezone') ?? 'America/Sao_Paulo',
            trialDays: $trialDays === null ? null : (int) $trialDays,
            origin: 'admin',
            onlyAvailable: false,
            slug: (string) $request->validated('slug'),
        ));
        $count = $company->moduleAssignments()->whereNull('deactivated_at')->count();

        // Novo responsável: convite com link para criar a senha. Responsável existente: confirmação da criação.
        if ($owner !== null && $invite) {
            $owner->notify(new CompanyInvitation($company, Password::broker()->createToken($owner)));
        } elseif ($owner !== null) {
            $owner->notify(new CompanyCreatedNotification($company, $trials->applicationNames($company)));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => "Empresa {$company->name} cadastrada".($count === 0 ? '. Nenhum módulo foi ativado.' : " com {$count} aplicação(ões).")]);

        return to_route('root-admin.companies.index');
    }

    public function trial(Request $request, Company $company, TrialService $trials): RedirectResponse
    {
        Gate::authorize('update', $company);
        $validated = $request->validate([
            'trial_ends_at' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:400'],
        ], ['reason.required' => 'Informe a justificativa da prorrogação.']);
        $trials->extend($company, $request->user(), CarbonImmutable::parse($validated['trial_ends_at'], $company->timezone), $validated['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Período de teste prorrogado.']);

        return to_route('root-admin.companies.index');
    }

    public function contract(Request $request, Company $company, TrialService $trials): RedirectResponse
    {
        Gate::authorize('update', $company);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:400']], ['reason.required' => 'Informe a referência da contratação.']);
        $trials->contract($company, $request->user(), $validated['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contratação registrada. Nenhuma cobrança é feita automaticamente.']);

        return to_route('root-admin.companies.index');
    }

    public function update(Request $request, Company $company, AuditService $audit): RedirectResponse
    {
        Gate::authorize('update', $company);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:80', 'alpha_dash', Rule::unique('companies', 'slug')->ignore($company->id)],
            'timezone' => ['required', 'timezone'],
        ], ['name.required' => 'Informe o nome da empresa.', 'slug.unique' => 'Este identificador já está em uso.']);
        $before = $company->only(array_keys($validated));
        $company->update($validated);
        $audit->record('company.updated', $company, $request->user(), $company, ['before' => $before, 'after' => $validated]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empresa atualizada.']);

        return to_route('root-admin.companies.index');
    }

    public function status(Request $request, Company $company, AuditService $audit): RedirectResponse
    {
        Gate::authorize('update', $company);
        $validated = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'reason' => ['required', 'string', 'max:400'],
        ], ['reason.required' => 'Informe o motivo.']);

        if ($validated['status'] === $company->status) {
            return to_route('root-admin.companies.index');
        }

        $company->update(['status' => $validated['status']]);
        $audit->record($validated['status'] === 'active' ? 'company.reactivated' : 'company.suspended', $company, $request->user(), $company, ['reason' => $validated['reason']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $validated['status'] === 'active' ? 'Empresa reativada.' : 'Empresa suspensa. Os dados foram preservados.']);

        return to_route('root-admin.companies.index');
    }
}
