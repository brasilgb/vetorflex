<?php

namespace App\Modules\Fiscal\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Inutilização de numeração da NF-e e da NFC-e: números pulados (por exemplo, após uma falha antes do envio) são
 * comunicados à SEFAZ para não ficarem em aberto.
 *
 * - Escopo: emitente (CNPJ), modelo, série e ambiente. O ano é o da solicitação, como na SEFAZ (a API da Spedy não
 *   recebe o ano). Sobreposição é conferida em qualquer ano, por segurança.
 * - Só números atrás da sequência: a faixa precisa ficar abaixo do maior número já atribuído no ambiente. A Spedy
 *   numera as notas em sequência, então emissões em andamento ou futuras nunca recebem um número da faixa.
 * - Números de documentos transmitidos (inclusive rejeitados, que serão corrigidos e reenviados com o mesmo número)
 *   e faixas sobrepostas a outra inutilização ativa são recusados.
 * - A solicitação é gravada antes do envio (`idempotency_key`): repetir o formulário não envia de novo.
 * - Sem reenvio às cegas: "Em processamento" só é consultada; "Sem confirmação" é procurada no provedor e só pode ser
 *   reenviada depois de não localizada, passado o prazo e com a confirmação de quem reenvia; recusas também exigem
 *   essa confirmação. O XML homologado (`procInutNFe`) é guardado.
 * - Nenhum efeito em documentos, vendas, estoque ou financeiro.
 */
class FiscalDisablementService
{
    /** Teto por solicitação: evita inutilizar por engano uma faixa enorme (a SEFAZ não desfaz a inutilização). */
    public const MAX_RANGE = 1000;

    public function __construct(private FiscalModule $module, private FiscalSettingsService $settings, private FiscalProviderRegistry $providers, private FiscalFiles $files, private AuditService $audit) {}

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
            $this->guardRange($company, $setting, $type, $series, $from, $until);

