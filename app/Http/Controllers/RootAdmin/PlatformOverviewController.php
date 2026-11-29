<?php

namespace App\Http\Controllers\RootAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Core\Models\AuditLog;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Visão geral da plataforma, somente com dados reais do banco: empresas, usuários, uso dos módulos e a situação
 * comercial das assinaturas (sem misturar com os números operacionais dos assinantes).
 */
class PlatformOverviewController extends Controller
{
    public function __invoke(): Response
    {
        $activeModules = DB::table('company_modules')->whereNull('deactivated_at')
            ->selectRaw('platform_module_id, count(*) as total')->groupBy('platform_module_id')->pluck('total', 'platform_module_id');

        return Inertia::render('root-admin/overview', [
            'companies' => Company::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'users' => [
                'total' => User::query()->count(),
                'root_admins' => User::query()->where('is_root_admin', true)->count(),
                'without_company' => User::query()->where('is_root_admin', false)->whereDoesntHave('companies')->count(),
                'verified' => User::query()->whereNotNull('email_verified_at')->count(),
            ],
            'modules' => PlatformModule::query()->orderBy('sort_order')->get()->map(fn (PlatformModule $module): array => [
                'id' => $module->id,
                'name' => $module->name,
                'development_status' => $module->development_status,
                'commercially_available' => (bool) $module->commercially_available,
                'active_companies' => (int) ($activeModules[$module->id] ?? 0),
            ])->values()->all(),
            'commercial' => $this->commercial(),
            'recent' => AuditLog::query()->with(['user:id,name', 'company:id,name'])->latest('occurred_at')->latest('id')->limit(10)->get()
                ->map(fn (AuditLog $log): array => AuditLogController::present($log))->values()->all(),
        ]);
    }

    /**
     * Situação comercial da plataforma (assinaturas da VetorFlex), separada dos indicadores operacionais dos
     * assinantes. Não há cobrança automática nem registro de cancelamento de contrato: "encerrados sem contratação"
     * são testes vencidos, e a receita recorrente é uma estimativa pelos preços do catálogo.
     *
     * @return array<string, mixed>
     */
    private function commercial(): array
    {
        $now = now();
        $trialing = Company::query()->where('commercial_status', CommercialStatus::Trial)->where(fn ($query) => $query->whereNull('trial_ends_at')->orWhere('trial_ends_at', '>=', $now))->count();
        $contracted = Company::query()->where('commercial_status', CommercialStatus::Active)->count();
        $expired = Company::query()->where(fn ($query) => $query->where('commercial_status', CommercialStatus::Expired)
            ->orWhere(fn ($query) => $query->where('commercial_status', CommercialStatus::Trial)->where('trial_ends_at', '<', $now)))->count();
        $convertedFromTrial = Company::query()->whereNotNull('trial_started_at')->whereNotNull('contracted_at')->count();
        $decided = $convertedFromTrial + $expired;
        $prices = DB::table('company_modules')->join('companies', 'companies.id', '=', 'company_modules.company_id')
            ->join('platform_modules', 'platform_modules.id', '=', 'company_modules.platform_module_id')
            ->whereNull('company_modules.deactivated_at')->where('companies.commercial_status', CommercialStatus::Active->value)->where('companies.status', 'active')
            ->selectRaw('sum(platform_modules.monthly_price) as total, sum(case when platform_modules.monthly_price is null then 1 else 0 end) as without_price, count(*) as modules')->first();
        $distribution = DB::query()->fromSub(
            DB::table('company_modules')->whereNull('deactivated_at')->selectRaw('company_id, count(*) as modules')->groupBy('company_id'),
            'per_company',
        )->selectRaw('modules, count(*) as companies')->groupBy('modules')->orderBy('modules')->get();

        return [
            'trialing' => $trialing,
            'contracted' => $contracted,
            'expired' => $expired,
            'suspended' => Company::query()->where('status', 'suspended')->count(),
            'new_last_30_days' => Company::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
            'conversion_rate' => $decided === 0 ? null : round($convertedFromTrial * 100 / $decided, 1),
            'mrr' => $prices !== null && (int) $prices->modules > 0 && $prices->total !== null ? number_format((float) $prices->total, 2, '.', '') : null,
            'mrr_modules_without_price' => (int) ($prices->without_price ?? 0),
            'modules_per_company' => $distribution->map(fn (object $row): array => ['modules' => (int) $row->modules, 'companies' => (int) $row->companies])->values()->all(),
        ];
    }
}
