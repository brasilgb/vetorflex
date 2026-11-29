<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Modules\Commercial\Services\TrialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Situação da assinatura da empresa ativa: tela própria quando o período de teste terminou. */
class SubscriptionController extends Controller
{
    public function __invoke(Request $request, TrialService $trials): Response|RedirectResponse
    {
        $company = $request->attributes->get('company');
        $summary = $trials->summary($company);

        if ($summary['status'] !== 'expired') {
            return to_route('dashboard');
        }

        return Inertia::render('auth/trial-ended', [
            'company' => $company->only(['name', 'timezone']),
            'subscription' => $summary,
            'applications' => $trials->applicationNames($company),
            'contact' => ['email' => config('commercial.contact.email'), 'whatsapp' => config('commercial.contact.whatsapp')],
        ]);
    }
}
