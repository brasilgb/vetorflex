<?php

namespace Database\Seeders\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Simulação local da API v1 da Spedy, usada pelos seeders de demonstração (local e testing) e pelos testes. Nenhuma
 * requisição sai do processo; empresas, notas, números, chaves de acesso, XML e PDF são fictícios e marcados como
 * demonstração. `integrationId` repetido atualiza a mesma nota, como na API real.
 */
class SimulatedSpedy
{
    /** @var array<string, array<string, mixed>> Notas por id. */
    public array $invoices = [];

    /** @var list<string> Chamadas recebidas ("MÉTODO caminho"), para conferência nos testes. */
    public array $calls = [];

    /** @var list<array<string, mixed>> Corpos das emissões recebidas. */
    public array $payloads = [];

    /** Resultado da próxima emissão: `authorized`, `rejected`, `enqueued`, `timeout`, `server_error` ou `bad_request`. */
    public string $nextOutcome = 'authorized';

    /** Exige cBenef nos itens com CST de benefício, como a SEFAZ de SP: sem ele, rejeição 930. */
    public bool $requiresBenefitCode = false;

    /** Resultado do próximo cancelamento: `canceled`, `refused` ou `timeout`. */
    public string $nextCancel = 'canceled';

    /**
     * Resultado da próxima carta de correção: `accepted` (evento com protocolo), `pending` (aceita, evento ainda sem
     * registro), `event_rejected` (evento recusado pela SEFAZ), `refused` (HTTP 400), `timeout` (não chegou) ou
     * `timeout_received` (chegou e foi registrada, mas a resposta se perdeu).
     */
    public string $nextCorrection = 'accepted';

    /**
     * Resultado da próxima inutilização: `registered`, `inProcessing`, `rejected`, `timeout` (não chegou) ou
     * `timeout_received` (registrada, mas a resposta se perdeu).
     */
    public string $nextDisablement = 'registered';

    /** @var array<string, list<array<string, mixed>>> Eventos por nota. */
    public array $events = [];

    /** @var array<string, array<string, mixed>> Inutilizações por id. */
    public array $disablements = [];

    /** @var list<array<string, mixed>> Corpos das cartas de correção e das inutilizações recebidas. */
    public array $requests = [];

    public string $issuerCnpj = '';

    /** Provedor fora do ar: toda chamada responde 503. */
    public bool $unavailable = false;

    private int $number = 1000;

    public function start(): self
    {
        // Fábrica nova: simulações registradas antes (por exemplo, a da Efí no seed de Pagamentos) não respondem por ela.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->respond($request));

        return $this;
    }

    /** Muda a situação de uma nota no "provedor" (simula o processamento assíncrono). */
    public function settle(string $id, string $status): void
    {
        $this->invoices[$id] = $this->finish([...$this->invoices[$id], 'status' => $status]);
    }

    /** Registra (ou recusa) na "SEFAZ" uma carta de correção ainda pendente, como o processamento assíncrono faria. */
    public function settleCorrection(string $invoiceId, bool $registered = true): void
    {
        $this->correctionEvent($invoiceId, $registered);
    }

    /** Conclui na "SEFAZ" uma inutilização em processamento. */
    public function settleDisablement(string $id, string $status = 'registered'): void
    {
        $this->disablements[$id] = [...$this->disablements[$id], 'status' => $status, 'protocolNumber' => $status === 'registered' ? 'DEMO'.random_int(100000, 999999) : null];
    }

    private function correctionEvent(string $invoiceId, bool $registered): void
    {
        $this->events[$invoiceId][] = [
            'id' => (string) Str::uuid(), 'type' => 'correctionLetter', 'date' => now('America/Sao_Paulo')->format('Y-m-d\TH:i:s'),
            'protocol' => $registered ? 'DEMO'.random_int(100000, 999999) : null, 'code' => $registered ? '135' : '573',
            'message' => $registered ? 'Evento registrado e vinculado a NF-e (simulado).' : 'Rejeição: duplicidade de evento (simulado).', 'hasXml' => $registered,
        ];
    }

