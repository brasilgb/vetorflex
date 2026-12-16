<?php

/*
| HOTFIX FISCAL SPEDY: classificação do destinatário da NF-e (contribuinte do ICMS, inscrição estadual e consumidor
| final), da tela ao payload, e reenvio de rejeitadas. A Spedy é simulada; nenhuma requisição sai do processo.
*/

use App\Models\User;
use App\Modules\Customers\Enums\CustomerPermission;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentEvent;
use App\Modules\ModuleManager\Models\CompanyModule;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Parties\Enums\IcmsTaxpayerIndicator;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\StateRegistration;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('fiscal');
});

function nfeData(array $receiver = [], array $item = [], array $overrides = []): array
{
    return nfseDraftData([
        'type' => 'nfe',
        'receiver' => [
            'name' => 'Comprador LTDA', 'document' => '11.222.333/0001-81',
            'address' => ['postal_code' => '90010000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Porto Alegre', 'state' => 'RS'],
            ...$receiver,
        ],
        'items' => [['description' => 'Blusa', 'quantity' => '2', 'unit_price' => '15.00', 'ncm' => '61061000', ...$item]],
        'description' => null,
        ...$overrides,
    ]);
}

function nfeDraft(array $receiver = [], array $item = [], array $overrides = []): FiscalDocument
{
    test()->post('/fiscal/documents', nfeData($receiver, $item, $overrides))->assertSessionHasNoErrors();

    return FiscalDocument::query()->latest('id')->firstOrFail();
}

function fiscalProblems(FiscalDocument $document): string
{
    return implode(' ', session('errors')?->get('fiscal') ?? []);
}

$address = fn (string $state): array => ['postal_code' => '01001000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Cidade', 'state' => $state];

test('each valid classification reaches the provider contract exactly', function (array $receiver, array $expected, bool $final) {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = nfeDraft($receiver);

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    expect($document->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect($spedy->payloads[0]['isFinalCustomer'])->toBe($final);
    expect(array_intersect_key($spedy->payloads[0]['receiver'], array_flip(['stateTaxNumber', 'stateTaxNumberIndicator'])))->toBe($expected);
})->with([
    'contribuinte, revenda, com zero à esquerda' => [['icms_taxpayer_indicator' => '1', 'state_registration' => '096/3932624', 'final_consumer' => '0'], ['stateTaxNumber' => '0963932624', 'stateTaxNumberIndicator' => 'taxPayer'], false],
    'contribuinte consumidor final' => [['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624', 'final_consumer' => '1'], ['stateTaxNumber' => '0963932624', 'stateTaxNumberIndicator' => 'taxPayer'], true],
    'contribuinte isento' => [['icms_taxpayer_indicator' => '2', 'state_registration' => 'ISENTO', 'final_consumer' => '0'], ['stateTaxNumberIndicator' => 'exempt'], false],
    'não contribuinte' => [['icms_taxpayer_indicator' => '9', 'final_consumer' => '1'], ['stateTaxNumberIndicator' => 'nonTaxPayer'], true],
    'não contribuinte com inscrição' => [['icms_taxpayer_indicator' => '9', 'state_registration' => '0963932624', 'final_consumer' => '1'], ['stateTaxNumber' => '0963932624', 'stateTaxNumberIndicator' => 'nonTaxPayer'], true],
    'CPF sem classificação' => [['document' => '529.982.247-25'], ['stateTaxNumberIndicator' => 'nonTaxPayer'], true],
]);

test('inconsistent classifications are blocked before any transmission', function (array $receiver, string $message) {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = nfeDraft($receiver);

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasErrors('fiscal');

    expect(fiscalProblems($document))->toContain($message);
    expect($document->refresh()->status)->toBe(FiscalStatus::Draft);
    expect($spedy->calls)->toBe([]);
})->with([
    'CNPJ com IE não é classificado sozinho' => [['state_registration' => '0963932624'], 'Informe o indicador de contribuinte'],
    'consumidor final sem resposta' => [['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624'], 'Informe se a operação é com consumidor final'],
    'contribuinte sem IE' => [['icms_taxpayer_indicator' => '1', 'final_consumer' => '0'], 'informe a inscrição estadual'],
    'IE com dígito errado' => [['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932625', 'final_consumer' => '0'], 'não é válida para RS'],
    'IE de outra UF' => [['icms_taxpayer_indicator' => '1', 'state_registration' => '110042490114', 'final_consumer' => '0'], 'não é válida para RS'],
    'isento com IE' => [['icms_taxpayer_indicator' => '2', 'state_registration' => '0963932624', 'final_consumer' => '0'], 'Contribuinte isento não tem inscrição'],
    'isento em UF que não aceita' => [['icms_taxpayer_indicator' => '2', 'final_consumer' => '0', 'address' => $address('MG')], 'A SEFAZ de MG não aceita'],
    'não contribuinte sem consumidor final (696)' => [['icms_taxpayer_indicator' => '9', 'final_consumer' => '0'], 'rejeição 696'],
]);

test('cfop and operation nature must match the classification, and nothing is changed automatically', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $taxpayer = ['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624', 'final_consumer' => '0'];

    $document = nfeDraft($taxpayer, ['cfop' => '6108']);
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasErrors('fiscal');
    expect(fiscalProblems($document))->toContain('6107 e 6108');

    // Consignação com a natureza padrão de venda: pede a natureza correta.
    $consignment = nfeDraft($taxpayer, ['cfop' => '6917']);
    $this->post("/fiscal/documents/{$consignment->id}/issue")->assertSessionHasErrors('fiscal');
    expect(fiscalProblems($consignment))->toContain('natureza da operação');
    expect($spedy->payloads)->toBe([]);

    $this->put("/fiscal/documents/{$consignment->id}", nfeData($taxpayer, ['cfop' => '6917'], ['tax_data' => ['operation_nature' => 'Remessa em consignação']]))->assertSessionHasNoErrors();
    $this->post("/fiscal/documents/{$consignment->id}/issue")->assertSessionHasNoErrors();
    expect($spedy->payloads[0])->operationNature->toBe('Remessa em consignação')->and($spedy->payloads[0]['items'][0]['cfop'])->toBe(6917);

    // Coerência que depende do contador: só alerta.
    $warned = nfeDraft(['icms_taxpayer_indicator' => '9', 'final_consumer' => '1']);
    $this->get("/fiscal/documents/{$warned->id}")->assertInertia(fn ($page) => $page->where('preview.ready', true)->where('preview.warnings', fn ($warnings) => str_contains((string) collect($warnings)->first(), '6107 ou 6108')));
});

