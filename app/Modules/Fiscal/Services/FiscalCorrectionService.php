<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentCorrection;
use App\Modules\Fiscal\Models\FiscalDocumentEvent;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Providers\FiscalProvider;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carta de correção (CC-e) da NF-e autorizada.
 *
 * - Restrições legais (art. 7º, § 1º-A, do Convênio SINIEF s/nº de 1970, e documentação da Spedy): só dados
 *   acessórios. Não corrige valores, quantidades, tributos (base, alíquota, valor), dados do destinatário ou do
 *   remetente, datas de emissão ou de saída, nem CFOP que mude a natureza da operação. Texto de 15 a 1.000
 *   caracteres; até 20 cartas por nota; a mais recente substitui as anteriores e deve reunir todas as correções.
 * - Uma carta por vez para a mesma nota: enquanto houver carta aguardando confirmação, outra não é enviada.
 * - "Registrada" só com evidência do provedor: o evento `correctionLetter` da nota, com protocolo da SEFAZ. Uma
 *   resposta HTTP de sucesso apenas coloca a carta em "Aguardando SEFAZ".
 * - Sem resposta (timeout): "Sem confirmação". A conferência nos eventos decide; sem evento após o prazo, a carta é
 *   dada como não registrada e uma nova pode ser enviada.
 * - Protocolo, evento e XML (`procEventoNFe`) ficam guardados; o histórico do documento registra cada passo.
 */
class FiscalCorrectionService
{
    public const MAX_PER_DOCUMENT = 20;

    /** Folga entre o relógio do VetorFlex e o do provedor ao associar o evento à solicitação. */
    private const CLOCK_SKEW_MINUTES = 10;

    public function __construct(private FiscalProviderRegistry $providers, private FiscalFiles $files, private AuditService $audit) {}

    public function request(FiscalDocument $document, User $user, string $letter): FiscalDocumentCorrection
    {
        $letter = trim((string) preg_replace('/\s+/u', ' ', $letter));

        if (mb_strlen($letter) < 15 || mb_strlen($letter) > 1000) {
            throw ValidationException::withMessages(['letter' => 'A carta de correção deve ter entre 15 e 1.000 caracteres.']);
        }

        $provider = $this->provider($document);

        if (! $provider->capabilities()->correctionLetter) {
            throw ValidationException::withMessages(['letter' => "{$provider->name()} não permite carta de correção pela integração."]);
        }

        // A chamada ao provedor fica fora de transação, para que a recusa e a falta de resposta fiquem no histórico.
        return Cache::lock("fiscal:correction:{$document->id}", 120)->block(10, function () use ($document, $user, $letter, $provider): FiscalDocumentCorrection {
            $document = FiscalDocument::query()->findOrFail($document->id);

            if ($document->type !== DocumentType::Nfe || $document->status !== FiscalStatus::Authorized || $document->provider_reference === null) {
                throw ValidationException::withMessages(['letter' => 'A carta de correção só pode ser emitida para NF-e autorizada (não cancelada).']);
            }

            $open = $document->corrections()->whereIn('status', [FiscalDocumentCorrection::PENDING, FiscalDocumentCorrection::UNCONFIRMED])->exists();

            if ($open && $this->confirm($document)['open'] > 0) {
                throw ValidationException::withMessages(['letter' => 'Há uma carta de correção aguardando confirmação da SEFAZ. Consulte a situação antes de enviar outra: a nova substitui a anterior.']);
            }

            $registered = $document->corrections()->where('status', FiscalDocumentCorrection::REGISTERED)->count();

            if ($registered >= self::MAX_PER_DOCUMENT) {
                throw ValidationException::withMessages(['letter' => 'A NF-e já tem 20 cartas de correção registradas, o limite da SEFAZ.']);
            }

            if ($document->correction_letter === $letter) {
                throw ValidationException::withMessages(['letter' => 'O texto é igual ao da carta vigente. Nada a corrigir.']);
            }

            // Gravada antes do envio: se o processo cair durante a chamada, a carta fica "Sem confirmação".
            $correction = FiscalDocumentCorrection::create([
                'company_id' => $document->company_id, 'fiscal_document_id' => $document->id, 'letter' => $letter, 'status' => FiscalDocumentCorrection::UNCONFIRMED,
                'requested_at' => now(), 'user_id' => $user->id, 'user_name' => $user->name,
            ]);
            $this->audit->record('fiscal.correction_requested', $this->company($document), $user, $document, ['local_number' => $document->local_number, 'correction' => $correction->id]);

            try {
                $provider->correct($this->setting($document), $document, $letter);
            } catch (FiscalProviderException $exception) {
                if ($exception->isTransient()) {
                    $correction->update(['message' => Str::limit($exception->getMessage(), 990)]);
                    $this->event($document, 'correction_unconfirmed', "Carta de correção sem confirmação do provedor: {$exception->getMessage()}", $user);

                    throw ValidationException::withMessages(['letter' => 'O provedor não respondeu. A carta ficou "Sem confirmação" e será conferida nos eventos da nota antes de qualquer novo envio.']);
                }

                $correction->update(['status' => FiscalDocumentCorrection::REJECTED, 'message' => Str::limit($exception->getMessage(), 990), 'checked_at' => now()]);
                $this->event($document, 'correction_refused', "Carta de correção recusada: {$exception->getMessage()}", $user);

                throw ValidationException::withMessages(['letter' => $exception->getMessage()]);
            }

            $correction->update(['status' => FiscalDocumentCorrection::PENDING, 'message' => null]);
            $this->event($document, 'correction_sent', "Carta de correção enviada, aguardando a SEFAZ: {$letter}", $user);
            $this->confirm($document, $user);

            return $correction->refresh();
        });
    }

