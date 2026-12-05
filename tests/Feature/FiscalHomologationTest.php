<?php

/*
| VETORFLEX-FISCAL-01: carta de correção, inutilização de numeração, consulta por identificador de integração,
| webhooks com o provedor indisponível, concorrência na transmissão, numeração interna e BI fiscal. A Spedy é simulada
| (Database\Seeders\Support\SimulatedSpedy); nenhuma requisição sai do processo.
*/

use App\Modules\Fiscal\Enums\FiscalPermission;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Jobs\ProcessFiscalWebhook;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentEvent;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Models\FiscalWebhookEvent;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\Spedy\SpedyClient;
use App\Modules\Fiscal\Services\FiscalDocumentService;
use App\Modules\Fiscal\Services\FiscalQueries;
use App\Modules\Fiscal\Services\FiscalWebhookService;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('fiscal');
});

/** NF-e autorizada pelo provedor simulado. */
function authorizedNfe(): FiscalDocument
{
    test()->post('/fiscal/documents', nfseDraftData([
        'type' => 'nfe',
        'receiver' => ['name' => 'Comprador', 'document' => '11.222.333/0001-81', 'address' => ['postal_code' => '01001000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP']],
        'items' => [['description' => 'Caneca', 'quantity' => '2', 'unit_price' => '15.00', 'ncm' => '69120000']],
    ]))->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->latest('id')->firstOrFail();
    test()->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    return $document->refresh();
}

function disablementData(array $overrides = []): array
{
    return ['type' => 'nfe', 'series' => '1', 'initial_number' => '50', 'final_number' => '52', 'reason' => 'Numeração pulada por falha no sistema emissor', 'idempotency_key' => (string) Str::uuid(), ...$overrides];
}

test('the integration id lookup never takes another invoice from the provider list', function () {
    Http::fake([
        '*/service-invoices*' => Http::sequence()
            ->push(['items' => [['id' => 'outra-nota', 'status' => 'authorized', 'number' => 77]]])
            ->push(['items' => [['id' => 'outra-nota', 'integrationId' => 'outro-id', 'status' => 'authorized']]])
            ->push(['items' => [['id' => 'nota-certa', 'integrationId' => 'id-certo', 'status' => 'authorized']]]),
    ]);
    $client = new SpedyClient('https://sandbox.test/v1', 'chave');

    expect($client->findInvoiceByIntegrationId('nfse', 'id-certo'))->toBeNull()
        ->and($client->findInvoiceByIntegrationId('nfse', 'id-certo'))->toBeNull()
        ->and($client->findInvoiceByIntegrationId('nfse', 'id-certo'))->id->toBe('nota-certa');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'integrationId=id-certo'));
});

test('a webhook is retried while the provider is down instead of being marked as processed', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->latest('id')->firstOrFail();
    $spedy->nextOutcome = 'enqueued';
    $this->post("/fiscal/documents/{$document->id}/issue");
    $reference = (string) $document->refresh()->provider_reference;
    $spedy->settle($reference, 'authorized');

    Queue::fake();
    spedyWebhook(['id' => 'msg_down', 'event' => 'invoice.status_changed', 'data' => ['id' => $reference, 'status' => 'authorized']], id: 'msg_down')->assertOk();
    Queue::assertPushed(ProcessFiscalWebhook::class);
    $event = FiscalWebhookEvent::query()->sole();

    $spedy->unavailable = true;
    expect(fn () => app(FiscalWebhookService::class)->process($event))->toThrow(FiscalProviderException::class);
    expect($event->refresh())->status->toBe('failed')->attempts->toBe(1)->and($document->refresh()->status)->toBe(FiscalStatus::Processing);

    $spedy->unavailable = false;
    app(FiscalWebhookService::class)->process($event->refresh());
    expect($event->refresh()->status)->toBe('processed')->and($document->refresh()->status)->toBe(FiscalStatus::Authorized);
});

