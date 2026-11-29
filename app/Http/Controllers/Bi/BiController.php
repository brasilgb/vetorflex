<?php

namespace App\Http\Controllers\Bi;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DashboardController;
use App\Modules\Core\Bi\BiPeriod;
use App\Modules\Core\Bi\BiRegistry;
use App\Modules\Core\Bi\BiService;
use App\Modules\Tenancy\Concerns\InteractsWithCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Visão gerencial completa de um módulo. Módulo desabilitado ou sem permissão responde 403, inclusive por URL
 * direta; nenhum indicador é calculado nesses casos.
 */
class BiController extends Controller
{
    use InteractsWithCompany;

    public function __construct(private BiService $bi) {}

    public function show(Request $request, string $module, BiRegistry $registry): Response
    {
        abort_if($registry->get($module) === null, 404);
        $company = $this->company($request);
        $period = DashboardController::period($request, $company->timezone);
        $context = $this->bi->context($request, $period);
        $section = $context === null ? null : $this->bi->section($context, $module);
        abort_if($section === null, 403, 'Indicadores indisponíveis para este módulo.');

        return Inertia::render('bi/module', [
            'section' => $section,
            'period' => $period->toArray(),
            'presets' => BiPeriod::PRESETS,
            'modules' => array_map(fn ($provider): array => ['module' => $provider->module(), 'title' => $provider->title()], $this->bi->available($context)),
        ]);
    }

    /** Descarta o cache de indicadores da empresa ativa, para refletir lançamentos recentes imediatamente. */
    public function refresh(Request $request): RedirectResponse
    {
        $this->bi->refresh($this->company($request));

        return back();
    }
}