    /**
     * Confere as cartas abertas da nota nos eventos do provedor. Associa cada carta (a mais antiga primeiro) ao evento
     * de correção seguinte ainda não associado; protocolo é a evidência do registro.
     *
     * @return array{open: int, registered: int, closed: int}
     */
    public function confirm(FiscalDocument $document, ?User $user = null): array
    {
        $open = $document->corrections()->whereIn('status', [FiscalDocumentCorrection::PENDING, FiscalDocumentCorrection::UNCONFIRMED])->orderBy('id')->get();

        if ($open->isEmpty()) {
            return ['open' => 0, 'registered' => 0, 'closed' => 0];
        }

        try {
            $events = $this->provider($document)->correctionEvents($this->setting($document), $document);
        } catch (FiscalProviderException $exception) {
            if ($user !== null) {
                throw ValidationException::withMessages(['letter' => $exception->getMessage()]);
            }

            return ['open' => $open->count(), 'registered' => 0, 'closed' => 0];
        }

        $linked = $document->corrections()->whereNotNull('provider_event_id')->pluck('provider_event_id')->all();
        // Do mais antigo para o mais recente; eventos sem data ficam por último.
        $candidates = collect($events)->reject(fn (array $event): bool => in_array($event['id'], $linked, true))
            ->sortBy(fn (array $event): int => $event['date']?->getTimestamp() ?? PHP_INT_MAX)->values();
        $registered = $closed = 0;

        foreach ($open as $correction) {
            $since = $correction->requested_at->subMinutes(self::CLOCK_SKEW_MINUTES);
            $index = $candidates->search(fn (array $event): bool => $event['date'] === null || $event['date']->greaterThanOrEqualTo($since));

            if ($index === false) {
                $limit = $correction->status === FiscalDocumentCorrection::PENDING ? (int) config('fiscal.correction_confirmation_minutes', 60) : (int) config('fiscal.correction_unconfirmed_minutes', 15);

                if ($correction->requested_at->lt(now()->subMinutes($limit))) {
                    $correction->update(['status' => FiscalDocumentCorrection::NOT_FOUND, 'checked_at' => now(), 'message' => 'Nenhum evento de correção da SEFAZ localizado no provedor no prazo. A carta não vale; envie uma nova se necessário.']);
                    $this->event($document, 'correction_not_found', 'Carta de correção não localizada nos eventos da nota: não registrada.', $user);
                    $closed++;
                } else {
                    $correction->update(['checked_at' => now()]);
                }

                continue;
            }

            $event = $candidates->pull($index);
            $candidates = $candidates->values();

            if ($event['protocol'] !== null) {
                $this->register($document, $correction, $event, $user);
                $registered++;
            } elseif ($event['code'] !== null && $event['message'] !== null) {
                $correction->update(['status' => FiscalDocumentCorrection::REJECTED, 'provider_event_id' => $event['id'], 'code' => $event['code'], 'message' => "[{$event['code']}] {$event['message']}", 'checked_at' => now()]);
                $this->event($document, 'correction_refused', "Carta de correção recusada pela SEFAZ: [{$event['code']}] {$event['message']}", $user);
                $closed++;
            } else {
                $correction->update(['provider_event_id' => $event['id'], 'checked_at' => now()]);
            }
        }

        return ['open' => $open->count() - $registered - $closed, 'registered' => $registered, 'closed' => $closed];
    }