test('a note rejected with 696 is corrected and resent once, keeping the attempts in the history', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = nfeDraft(['icms_taxpayer_indicator' => '9', 'final_consumer' => '1']);
    $spedy->nextOutcome = 'rejected';
    $this->post("/fiscal/documents/{$document->id}/issue");
    expect($document->refresh()->status)->toBe(FiscalStatus::Rejected);

    $this->put("/fiscal/documents/{$document->id}", nfeData(['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624', 'final_consumer' => '0']))->assertSessionHasNoErrors();
    $spedy->calls = [];
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    // Consulta primeiro; depois, um único envio com o mesmo identificador.
    expect($spedy->calls[0])->toBe("GET /product-invoices/{$document->provider_reference}");
    expect(array_count_values($spedy->calls)['POST /product-invoices'])->toBe(1);
    expect($document->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect($spedy->invoices)->toHaveCount(1);
    expect(array_unique(array_column($spedy->payloads, 'integrationId')))->toBe([$document->integration_id]);

    $attempts = FiscalDocumentEvent::query()->where('fiscal_document_id', $document->id)->where('event', 'transmitted')->orderBy('id')->pluck('description');
    expect($attempts)->toHaveCount(2)->and($attempts[0])->toContain('Transmissão 1', 'contribuinte 9')->and($attempts[1])->toContain('Transmissão 2', 'contribuinte 1', 'consumidor final não');
    expect($attempts->implode(' ').json_encode($document->request_summary))->not->toContain('0963932624');

    // Autorizado: nem edição, nem novo envio.
    $this->put("/fiscal/documents/{$document->id}", nfeData())->assertSessionHasErrors('document');
    $this->post("/fiscal/documents/{$document->id}/issue");
    expect($spedy->payloads)->toHaveCount(2);
});

test('the simulated provider reproduces the original 696 when the indicator is omitted', function () {
    fiscalReady(Company::factory()->create());

    $response = Http::post('https://sandbox-api.spedy.com.br/v1/product-invoices', ['integrationId' => 'x', 'isFinalCustomer' => false, 'receiver' => ['federalTaxNumber' => '11222333000181']]);

    expect($response->json('processingDetail.code'))->toBe('696');
});

test('a rejected note already authorized at the provider is never edited nor resent', function (string $action) {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $classification = ['icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624', 'final_consumer' => '0'];
    $document = nfeDraft($classification);
    $spedy->nextOutcome = 'rejected';
    $this->post("/fiscal/documents/{$document->id}/issue");
    $spedy->settle((string) $document->refresh()->provider_reference, 'authorized');

    $action === 'edit'
        ? $this->put("/fiscal/documents/{$document->id}", nfeData($classification, ['description' => 'Outra peça']))->assertSessionHasErrors('document')
        : $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    expect($document->refresh())->status->toBe(FiscalStatus::Authorized)->and($document->items[0]['description'])->toBe('Blusa');
    expect($spedy->payloads)->toHaveCount(1);
})->with(['edit', 'issue']);

test('a rejected note is not resent while the provider cannot confirm its situation', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = nfeDraft(['icms_taxpayer_indicator' => '9', 'final_consumer' => '1']);
    $spedy->nextOutcome = 'rejected';
    $this->post("/fiscal/documents/{$document->id}/issue");
    $spedy->unavailable = true;

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasErrors('provider');

    expect($document->refresh()->status)->toBe(FiscalStatus::Rejected);
    expect($spedy->payloads)->toHaveCount(1);
});

