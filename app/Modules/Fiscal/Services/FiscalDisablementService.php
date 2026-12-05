<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Inutilização de numeração da NF-e e da NFC-e: números pulados (por exemplo, após uma rejeição que consumiu o número)
 * são comunicados à SEFAZ para não ficarem em aberto.
 *
 * - Faixas com número já usado por documento da empresa, ou sobrepostas a outra inutilização, são recusadas.
 * - A solicitação é gravada antes do envio (`idempotency_key`): repetir o formulário não envia de novo, e um envio sem
 *   resposta fica "Sem confirmação" para ser reenviado com a mesma faixa.
 * - Nenhum efeito em documentos, vendas, estoque ou financeiro.
 */
class FiscalDisablementService
{
    /** Teto por solicitação: evita inutilizar por engano uma faixa enorme (a SEFAZ não desfaz a inutilização). */
    public const MAX_RANGE = 1000;

    public function __construct(private FiscalModule $module, private FiscalSettingsService $settings, private FiscalProviderRegistry $providers, private AuditService $audit) {}

    /** @param array{type: string, series: int|string, initial_number: int|string, final_number: int|string, reason: string, idempotency_key: string} $data */
    public function request(Company $company, User $user, array $data): FiscalNumberDisablement
    {
        $existing = FiscalNumberDisablement::query()->where('company_id', $company->id)->where('idempotency_key', $data['idempotency_key'])->first();

        if ($existing !== null) {
            return $existing;
        }

        $type = DocumentType::from($data['type']);
        $series = (int) $data['series'];
        $from = (int) $data['initial_number'];
        $until = (int) $data['final_number'];
        $reason = trim((string) preg_replace('/\s+/u', ' ', $data['reason']));
        $setting = $this->module->settings($company);

        if ($type === DocumentType::Nfse) {
            throw ValidationException::withMessages(['type' => 'A NFS-e não tem inutilização de numeração.']);
        }

        if ($until < $from) {
            throw ValidationException::withMessages(['final_number' => 'O número final deve ser maior ou igual ao inicial.']);
        }

        if ($until - $from + 1 > self::MAX_RANGE) {
            throw ValidationException::withMessages(['final_number' => sprintf('Inutilize no máximo %d números por solicitação.', self::MAX_RANGE)]);
        }

        if (mb_strlen($reason) < 15 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'A justificativa deve ter entre 15 e 255 caracteres.']);
        }

        $blockers = $this->settings->blockers($setting, $type);

        if ($blockers !== []) {
            throw ValidationException::withMessages(['fiscal' => $blockers]);
        }

        $provider = $this->providers->get($setting->provider ?? 'spedy');

        if (! $provider->capabilities()->disablement) {
            throw ValidationException::withMessages(['type' => "{$provider->name()} não permite inutilizar numeração pela integração."]);
        }

        // Uma solicitação por série de cada vez: duas faixas sobrepostas não passam juntas pela conferência.
        $disablement = Cache::lock("fiscal:disablement:{$company->id}:{$type->value}:{$series}", 30)->block(10, function () use ($company, $user, $data, $type, $series, $from, $until, $reason, $setting, $provider): FiscalNumberDisablement {
            $this->guardRange($company, $type, $series, $from, $until);

            try {
                return FiscalNumberDisablement::create([
                    'company_id' => $company->id,
                    'type' => $type,
                    'environment' => $setting->environment,
                    'series' => $series,
                    'initial_number' => $from,
                    'final_number' => $until,
                    'reason' => $reason,
                    'status' => FiscalNumberDisablement::UNCONFIRMED,
                    'provider' => $provider->identifier(),
                    'idempotency_key' => $data['idempotency_key'],
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                ]);
            } catch (UniqueConstraintViolationException) {
                return FiscalNumberDisablement::query()->where('company_id', $company->id)->where('idempotency_key', $data['idempotency_key'])->firstOrFail();
            }
        });

        if ($disablement->wasRecentlyCreated) {
            $this->audit->record('fiscal.disablement_requested', $company, $user, $disablement, ['type' => $type->value, 'series' => $series, 'from' => $from, 'until' => $until]);
            $this->send($company, $disablement);
        }

        return $disablement->refresh();
    }

    /** Reenvia a mesma faixa depois de uma recusa ou de um envio sem confirmação. */
    public function retry(FiscalNumberDisablement $disablement, User $user): FiscalNumberDisablement
    {
        if (! $disablement->canRetry()) {
            throw ValidationException::withMessages(['disablement' => "Inutilização \"{$disablement->statusLabel()}\" não pode ser reenviada."]);
        }

        $company = Company::query()->findOrFail($disablement->company_id);
        $this->guardRange($company, $disablement->type, $disablement->series, $disablement->initial_number, $disablement->final_number, $disablement->id);
        $this->audit->record('fiscal.disablement_retried', $company, $user, $disablement, ['status' => $disablement->status]);
        $this->send($company, $disablement);

        return $disablement->refresh();
    }

    private function send(Company $company, FiscalNumberDisablement $disablement): void
    {
        $setting = $this->module->settings($company);

        try {
            $result = $this->providers->get($disablement->provider)->disableNumbers($setting, $disablement->type, $disablement->series, $disablement->initial_number, $disablement->final_number, $disablement->reason);
        } catch (FiscalProviderException $exception) {
            $disablement->update([
                'status' => $exception->isTransient() ? FiscalNumberDisablement::UNCONFIRMED : FiscalNumberDisablement::REJECTED,
                'message' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            return;
        }

        $disablement->update(['status' => $result['status'], 'provider_reference' => $result['reference'], 'protocol' => $result['protocol'], 'message' => $result['message']]);
    }

    /** Recusa faixas com número já usado por documento da empresa ou sobrepostas a outra inutilização ativa. */
    private function guardRange(Company $company, DocumentType $type, int $series, int $from, int $until, ?int $ignoreId = null): void
    {
        $used = FiscalDocument::query()->where('company_id', $company->id)->where('type', $type)->where('series', (string) $series)
            ->whereNotIn('status', [FiscalStatus::Draft, FiscalStatus::Queued])
            ->whereIn('number', array_map('strval', range($from, $until)))
            ->orderByRaw('number + 0')->limit(5)->pluck('number')->all();

        if ($used !== []) {
            throw ValidationException::withMessages(['initial_number' => 'A faixa inclui números já usados por documentos da empresa: '.implode(', ', $used).'. Inutilize apenas números que nunca foram autorizados.']);
        }

        $overlap = FiscalNumberDisablement::query()->where('company_id', $company->id)->where('type', $type)->where('series', $series)
            ->whereIn('status', [FiscalNumberDisablement::REGISTERED, FiscalNumberDisablement::PROCESSING, FiscalNumberDisablement::UNCONFIRMED])
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('initial_number', '<=', $until)->where('final_number', '>=', $from)
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages(['initial_number' => "A faixa se sobrepõe à inutilização de {$overlap->initial_number} a {$overlap->final_number} ({$overlap->statusLabel()})."]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function recent(Company $company, int $limit = 50): array
    {
        return array_values(FiscalNumberDisablement::query()->where('company_id', $company->id)->latest('id')->limit($limit)->get()
            ->map(fn (FiscalNumberDisablement $item): array => [
                'id' => $item->id,
                'type' => $item->type->value,
                'type_label' => $item->type->shortLabel(),
                'environment' => $item->environment,
                'series' => $item->series,
                'initial_number' => $item->initial_number,
                'final_number' => $item->final_number,
                'reason' => $item->reason,
                'status' => $item->status,
                'status_label' => $item->statusLabel(),
                'protocol' => $item->protocol,
                'message' => $item->message,
                'can_retry' => $item->canRetry(),
                'user_name' => $item->user_name,
                'created_at' => $item->created_at?->toIso8601String(),
            ])->all());
    }
}
