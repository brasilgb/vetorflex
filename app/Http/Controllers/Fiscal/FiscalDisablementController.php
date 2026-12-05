<?php

namespace App\Http\Controllers\Fiscal;

use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalPermission;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Services\FiscalDisablementService;
use App\Modules\Fiscal\Services\FiscalModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inutilização de numeração da NF-e e da NFC-e: histórico para quem consulta o módulo; solicitação e reenvio para
 * quem pode cancelar documentos.
 */
class FiscalDisablementController extends FiscalController
{
    public function __construct(private FiscalDisablementService $disablements) {}

    public function index(Request $request, FiscalModule $module): Response
    {
        $company = $this->company($request);
        $setting = $module->settings($company);

        return Inertia::render('fiscal/disablements', [
            'disablements' => $this->disablements->recent($company),
            'types' => array_map(fn (DocumentType $type): array => ['value' => $type->value, 'label' => $type->shortLabel(), 'series' => $setting->seriesFor($type)], [DocumentType::Nfe, DocumentType::Nfce]),
            'environment' => $setting->environment,
            'maxRange' => FiscalDisablementService::MAX_RANGE,
            'canRequest' => $this->can($request, FiscalPermission::Cancel),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in([DocumentType::Nfe->value, DocumentType::Nfce->value])],
            'series' => ['required', 'integer', 'min:0', 'max:999'],
            'initial_number' => ['required', 'integer', 'min:1', 'max:999999999'],
            'final_number' => ['required', 'integer', 'min:1', 'max:999999999', 'gte:initial_number'],
            'reason' => ['required', 'string', 'min:15', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ], [
            'final_number.gte' => 'O número final deve ser maior ou igual ao inicial.',
            'reason.required' => 'Informe a justificativa da inutilização.',
            'reason.min' => 'A justificativa deve ter ao menos 15 caracteres.',
        ]);
        $disablement = $this->disablements->request($this->company($request), $request->user(), $validated);
        $this->notify($disablement);

        return to_route('fiscal.disablements.index');
    }

    public function retry(Request $request, FiscalNumberDisablement $disablement): RedirectResponse
    {
        $this->notify($this->disablements->retry($disablement, $request->user()));

        return to_route('fiscal.disablements.index');
    }

    private function notify(FiscalNumberDisablement $disablement): void
    {
        $range = $disablement->initial_number === $disablement->final_number ? "número {$disablement->initial_number}" : "números {$disablement->initial_number} a {$disablement->final_number}";

        $this->toast(match ($disablement->status) {
            FiscalNumberDisablement::REGISTERED => "Inutilização homologada: {$disablement->type->shortLabel()} série {$disablement->series}, {$range}.",
            FiscalNumberDisablement::PROCESSING => "Inutilização enviada ({$range}). A SEFAZ ainda está processando.",
            default => "Inutilização {$disablement->statusLabel()}: ".($disablement->message ?? 'sem detalhes do provedor.'),
        }, in_array($disablement->status, [FiscalNumberDisablement::REGISTERED, FiscalNumberDisablement::PROCESSING], true) ? 'success' : 'error');
    }
}