    private function respond(Request $request): mixed
    {
        $path = (string) preg_replace('#^/v1#', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $method = $request->method();
        $this->calls[] = "{$method} {$path}";

        if ($this->unavailable) {
            return Http::response(['message' => 'Indisponível (simulado).'], 503);
        }

        if ($path === '/companies' && $method === 'GET') {
            return Http::response(['items' => [], 'totalCount' => 0, 'pageCount' => 0, 'pageSize' => 100, 'hasNext' => false]);
        }

        if ($path === '/companies' && $method === 'POST') {
            $this->issuerCnpj = (string) ($request->data()['federalTaxNumber'] ?? '');

            return Http::response(['id' => (string) Str::uuid(), 'name' => $request->data()['name'] ?? null, 'apiCredentials' => ['apiKey' => 'chave-empresa-simulada-'.Str::random(12)]]);
        }

        if (preg_match('#^/companies/[^/]+/certificates$#', $path)) {
            return Http::response(['subject' => 'CN=EMPRESA DEMONSTRACAO:00000000000191', 'kind' => 'own', 'isDefault' => true, 'expirationAt' => now()->addYear()->format('Y-m-d\TH:i:s')]);
        }

        if (preg_match('#^/companies/[^/]+(/settings)?$#', $path)) {
            return Http::response(['ok' => true]);
        }

        if ($path === '/webhooks') {
            return Http::response(['id' => (string) Str::uuid(), 'event' => 'invoice.status_changed']);
        }

        if ($path === '/webhooks/secret') {
            return Http::response(['secret' => 'whsec_'.base64_encode('segredo-simulado-de-webhook-32b!'), 'createdAt' => now()->toIso8601String()]);
        }

        if (preg_match('#^/product-invoices/([^/]+)/corrections$#', $path, $match) && $method === 'POST') {
            $this->requests[] = ['correction' => $match[1], ...$request->data()];
            $outcome = $this->nextCorrection;
            $this->nextCorrection = 'accepted';

            if (! isset($this->invoices[$match[1]]) && $outcome !== 'timeout') {
                return Http::response(['message' => 'Nota não encontrada.'], 404);
            }

            if ($outcome === 'refused') {
                return Http::response(['message' => 'Carta de correção não aceita para esta nota (simulado).'], 400);
            }

            if (in_array($outcome, ['accepted', 'event_rejected', 'timeout_received'], true)) {
                $this->correctionEvent($match[1], registered: $outcome !== 'event_rejected');
            }

            if (in_array($outcome, ['timeout', 'timeout_received'], true)) {
                throw new ConnectionException('Tempo esgotado (simulado).');
            }

            return Http::response(['letter' => $request->data()['letter'] ?? null]);
        }

        if (preg_match('#^/product-invoices/([^/]+)/events$#', $path, $match) && $method === 'GET') {
            return isset($this->invoices[$match[1]]) ? Http::response(array_reverse($this->events[$match[1]] ?? [])) : Http::response(['message' => 'Nota não encontrada.'], 404);
        }

        if (preg_match('#^/product-invoices/([^/]+)/corrections/([^/]+)/(xml|pdf)$#', $path, $match)) {
            $event = collect($this->events[$match[1]] ?? [])->firstWhere('id', $match[2]);

            if ($event === null || $event['protocol'] === null) {
                return Http::response(['message' => 'Evento não encontrado.'], 404);
            }

            return $match[3] === 'xml'
                ? Http::response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<procEventoNFe demonstracao=\"true\"><evento id=\"{$match[2]}\"/><retEvento><nProt>{$event['protocol']}</nProt></retEvento></procEventoNFe>", 200, ['Content-Type' => 'application/xml'])
                : Http::response("%PDF-1.4\n% Carta de correção de demonstração {$match[2]}\n%%EOF", 200, ['Content-Type' => 'application/pdf']);
        }

        if (preg_match('#^/(product-invoices|consumer-invoices)/disablements$#', $path) && $method === 'POST') {
            $data = $request->data();
            $this->requests[] = ['disablement' => $path, ...$data];
            $outcome = $this->nextDisablement;
            $this->nextDisablement = 'registered';

            if ($outcome === 'timeout') {
                throw new ConnectionException('Tempo esgotado (simulado).');
            }

            $id = (string) Str::uuid();
            $this->disablements[$id] = [
                'id' => $id, 'identifier' => 'ID-DEMO', 'date' => now('America/Sao_Paulo')->format('Y-m-d\TH:i:s'), 'series' => (string) ($data['series'] ?? ''),
                'initialNumber' => $data['initialNumber'] ?? null, 'finalNumber' => $data['finalNumber'] ?? null, 'reason' => $data['reason'] ?? null,
                'protocolNumber' => in_array($outcome, ['registered', 'timeout_received'], true) ? 'DEMO'.random_int(100000, 999999) : null,
                'status' => $outcome === 'timeout_received' ? 'registered' : $outcome, 'environment' => 'development',
                'messageCode' => $outcome === 'rejected' ? '241' : '102', 'messageText' => $outcome === 'rejected' ? 'Um número da faixa já foi utilizado (simulado).' : 'Inutilização de número homologado (simulado).',
            ];

            if ($outcome === 'timeout_received') {
                throw new ConnectionException('Tempo esgotado (simulado).');
            }

            return Http::response($this->disablements[$id]);
        }

        if (preg_match('#^/(product-invoices|consumer-invoices)/disablements(?:/([^/]+))?(/xml)?$#', $path, $match) && $method === 'GET') {
            if (! isset($match[2]) || $match[2] === '') {
                $items = array_values($this->disablements);

                return Http::response(['items' => $items, 'totalCount' => count($items), 'pageSize' => 100, 'hasNext' => false]);
            }

            $item = $this->disablements[$match[2]] ?? null;

            return match (true) {
                $item === null => Http::response(['message' => 'Inutilização não encontrada.'], 404),
                ($match[3] ?? '') === '/xml' => $item['status'] === 'registered'
                    ? Http::response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<procInutNFe demonstracao=\"true\"><nProt>{$item['protocolNumber']}</nProt></procInutNFe>", 200, ['Content-Type' => 'application/xml'])
                    : Http::response(['message' => 'XML indisponível.'], 404),
                default => Http::response($item),
            };
        }