            try {
                return FiscalNumberDisablement::create([
                    'company_id' => $company->id,
                    'type' => $type,
                    'environment' => $setting->environment,
                    'issuer_document' => $setting->cnpj,
                    'year' => (int) now()->format('Y'),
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

    /**
     * Reenvia a mesma faixa, nunca às cegas: exige a confirmação de quem reenvia; "Sem confirmação" é antes procurada
     * no provedor e só segue se não for localizada depois do prazo.
     */
    public function retry(FiscalNumberDisablement $disablement, User $user, bool $confirmed): FiscalNumberDisablement
    {
        if (! $disablement->canRetry()) {
            throw ValidationException::withMessages(['disablement' => "Inutilização \"{$disablement->statusLabel()}\" não pode ser reenviada. Consulte a situação no provedor."]);
        }

        if (! $confirmed) {
            throw ValidationException::withMessages(['confirm' => 'Confirme que conferiu o motivo e que a faixa continua sem uso antes de reenviar.']);
        }

        $company = Company::query()->findOrFail($disablement->company_id);

        return Cache::lock("fiscal:disablement:{$company->id}:{$disablement->type->value}:{$disablement->series}", 30)->block(10, function () use ($company, $disablement, $user): FiscalNumberDisablement {
            $disablement = FiscalNumberDisablement::query()->findOrFail($disablement->id);

            if ($disablement->status === FiscalNumberDisablement::UNCONFIRMED) {
                $disablement = $this->check($disablement, $user);

                if ($disablement->status !== FiscalNumberDisablement::UNCONFIRMED) {
                    return $disablement;
                }

                $wait = (int) config('fiscal.disablement_recheck_minutes', 15);

                if (($disablement->sent_at ?? $disablement->created_at)?->gt(now()->subMinutes($wait))) {
                    throw ValidationException::withMessages(['disablement' => "A solicitação não foi localizada no provedor, mas o envio é recente. Aguarde {$wait} minutos desde o último envio e consulte de novo antes de reenviar."]);
                }
            }

            $setting = $this->module->settings($company);
            $this->guardRange($company, $setting, $disablement->type, $disablement->series, $disablement->initial_number, $disablement->final_number, $disablement->id);
            $this->audit->record('fiscal.disablement_retried', $company, $user, $disablement, ['status' => $disablement->status, 'attempt' => $disablement->attempts + 1]);
            $disablement->update(['attempts' => $disablement->attempts + 1, 'provider_reference' => null, 'protocol' => null]);
            $this->send($company, $disablement);

            return $disablement->refresh();
        });
    }

    /**
     * Consulta no provedor: pela referência, quando houver; senão, procura a faixa entre as inutilizações solicitadas
     * desde o envio. Nada é reenviado aqui.
     */
    public function check(FiscalNumberDisablement $disablement, ?User $user = null): FiscalNumberDisablement
    {
        if (! in_array($disablement->status, [FiscalNumberDisablement::PROCESSING, FiscalNumberDisablement::UNCONFIRMED, FiscalNumberDisablement::REGISTERED], true)) {
            return $disablement;
        }

        $company = Company::query()->findOrFail($disablement->company_id);
        $setting = $this->module->settings($company);
        $provider = $this->providers->get($disablement->provider);
        $before = $disablement->status;

        try {
            if ($disablement->provider_reference !== null) {
                $result = $provider->findDisablement($setting, $disablement->type, $disablement->provider_reference);
            } else {
                $production = $disablement->environment === 'production';
                $result = collect($provider->searchDisablements($setting, $disablement->type, CarbonImmutable::parse($disablement->sent_at ?? $disablement->created_at)))
                    ->filter(fn (array $item): bool => $item['series'] === $disablement->series && $item['initial_number'] === $disablement->initial_number && $item['final_number'] === $disablement->final_number
                        && ($item['environment'] === null || ($item['environment'] === 'production') === $production))
                    ->sortBy(fn (array $item): int => $item['status'] === FiscalNumberDisablement::REGISTERED ? 0 : 1)
                    ->first();
            }
        } catch (FiscalProviderException $exception) {
            if ($user !== null) {
                throw ValidationException::withMessages(['disablement' => $exception->getMessage()]);
            }

            return $disablement;
        }

        if ($result === null) {
            $disablement->update(['checked_at' => now(), 'message' => 'Não localizada no provedor na última conferência ('.now()->format('d/m/Y H:i').').']);

            return $disablement;
        }

        $disablement->update([
            'status' => $result['status'], 'provider_reference' => $result['reference'] ?? $disablement->provider_reference,
            'protocol' => $result['protocol'] ?? $disablement->protocol, 'message' => $result['message'] ?? $disablement->message, 'checked_at' => now(),
        ]);

        if ($before !== $disablement->status) {
            $this->audit->record('fiscal.disablement_checked', $company, $user, $disablement, ['from' => $before, 'to' => $disablement->status]);
        }

        $this->storeXml($disablement);

        return $disablement;
    }

    /**
     * Conciliação periódica: consulta inutilizações em processamento ou sem confirmação e guarda o XML das homologadas.
     *
     * @return array{checked: int, changed: int}
     */
    public function reconcile(int $limit = 50): array
    {
        $checked = $changed = 0;
        $pending = FiscalNumberDisablement::query()
            ->where(fn ($query) => $query->whereIn('status', [FiscalNumberDisablement::PROCESSING, FiscalNumberDisablement::UNCONFIRMED])
                ->orWhere(fn ($registered) => $registered->where('status', FiscalNumberDisablement::REGISTERED)->whereNull('xml_path')))
            ->where('updated_at', '<', now()->subMinutes(2))->orderBy('updated_at')->limit($limit)->get();

        foreach ($pending as $disablement) {
            $checked++;
            $before = $disablement->status;
            $changed += $this->check($disablement)->status !== $before ? 1 : 0;
        }

        return ['checked' => $checked, 'changed' => $changed];
    }

    private function send(Company $company, FiscalNumberDisablement $disablement): void
    {
        $setting = $this->module->settings($company);
        // A SEFAZ registra a inutilização no ano da solicitação.
        $disablement->update(['sent_at' => now(), 'year' => (int) now()->format('Y'), 'checked_at' => null]);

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
        $this->storeXml($disablement);
    }

    /** XML homologado: falha do provedor fica para a conciliação. */
    private function storeXml(FiscalNumberDisablement $disablement): void
    {
        if ($disablement->status !== FiscalNumberDisablement::REGISTERED || $disablement->provider_reference === null || $disablement->xml_path !== null) {
            return;
        }

        try {
            $this->files->storeDisablement($disablement);
        } catch (FiscalProviderException) {
            // Nova tentativa na conciliação.
        }
    }

    /**
     * Recusa faixas fora do escopo seguro: números já atribuídos a documentos transmitidos, números à frente da
     * sequência (podem ser usados pelas próximas emissões) e sobreposição com outra inutilização ativa. Escopo:
     * emitente, modelo, série e ambiente.
     */
    private function guardRange(Company $company, FiscalSetting $setting, DocumentType $type, int $series, int $from, int $until, ?int $ignoreId = null): void
    {
        $documents = fn () => FiscalDocument::query()->where('company_id', $company->id)->where('type', $type)->where('series', (string) $series)
            ->where('environment', $setting->environment)->whereNotIn('status', [FiscalStatus::Draft, FiscalStatus::Queued])->whereNotNull('number');
        $used = $documents()->whereIn('number', array_map('strval', range($from, $until)))->orderByRaw('number + 0')->limit(5)->pluck('number')->all();

        if ($used !== []) {
            throw ValidationException::withMessages(['initial_number' => 'A faixa inclui números já usados por documentos da empresa: '.implode(', ', $used).'. Documento rejeitado deve ser corrigido e reenviado (mantém o número); autorizado, cancelado.']);
        }

        $last = $documents()->selectRaw('max(number + 0) as last_number')->value('last_number');
        $last = $last === null ? null : (int) $last;

        if ($last === null) {
            throw ValidationException::withMessages(['initial_number' => "Ainda não há {$type->shortLabel()} numerada na série {$series} neste ambiente. A numeração é definida pelo provedor na emissão: inutilize apenas números pulados, abaixo da última nota."]);
        }

        if ($until > $last) {
            throw ValidationException::withMessages(['final_number' => "A faixa passa da última {$type->shortLabel()} numerada na série {$series} ({$last}). Números à frente podem ser usados pelas próximas emissões e não podem ser inutilizados."]);
        }

        $overlap = FiscalNumberDisablement::query()->where('company_id', $company->id)->where('type', $type)->where('series', $series)->where('environment', $setting->environment)
            ->where(fn ($query) => $query->whereNull('issuer_document')->orWhere('issuer_document', $setting->cnpj))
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
                'year' => $item->year,
                'attempts' => $item->attempts,
                'checked_at' => $item->checked_at?->toIso8601String(),
                'has_xml' => $item->status === FiscalNumberDisablement::REGISTERED && $item->provider_reference !== null,
                'can_check' => in_array($item->status, [FiscalNumberDisablement::PROCESSING, FiscalNumberDisablement::UNCONFIRMED], true),
                'can_retry' => $item->canRetry(),
                'user_name' => $item->user_name,
                'created_at' => $item->created_at?->toIso8601String(),
            ])->all());
    }
}