test('the customer record suggests the classification and the note keeps its own copy', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $party = Party::create(['company_id' => $company->id, 'type' => 'company', 'name' => 'Loja Sul', 'document' => '11222333000181', 'state_registration' => '0963932624', 'icms_taxpayer_indicator' => 1, 'final_consumer' => false]);

    $this->get('/fiscal/documents/create')->assertInertia(fn ($page) => $page->where('parties.0.icms_taxpayer_indicator', 1)->where('parties.0.final_consumer', false)->where('parties.0.state_registration', '0963932624')->has('taxpayerIndicators', 3));
    $document = nfeDraft([], [], ['receiver_party_id' => $party->id, 'receiver' => ['name' => '']]);
    expect($document->receiver)->toMatchArray(['icms_taxpayer_indicator' => 1, 'final_consumer' => false, 'state_registration' => '0963932624']);

    $party->update(['icms_taxpayer_indicator' => 9, 'final_consumer' => true]);
    expect($document->refresh()->receiver)->toMatchArray(['icms_taxpayer_indicator' => 1, 'final_consumer' => false]);

    // Cadastro de outra empresa não é listado nem aceito.
    fiscalReady($other = Company::factory()->create());
    actingAsFiscalMember($other);
    $this->get('/fiscal/documents/create')->assertInertia(fn ($page) => $page->where('parties', []));
    $this->post('/fiscal/documents', nfeData([], [], ['receiver_party_id' => $party->id]))->assertSessionHasErrors('receiver_party_id');
    $this->put("/fiscal/documents/{$document->id}", nfeData())->assertNotFound();
});

test('the nfs-e payload does not carry the goods classification', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData(['receiver' => ['name' => 'Tomador', 'document' => '11222333000181', 'state_registration' => '0963932624', 'icms_taxpayer_indicator' => '1', 'final_consumer' => '0']]))->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->sole();

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    expect($document->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect($spedy->payloads[0]['receiver'])->toBe(['name' => 'Tomador', 'federalTaxNumber' => '11222333000181']);
    expect($spedy->payloads[0])->not->toHaveKey('isFinalCustomer');
});

test('the customer form stores the classification and checks it against the state registration', function () {
    $company = Company::factory()->create();
    $user = User::factory()->create();
    $user->companies()->attach($company, ['role' => 'owner', 'is_active' => true, 'permissions' => []]);
    $module = PlatformModule::create(['identifier' => 'customers', 'name' => 'Clientes', 'description' => 'Base de clientes.', 'permissions' => CustomerPermission::catalog()]);
    CompanyModule::create(['company_id' => $company->id, 'platform_module_id' => $module->id, 'activated_by' => $user->id, 'activated_at' => now()]);
    $this->actingAs($user)->withSession(['active_company_id' => $company->id]);
    $data = ['type' => 'company', 'name' => 'Loja Sul', 'document' => '11222333000181'];

    $this->post('/customers', [...$data, 'icms_taxpayer_indicator' => '1'])->assertSessionHasErrors('state_registration');
    $this->post('/customers', [...$data, 'icms_taxpayer_indicator' => '2', 'state_registration' => '0963932624'])->assertSessionHasErrors('state_registration');
    $this->post('/customers', [...$data, 'icms_taxpayer_indicator' => '3'])->assertSessionHasErrors('icms_taxpayer_indicator');
    $this->post('/customers', [...$data, 'icms_taxpayer_indicator' => '1', 'state_registration' => '096/3932624', 'final_consumer' => '0'])->assertSessionHasNoErrors();

    $party = Party::query()->sole();
    expect($party)->icms_taxpayer_indicator->toBe(IcmsTaxpayerIndicator::Taxpayer)->final_consumer->toBeFalse()->state_registration->toBe('096/3932624');
    $this->get("/customers/{$party->id}")->assertInertia(fn ($page) => $page->where('customer.icms_taxpayer_indicator', 1)->where('customer.final_consumer', false));

    // IE sem indicador: o cadastro continua sem classificação.
    $this->put("/customers/{$party->id}", [...$data, 'state_registration' => '0963932624', 'icms_taxpayer_indicator' => '', 'final_consumer' => ''])->assertSessionHasNoErrors();
    expect($party->refresh())->icms_taxpayer_indicator->toBeNull()->final_consumer->toBeNull();
});

test('state registrations are checked by state and keep leading zeros', function (string $value, string $state, bool $valid) {
    expect(StateRegistration::isValid($value, $state))->toBe($valid);
})->with([
    ['096/3932624', 'RS', true], ['963932624', 'RS', false], ['110.042.490.114', 'SP', true], ['110042490115', 'SP', false],
    ['P-01100424.3/002', 'SP', true], ['1234567850', 'PR', true], ['1234567851', 'PR', false], ['0000000000', 'RS', false], ['ISENTO', 'RS', false],
]);