test('running the transmission twice sends the document only once', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->latest('id')->firstOrFail();

    Queue::fake();
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();
    expect($document->refresh()->status)->toBe(FiscalStatus::Queued);

    $service = app(FiscalDocumentService::class);
    $service->transmit($document);
    $service->transmit($document);

    expect($spedy->payloads)->toHaveCount(1)->and($document->refresh()->status)->toBe(FiscalStatus::Authorized);
});

test('internal numbers are sequential per company and never repeated', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);

    foreach (range(1, 3) as $attempt) {
        $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    }

    $other = Company::factory()->create();
    fiscalReady($other);
    actingAsFiscalMember($other);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();

    expect(FiscalDocument::query()->where('company_id', $company->id)->orderBy('id')->pluck('local_number')->all())->toBe([1, 2, 3])
        ->and(FiscalDocument::query()->where('company_id', $other->id)->pluck('local_number')->all())->toBe([1]);
});

test('an authorized nf-e receives a correction letter that replaces the previous one', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = authorizedNfe();

    $this->get("/fiscal/documents/{$document->id}")->assertInertia(fn ($page) => $page->where('abilities.correct', true));
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'curta'])->assertSessionHasErrors('letter');

    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertSessionHasNoErrors();
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa. Complemento: sala 2.'])->assertSessionHasNoErrors();

    expect($document->refresh())->correction_count->toBe(2)->correction_letter->toBe('Onde se lê Rua A, leia-se Rua Alfa. Complemento: sala 2.')->status->toBe(FiscalStatus::Authorized);
    expect(array_column($spedy->requests, 'correction'))->toBe([$document->provider_reference, $document->provider_reference]);
    expect(FiscalDocumentEvent::query()->where('fiscal_document_id', $document->id)->where('event', 'correction_sent')->count())->toBe(2);
});

test('a refused correction letter is kept in the history and changes nothing', function (string $outcome, string $event) {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = authorizedNfe();
    $spedy->nextCorrection = $outcome;

    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertSessionHasErrors('letter');

    expect($document->refresh())->correction_count->toBe(0)->correction_letter->toBeNull();
    expect(FiscalDocumentEvent::query()->where('fiscal_document_id', $document->id)->pluck('event'))->toContain($event);
})->with([['refused', 'correction_refused'], ['timeout', 'correction_unconfirmed']]);

test('correction letters only exist for authorized nf-e and need the issue permission', function () {
    fiscalReady($company = Company::factory()->create());
    $owner = actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $nfse = FiscalDocument::query()->latest('id')->firstOrFail();
    $this->post("/fiscal/documents/{$nfse->id}/issue");

    $this->post("/fiscal/documents/{$nfse->id}/correction", ['letter' => 'Correção de descrição do serviço.'])->assertSessionHasErrors('letter');
    $nfe = authorizedNfe();

    actingAsFiscalMember($company, [FiscalPermission::View, FiscalPermission::Cancel]);
    $this->post("/fiscal/documents/{$nfe->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertForbidden();
    expect($nfe->refresh()->correction_count)->toBe(0)->and($owner)->not->toBeNull();
});

test('a number range is disabled once, with the request recorded', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $data = disablementData();

    $this->post('/fiscal/disablements', $data)->assertSessionHasNoErrors()->assertRedirect('/fiscal/disablements');
    $this->post('/fiscal/disablements', $data)->assertSessionHasNoErrors();

    expect(FiscalNumberDisablement::query()->sole())->status->toBe('registered')->protocol->toStartWith('DEMO')->initial_number->toBe(50)->final_number->toBe(52)->environment->toBe('homologation');
    expect($spedy->requests)->toHaveCount(1)->and($spedy->requests[0])->toMatchArray(['disablement' => '/product-invoices/disablements', 'series' => 1, 'initialNumber' => 50, 'finalNumber' => 52]);
    $this->get('/fiscal/disablements')->assertOk()->assertInertia(fn ($page) => $page->component('fiscal/disablements')->has('disablements', 1)->where('disablements.0.status_label', 'Homologada'));

    // Sobreposição com a faixa homologada.
    $this->post('/fiscal/disablements', disablementData(['initial_number' => '52', 'final_number' => '60']))->assertSessionHasErrors('initial_number');
    // A NFC-e tem numeração própria: a mesma faixa é aceita.
    $this->post('/fiscal/disablements', disablementData(['type' => 'nfce']))->assertSessionHasNoErrors();
    expect($spedy->requests[1]['disablement'])->toBe('/consumer-invoices/disablements');
});

