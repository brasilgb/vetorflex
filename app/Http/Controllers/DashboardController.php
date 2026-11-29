<?php

namespace App\Http\Controllers;

use App\Modules\Commercial\Models\Signup;
use App\Modules\Commercial\Services\SignupService;
use App\Modules\Commercial\Services\SubscriberOverview;
use App\Modules\Core\Bi\BiPeriod;
use App\Modules\Core\Bi\BiService;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Painel inicial com a visão gerencial (BI) dos módulos que o usuário pode ver. Conclui um cadastro pendente (recuperação segura se o provisionamento falhou), seleciona a empresa
 * automaticamente quando o usuário só tem uma e mostra apenas as aplicações habilitadas. Sem empresa ativa, mostra a
 * tela de acesso (seleção de empresa, empresa suspensa, conta sem vínculo ou cadastro pendente).
 */
class DashboardController extends Controller
{
    private const FIRST_ACCESS = 'vetorflex.first_access';

    public function __invoke(Request $request, TenantContext $tenants, SignupService $signups, SubscriberOverview $overview, BiService $bi): Response|RedirectResponse
    {
        $user = $request->user();

        // Retorno da verificação de e-mail (`?verified=1`): mostra as boas-vindas no primeiro acesso ao painel.
        if ($request->boolean('verified')) {
            $request->session()->flash(self::FIRST_ACCESS, true);
        }

        $provisioned = $signups->provisionPendingFor($user);
        $companies = $tenants->companiesFor($user);
        $active = $tenants->activeCompany($request);

        if ($provisioned !== null && $companies->contains('id', $provisioned->id)) {
            $request->session()->put(TenantContext::SESSION_KEY, $provisioned->id);
            $request->session()->flash(self::FIRST_ACCESS, true);

            return to_route('dashboard');
        }

        if ($active === null && $companies->count() === 1) {
            $request->session()->put(TenantContext::SESSION_KEY, $companies->first()->id);
            $request->session()->keep([self::FIRST_ACCESS]);

            return to_route('dashboard');
        }

        $pendingSignup = Signup::query()->where('user_id', $user->id)->where('status', Signup::FAILED)->exists();

        if ($active === null) {
            return Inertia::render('auth/select-company', [
                'companies' => array_values($companies->map->only(['id', 'name'])->all()),
                // Empresas suspensas não podem ser acessadas; o usuário vê o motivo em vez de uma lista vazia.
                'suspended' => array_values($user->companies()->where('companies.status', 'suspended')->wherePivot('is_active', true)->orderBy('companies.name')->pluck('companies.name')->all()),
                'pendingSignup' => $pendingSignup,
                'isRootAdmin' => (bool) $user->is_root_admin,
            ]);
        }

        $period = $this->period($request, $active->timezone);
        $context = $bi->context($request, $period);

        return Inertia::render('dashboard', [
            'overview' => $overview->for($active, $tenants->permissions($request)),
            'bi' => [
                'period' => $period->toArray(),
                'presets' => BiPeriod::PRESETS,
                'sections' => $context === null ? [] : $bi->sections($context),
            ],
            'pendingSignup' => $pendingSignup,
            'firstAccess' => (bool) $request->session()->get(self::FIRST_ACCESS, false),
            'isRootAdmin' => (bool) $user->is_root_admin,
        ]);
    }

    /** Período do painel: um dos atalhos ou datas personalizadas (`?period=custom&from=…&until=…`). */
    public static function period(Request $request, string $timezone): BiPeriod
    {
        $validated = $request->validate([
            'period' => ['nullable', 'string', Rule::in(array_keys(BiPeriod::PRESETS))],
            'from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'until' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
        ], ['from.required_if' => 'Informe a data inicial.', 'until.required_if' => 'Informe a data final.']);

        return BiPeriod::resolve($validated['period'] ?? null, $validated['from'] ?? null, $validated['until'] ?? null, $timezone);
    }
}