    /**
     * Conciliação periódica das cartas abertas.
     *
     * @return array{checked: int, registered: int}
     */
    public function reconcile(int $limit = 50): array
    {
        $checked = $registered = 0;
        $documents = FiscalDocument::query()->whereIn('id', FiscalDocumentCorrection::query()->whereIn('status', [FiscalDocumentCorrection::PENDING, FiscalDocumentCorrection::UNCONFIRMED])->select('fiscal_document_id'))
            ->limit($limit)->get();

        foreach ($documents as $document) {
            $checked++;
            $registered += $this->confirm($document)['registered'];
        }

        // Registradas sem XML (provedor ainda não o disponibilizava): nova tentativa.
        FiscalDocumentCorrection::query()->where('status', FiscalDocumentCorrection::REGISTERED)->whereNull('xml_path')->limit($limit)->get()
            ->each(fn (FiscalDocumentCorrection $correction) => $this->files->storeCorrection($correction));

        return ['checked' => $checked, 'registered' => $registered];
    }

    /** @return list<array<string, mixed>> */
    public function history(FiscalDocument $document): array
    {
        return array_values($document->corrections()->latest('id')->get()->map(fn (FiscalDocumentCorrection $correction): array => [
            'id' => $correction->id,
            'letter' => $correction->letter,
            'status' => $correction->status,
            'status_label' => $correction->statusLabel(),
            'sequence' => $correction->sequence,
            'protocol' => $correction->protocol,
            'message' => $correction->message,
            'requested_at' => $correction->requested_at->toIso8601String(),
            'registered_at' => $correction->registered_at?->toIso8601String(),
            'user_name' => $correction->user_name,
            'has_xml' => $correction->status === FiscalDocumentCorrection::REGISTERED,
        ])->all());
    }

    /** @param array{id: string, date: CarbonImmutable|null, protocol: string|null, code: string|null, message: string|null, has_xml: bool} $event */
    private function register(FiscalDocument $document, FiscalDocumentCorrection $correction, array $event, ?User $user): void
    {
        DB::transaction(function () use ($document, $correction, $event, $user): void {
            $locked = FiscalDocument::query()->lockForUpdate()->findOrFail($document->id);
            $sequence = $locked->corrections()->where('status', FiscalDocumentCorrection::REGISTERED)->count() + 1;
            $correction->update([
                'status' => FiscalDocumentCorrection::REGISTERED, 'sequence' => $sequence, 'provider_event_id' => $event['id'], 'protocol' => $event['protocol'],
                'code' => $event['code'], 'message' => $event['message'], 'registered_at' => $event['date'] ?? now(), 'checked_at' => now(),
            ]);
            $locked->update(['correction_letter' => $correction->letter, 'correction_count' => $sequence, 'corrected_at' => $correction->registered_at]);
            $this->event($locked, 'correction_registered', "Carta de correção nº {$sequence} registrada na SEFAZ (protocolo {$event['protocol']}): {$correction->letter}", $user);
            $this->audit->record('fiscal.correction_registered', $this->company($locked), $user, $locked, ['local_number' => $locked->local_number, 'sequence' => $sequence, 'protocol' => $event['protocol']]);
        });

        $this->files->storeCorrection($correction);
    }

    private function event(FiscalDocument $document, string $event, string $description, ?User $user): void
    {
        FiscalDocumentEvent::create([
            'company_id' => $document->company_id, 'fiscal_document_id' => $document->id, 'event' => $event, 'description' => Str::limit($description, 990),
            'user_id' => $user?->id, 'user_name' => $user?->name,
        ]);
    }

    private function provider(FiscalDocument $document): FiscalProvider
    {
        return $this->providers->get($document->provider ?? 'spedy');
    }

    private function setting(FiscalDocument $document): FiscalSetting
    {
        return FiscalSetting::query()->where('company_id', $document->company_id)->firstOrFail();
    }

    private function company(FiscalDocument $document): Company
    {
        return Company::query()->findOrFail($document->company_id);
    }
}