test('a disablement never includes a number already used by a document', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = authorizedNfe();

    $this->post('/fiscal/disablements', disablementData(['initial_number' => (string) ((int) $document->number - 1), 'final_number' => $document->number]))
        ->assertSessionHasErrors(['initial_number' => 'A faixa inclui números já usados por documentos da empresa: '.$document->number.'. Inutilize apenas números que nunca foram autorizados.']);
    $this->post('/fiscal/disablements', disablementData(['type' => 'nfse']))->assertSessionHasErrors('type');
    $this->post('/fiscal/disablements', disablementData(['initial_number' => '10', 'final_number' => '5']))->assertSessionHasErrors('final_number');
    $this->post('/fiscal/disablements', disablementData(['initial_number' => '1', 'final_number' => '2000']))->assertSessionHasErrors('final_number');
    $this->post('/fiscal/disablements', disablementData(['reason' => 'curta']))->assertSessionHasErrors('reason');

    expect(FiscalNumberDisablement::query()->count())->toBe(0)->and($spedy->requests)->toBe([]);
});

test('an unconfirmed or rejected disablement can be resent with the same range', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $spedy->nextDisablement = 'timeout';

    $this->post('/fiscal/disablements', disablementData());
    $disablement = FiscalNumberDisablement::query()->sole();
    expect($disablement)->status->toBe('unconfirmed')->message->not->toBeNull();

    $spedy->nextDisablement = 'rejected';
    $this->post("/fiscal/disablements/{$disablement->id}/retry")->assertRedirect('/fiscal/disablements');
    expect($disablement->refresh())->status->toBe('rejected')->message->toContain('[241]');

    $this->post("/fiscal/disablements/{$disablement->id}/retry");
    expect($disablement->refresh())->status->toBe('registered');
    $this->post("/fiscal/disablements/{$disablement->id}/retry")->assertSessionHasErrors('disablement');
    expect($spedy->requests)->toHaveCount(3);
});

test('disabling numbers needs the cancel permission and stays within the company', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $this->post('/fiscal/disablements', disablementData());
    $disablement = FiscalNumberDisablement::query()->sole();

    actingAsFiscalMember($company, [FiscalPermission::View]);
    $this->get('/fiscal/disablements')->assertOk()->assertInertia(fn ($page) => $page->where('canRequest', false));
    $this->post('/fiscal/disablements', disablementData(['initial_number' => '80', 'final_number' => '80']))->assertForbidden();

    $other = Company::factory()->create();
    fiscalReady($other);
    actingAsFiscalMember($other);
    $this->post("/fiscal/disablements/{$disablement->id}/retry")->assertNotFound();
    $this->get('/fiscal/disablements')->assertInertia(fn ($page) => $page->has('disablements', 0));
});

test('the fiscal indicators count the period movement and split the authorized value by type', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $nfse = FiscalDocument::query()->latest('id')->firstOrFail();
    $this->post("/fiscal/documents/{$nfse->id}/issue");
    authorizedNfe();
    $this->post("/fiscal/documents/{$nfse->id}/cancel", ['reason' => 'Serviço não prestado ao tomador'])->assertSessionHasNoErrors();

    $indicators = app(FiscalQueries::class)->indicators($company, CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay());

    expect($indicators)->submitted_count->toBe(2)->cancelled_count->toBe(1)->authorized_count->toBe(1);
    expect($indicators['authorized_by_type'])->toBe(['nfe' => ['count' => 1, 'total' => '30.00']]);
});