        if (! preg_match('#^/(product-invoices|consumer-invoices|service-invoices)(?:/([^/]+))?(?:/(xml|pdf|check-status))?$#', $path, $match)) {
            return Http::response(['message' => 'Operação não simulada.'], 404);
        }

        $model = ['product-invoices' => 'productInvoice', 'consumer-invoices' => 'consumerInvoice', 'service-invoices' => 'serviceInvoice'][$match[1]];
        $id = $match[2] ?? null;
        $action = $match[3] ?? null;

        if ($id === null && $method === 'GET') {
            $integrationId = $request->data()['integrationId'] ?? null;
            $items = array_values(array_filter($this->invoices, fn (array $invoice): bool => $invoice['integrationId'] === $integrationId));

            return Http::response(['items' => $items, 'totalCount' => count($items), 'pageCount' => 1, 'pageSize' => 1, 'hasNext' => false]);
        }

        if ($id === null && $method === 'POST') {
            return $this->create($model, $request->data());
        }

        $invoice = $id === null ? null : ($this->invoices[$id] ?? null);

        if ($invoice === null) {
            return Http::response(['message' => 'Nota não encontrada.'], 404);
        }

        if ($action === 'xml') {
            return Http::response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<nota demonstracao=\"true\" id=\"{$id}\" situacao=\"{$invoice['status']}\"><numero>{$invoice['number']}</numero></nota>", 200, ['Content-Type' => 'application/xml']);
        }

        if ($action === 'pdf') {
            return Http::response("%PDF-1.4\n% Documento de demonstração {$id} ({$invoice['status']})\n%%EOF", 200, ['Content-Type' => 'application/pdf']);
        }

        if ($method === 'DELETE') {
            return match ($this->nextCancel) {
                'refused' => Http::response(['message' => 'Prazo de cancelamento encerrado (simulado).'], 400),
                'timeout' => throw new ConnectionException('Tempo esgotado (simulado).'),
                default => Http::response($this->invoices[$id] = $this->finish([...$invoice, 'status' => 'canceled', 'cancellation' => ['date' => now()->format('Y-m-d\TH:i:s'), 'justification' => $request->data()['reason'] ?? null]])),
            };
        }

        return Http::response($invoice);
    }

    /** @param array<string, mixed> $data */
    private function create(string $model, array $data): mixed
    {
        $outcome = $this->nextOutcome;
        $this->nextOutcome = 'authorized';
        $this->payloads[] = $data;

        if ($outcome === 'timeout') {
            throw new ConnectionException('Tempo esgotado (simulado).');
        }

        if ($outcome === 'server_error') {
            return Http::response(['message' => 'Instabilidade simulada.'], 503);
        }

        if ($outcome === 'bad_request') {
            return Http::response(['message' => 'Dados inválidos (simulado).', 'errors' => ['receiver.federalTaxNumber' => ['CPF/CNPJ inválido.']]], 400);
        }

        // Como na API real: sem o indicador, ele é deduzido da inscrição estadual; e, como na SEFAZ, não contribuinte
        // sem consumidor final é rejeitado (696).
        $code = null;

        if ($model === 'productInvoice' && $outcome === 'authorized') {
            $receiver = (array) ($data['receiver'] ?? []);
            $indicator = $receiver['stateTaxNumberIndicator'] ?? (strlen((string) ($receiver['federalTaxNumber'] ?? '')) === 14 && ctype_digit((string) ($receiver['stateTaxNumber'] ?? '')) ? 'taxPayer' : 'nonTaxPayer');

            if ($indicator === 'nonTaxPayer' && ($data['isFinalCustomer'] ?? false) !== true) {
                $outcome = 'rejected';
                $code = '696';
            } elseif ($this->requiresBenefitCode && collect((array) ($data['items'] ?? []))->contains(fn (array $item): bool => in_array($item['taxes']['icms']['cst'] ?? null, [20, 30, 40, 41, 50, 51, 53, 70, 90], true) && blank($item['taxBenefitCode'] ?? null))) {
                $outcome = 'rejected';
                $code = '930';
            }
        }

        $existing = collect($this->invoices)->first(fn (array $invoice): bool => $invoice['integrationId'] === ($data['integrationId'] ?? null));
        $id = $existing['id'] ?? (string) Str::uuid();
        $invoice = [
            'id' => $id,
            'integrationId' => $data['integrationId'] ?? null,
            'model' => $model,
            'environmentType' => $model === 'serviceInvoice' ? 'simulation' : 'development',
            'status' => $outcome,
            'series' => '1',
            'number' => 0,
            'amount' => $data['total']['invoiceAmount'] ?? ($data['payments'][0]['amount'] ?? null),
            'company' => ['federalTaxNumber' => $this->issuerCnpj],
            'rejectionCode' => $code,
        ];

        return Http::response($this->invoices[$id] = $this->finish($invoice));
    }

    /**
     * @param  array<string, mixed>  $invoice
     * @return array<string, mixed>
     */
    private function finish(array $invoice): array
    {
        if ($invoice['status'] === 'authorized' && (int) ($invoice['number'] ?? 0) === 0) {
            $invoice['number'] = ++$this->number;
            $invoice['accessKey'] = $invoice['model'] === 'serviceInvoice' ? null : str_pad((string) random_int(0, 99999999), 44, '0', STR_PAD_LEFT);
            $invoice['authorization'] = ['protocol' => 'DEMO'.random_int(100000, 999999), 'date' => now()->format('Y-m-d\TH:i:s')];
            $invoice['processingDetail'] = ['status' => 'success', 'message' => 'Autorizado (demonstração).'];
        }

        if ($invoice['status'] === 'rejected') {
            $invoice['processingDetail'] = match ($invoice['rejectionCode'] ?? null) {
                '696' => ['status' => 'success', 'code' => '696', 'message' => 'Rejeição: Operação com não contribuinte deve indicar operação com consumidor final (simulado).'],
                '930' => ['status' => 'success', 'code' => '930', 'message' => 'Rejeição: CST com benefício fiscal e não informado o código de benefício fiscal (simulado).'],
                default => ['status' => 'failed', 'code' => '539', 'message' => 'Duplicidade de NF-e com diferença na chave de acesso (simulado).'],
            };
        }

        return $invoice;
    }
}
