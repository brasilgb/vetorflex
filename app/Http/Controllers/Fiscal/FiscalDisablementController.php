<?php

namespace App\Http\Controllers\Fiscal;

use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalPermission;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Services\FiscalDisablementService;
use App\Modules\Fiscal\Services\FiscalFiles;
use App\Modules\Fiscal\Services\FiscalModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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
            'canDownload' => $this->can($request, FiscalPermission::Download),
            'recheckMinutes' => (int) config('fiscal.disablement_recheck_minutes', 15),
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
        $validated = $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirme que conferiu o motivo e que a faixa continua sem uso antes de reenviar.']);
        $this->notify($this->disablements->retry($disablement, $request->user(), (bool) $validated['confirm']));

        return to_route('fiscal.disablements.index');
    }

    /** Consulta a situação no provedor, sem reenviar. */
    public function check(Request $request, FiscalNumberDisablement $disablement): RedirectResponse
    {
        $before = $disablement->status;
        $disablement = $this->disablements->check($disablement, $request->user());

        if ($disablement->status === $before && $disablement->status === FiscalNumberDisablement::UNCONFIRMED) {
            $this->toast('Solicitação não localizada no provedor. Se continuar assim após o prazo, ela poderá ser reenviada com confirmação.', 'error');
        } else {
            $this->notify($disablement);
        }

        return to_route('fiscal.disablements.index');
    }

    public function download(Request $request, FiscalNumberDisablement $disablement, FiscalFiles $files, AuditService $audit): HttpResponse
    {
        $file = $files->readEvidence($disablement, 'xml');
        $audit->record('fiscal.disablement_file_downloaded', $this->company($request), $request->user(), $disablement);

        return response($file['contents'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function notify(FiscalNumberDisablement $disablement): void
    {
        $range = $disablement->initial_number === $disablement->final_number ? "número {$disablement->initial_number}" : "números {$disablement->initial_number} a {$disablement->final_number}";

        $this->toast(match ($disablement->status) {
            FiscalNumberDisablement::REGISTERED => "Inutilização homologada: {$disablement->type->shortLabel()} série {$disablement->series}, {$range}.",
            FiscalNumberDisablement::PROCESSING => "Inutilização enviada ({$range}). A SEFAZ ainda está processando; a situação é consultada automaticamente.",
            FiscalNumberDisablement::UNCONFIRMED => "Inutilização sem confirmação do provedor ({$range}). Ela será procurada no provedor antes de qualquer reenvio.",
            default => "Inutilização {$disablement->statusLabel()}: ".($disablement->message ?? 'sem detalhes do provedor.'),
        }, in_array($disablement->status, [FiscalNumberDisablement::REGISTERED, FiscalNumberDisablement::PROCESSING], true) ? 'success' : 'error');
    }
}
