<?php

/*
| FISCAL-02: código de benefício fiscal (cBenef) por item, do cadastro do produto ao payload, e a rejeição 930.
| Empresas, pessoas e produtos fictícios; a Spedy é simulada e nenhuma requisição sai do processo. Os códigos servem
| para testar o sistema: não são orientação de enquadramento.
*/

use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentEvent;
use App\Modules\Fiscal\Services\StateBenefitTables;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductImport;
use App\Modules\Sales\Models\SaleOrder;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('fiscal');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00', 'America/Sao_Paulo'));
});

const MISSING_BENEFIT = 'Código de benefício fiscal não informado para a tributação selecionada.';

/** Emitente de SP no Regime Normal (CRT 3), salvo alteração. */
function benefitReady(Company $company, array $overrides = [])
{
    return fiscalReady($company, [
        'tax_regime' => 'regimeNormal',
        'ibs_cbs' => ['mode' => 'not_required'],
        'product_defaults' => ['unit' => 'UN', 'origin' => '0', 'cfop' => '5102', 'icms_situation' => '40', 'pis_situation' => '99', 'cofins_situation' => '99'],
        ...$overrides,
    ]);
}

/** Remessa em consignação de SP para contribuinte do RS. */
function benefitData(array $items, array $overrides = []): array
{
    return nfseDraftData([
        'type' => 'nfe',
        'receiver' => [
            'name' => 'Loja Fictícia do Sul LTDA', 'document' => '11.222.333/0001-81', 'icms_taxpayer_indicator' => '1', 'state_registration' => '0963932624', 'final_consumer' => '0',
            'address' => ['postal_code' => '90010000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Porto Alegre', 'state' => 'RS'],
        ],
        'items' => $items,
        'description' => null,
        'tax_data' => ['operation_nature' => 'Remessa em consignação'],
        ...$overrides,
    ]);
}

function benefitItems(int $count = 1, array $overrides = []): array
{
    return array_map(fn (int $number): array => ['description' => "Peça {$number}", 'quantity' => '1', 'unit_price' => '10.00', 'ncm' => '61061000', 'cfop' => '6917', 'origin' => '0', 'icms_situation' => '40', ...$overrides], range(1, $count));
}

function benefitDraft(array $items, array $overrides = []): FiscalDocument
{
    test()->post('/fiscal/documents', benefitData($items, $overrides))->assertSessionHasNoErrors();

    return FiscalDocument::query()->latest('id')->firstOrFail();
}

/** Pendências e alertas da ficha. */
function benefitPreview(FiscalDocument $document): array
{
    $preview = [];
    test()->get("/fiscal/documents/{$document->id}")->assertInertia(function ($page) use (&$preview) {
        $preview = $page->toArray()['props']['preview'];

        return $page;
    });

    return $preview;
}

test('a 15 item SP to RS consignment rejected with 930 is completed and resent with one code per item', function () {
    $spedy = benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $spedy->requiresBenefitCode = true;

    // Rejeitada antes de existir a conferência: transmitida com a regra ainda fora de vigência.
    $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00:00', 'America/Sao_Paulo'));
    $document = benefitDraft(benefitItems(15));
    $this->post("/fiscal/documents/{$document->id}/issue");
    expect($document->refresh())->status->toBe(FiscalStatus::Rejected)->error_message->toContain('código de benefício fiscal');
    expect($spedy->payloads[0]['items'])->toHaveCount(15)->and($spedy->payloads[0]['items'][0])->not->toHaveKey('taxBenefitCode');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00', 'America/Sao_Paulo'));

    // Ausência: uma pendência por item, e o reenvio não sai.
    $preview = benefitPreview($document);
    expect($preview['ready'])->toBeFalse()->and($preview['item_issues'])->toHaveCount(15);
    expect($preview['item_issues'][0])->toBe(['item' => 0, 'field' => 'c_benef', 'message' => 'Item 1 — '.MISSING_BENEFIT]);
    expect($preview['problems'])->toContain('Item 15 — '.MISSING_BENEFIT);
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasErrors('fiscal');
    expect($spedy->payloads)->toHaveCount(1);

    // Preenchimento parcial: salva, e só os itens vazios seguem pendentes.
    $items = benefitItems(15);
    $items[0]['c_benef'] = ' sp010010 ';
    $this->put("/fiscal/documents/{$document->id}", benefitData($items))->assertSessionHasNoErrors();
    expect($document->refresh()->items[0]['c_benef'])->toBe('SP010010')->and($document->items[1])->not->toHaveKey('c_benef');
    expect(benefitPreview($document)['item_issues'])->toHaveCount(14);

    // Completo, com códigos diferentes, e recuperado ao reabrir.
    foreach ($items as $index => $item) {
        $items[$index]['c_benef'] = $index < 10 ? 'SP010010' : 'SP099090';
    }
    $this->put("/fiscal/documents/{$document->id}", benefitData($items))->assertSessionHasNoErrors();
    $this->get("/fiscal/documents/{$document->id}/edit")->assertInertia(fn ($page) => $page->where('document.items.14.c_benef', 'SP099090')->where('itemIssues', []));
    expect(benefitPreview($document)['ready'])->toBeTrue();

    // Alteração depois de pronta: o reenvio usa o último valor.
    $items[14]['c_benef'] = 'SP010010';
    $this->put("/fiscal/documents/{$document->id}", benefitData($items))->assertSessionHasNoErrors();
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    expect($document->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect(array_column($spedy->payloads[1]['items'], 'taxBenefitCode'))->toBe([...array_fill(0, 10, 'SP010010'), ...array_fill(0, 4, 'SP099090'), 'SP010010']);
    expect($spedy->payloads[1]['items'][0])->cfop->toBe(6917)->taxes->icms->toBe(['origin' => 0, 'cst' => 40]);
    expect($spedy->payloads[1]['integrationId'])->toBe($spedy->payloads[0]['integrationId'])->and($spedy->invoices)->toHaveCount(1);
    // Regressão da 696: a classificação do destinatário continua no payload.
    expect($spedy->payloads[1])->isFinalCustomer->toBeFalse()->and($spedy->payloads[1]['receiver'])->toMatchArray(['stateTaxNumber' => '0963932624', 'stateTaxNumberIndicator' => 'taxPayer']);
    expect(FiscalDocumentEvent::query()->where('event', 'transmitted')->latest('id')->value('description'))->toContain('cBenef SP010010, SP099090');
});

test('codes refused by the SP table block the issue', function (array $item, string $message) {
    $spedy = benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = benefitDraft(benefitItems(1, $item));

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasErrors('fiscal');

    expect(implode(' ', session('errors')->get('fiscal')))->toContain("Item 1 — {$message}");
    expect($spedy->payloads)->toBe([]);
})->with([
    'código do RS em emitente de SP' => [['c_benef' => 'RS051601'], 'O código de benefício fiscal RS051601 não é de SP, UF do emitente (é de RS).'],
    'vencido' => [['c_benef' => 'SP010340'], 'O código de benefício fiscal SP010340 deixou de valer em 30/04/2026.'],
    'SEM CBENEF desativado em SP' => [['c_benef' => 'SEM CBENEF'], 'O código de benefício fiscal SEM CBENEF deixou de valer em 30/06/2026.'],
    'CST não aceito pelo código' => [['c_benef' => 'SP099999'], 'O código de benefício fiscal SP099999 não vale para o CST 40 (aceita: 41, 90).'],
    'CST sem benefício' => [['c_benef' => 'SP010010', 'icms_situation' => '60'], 'O CST 60 não usa código de benefício fiscal em SP.'],
    'ausente no CST 41' => [['icms_situation' => '41'], MISSING_BENEFIT],
    'ausente no CST 50' => [['icms_situation' => '50'], MISSING_BENEFIT],
]);

test('nothing is required beyond what the published rule proves', function (array $setting, array $item, ?string $date, ?string $warning) {
    $spedy = benefitReady($company = Company::factory()->create(), $setting);
    actingAsFiscalMember($company);
    $this->travelTo(CarbonImmutable::parse($date ?? '2026-12-16 12:00:00', 'America/Sao_Paulo'));
    $document = benefitDraft(benefitItems(1, $item));

    expect($preview = benefitPreview($document))->ready->toBeTrue()->item_issues->toBe([]);
    $warning === null ? expect($preview['warnings'])->toBe([]) : expect(implode(' ', $preview['warnings']))->toContain($warning);

    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();
    expect($spedy->payloads[0]['items'][0]['taxBenefitCode'] ?? null)->toBe($item['c_benef'] ?? null);
})->with([
    'CST 60 sem código' => [[], ['icms_situation' => '60'], null, null],
    'CST 40 antes da vigência' => [[], [], '2026-04-05 23:59:00', null],
    'CST 40 em UF sem tabela' => [['address' => ['street' => 'Rua B', 'number' => '1', 'district' => 'Centro', 'postal_code' => '80010000', 'city' => 'Curitiba', 'state' => 'PR']], [], null, null],
    'código em UF sem tabela' => [['address' => ['street' => 'Rua B', 'number' => '1', 'district' => 'Centro', 'postal_code' => '80010000', 'city' => 'Curitiba', 'state' => 'PR']], ['c_benef' => 'PR800001'], null, 'ainda não tem a tabela de cBenef da UF do emitente (PR)'],
    'código novo, fora da versão da tabela' => [[], ['c_benef' => 'SP058824'], null, 'não consta na tabela de cBenef de SP'],
    'observação oficial do código' => [[], ['c_benef' => 'SP099999', 'icms_situation' => '41'], null, 'Indicar fundamentação legal nas informações complementares'],
    'Simples, CSOSN tributado' => [['tax_regime' => 'simplesNacional'], ['icms_situation' => '102'], null, null],
    'Simples, CSOSN 400 só alerta' => [['tax_regime' => 'simplesNacional'], ['icms_situation' => '400'], null, 'também do Simples Nacional'],
]);

test('a code that does not apply to Simples Nacional is blocked', function () {
    benefitReady($company = Company::factory()->create(), ['tax_regime' => 'simplesNacional']);
    actingAsFiscalMember($company);

    expect(benefitPreview(benefitDraft(benefitItems(1, ['icms_situation' => '400', 'c_benef' => 'SP020010'])))['problems'])->toContain('Item 1 — O código de benefício fiscal SP020010 não se aplica ao Simples Nacional.');
});

test('the requirement starts on the published date', function () {
    benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $tables = app(StateBenefitTables::class);
    $date = CarbonImmutable::parse('2026-12-16');

    expect($tables->for('SP', $date))->version->toBe('20260626')->and($tables->for('RS', $date))->toBeNull()->and($tables->for('../SP', $date))->toBeNull();
    expect($tables->for('SP', $date)->isRequired('nfe', CarbonImmutable::parse('2026-04-05')))->toBeFalse();
    expect($tables->for('SP', $date)->isRequired('nfce', CarbonImmutable::parse('2026-04-06')))->toBeTrue();
});

test('nfce items follow the same rule and nfse never carries the code', function () {
    $spedy = benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $item = ['cfop' => '5102'];

    $nfce = benefitDraft(benefitItems(1, $item), ['type' => 'nfce', 'receiver' => null]);
    $this->post("/fiscal/documents/{$nfce->id}/issue")->assertSessionHasErrors('fiscal');
    $this->put("/fiscal/documents/{$nfce->id}", benefitData(benefitItems(1, [...$item, 'c_benef' => 'SP010010']), ['receiver' => null]))->assertSessionHasNoErrors();
    $this->post("/fiscal/documents/{$nfce->id}/issue")->assertSessionHasNoErrors();
    expect($spedy->payloads[0]['items'][0]['taxBenefitCode'])->toBe('SP010010');

    $this->post('/fiscal/documents', nfseDraftData(['items' => [['description' => 'Consultoria', 'quantity' => '1', 'unit_price' => '500.00', 'is_service' => true, 'c_benef' => 'SP010010']]]))->assertSessionHasNoErrors();
    $nfse = FiscalDocument::query()->latest('id')->firstOrFail();
    expect($nfse->items[0])->not->toHaveKey('c_benef');
    expect(benefitPreview($nfse))->ready->toBeTrue()->item_issues->toBe([]);
    $this->post("/fiscal/documents/{$nfse->id}/issue")->assertSessionHasNoErrors();
    expect(json_encode($spedy->payloads[1]))->not->toContain('enefit');
});

test('only the format is checked when saving', function (string $code, bool $valid) {
    benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $response = $this->post('/fiscal/documents', benefitData(benefitItems(1, ['c_benef' => $code])));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('items.0.c_benef');
})->with([['SP010010', true], ['00123456', true], ['PR80000012', true], ['sem cbenef', true], ['SP01001', false], ['SP0100101', false], ['SP-010010', false], ['SP01 0010', false]]);

test('the product keeps the code and suggests it to the note, where it can be replaced', function () {
    $spedy = benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company, null, ['sales', 'products']);
    $variant = sellableVariant($company, '40.00', '10');
    $product = $variant->product;

    $this->put("/fiscal/items/{$product->id}", ['ncm' => '61091000', 'merchandise_origin' => '0', 'icms_situation' => '40', 'c_benef' => ' sp010010 '])->assertSessionHasNoErrors();
    expect($product->refresh()->c_benef)->toBe('SP010010');
    $this->put("/fiscal/items/{$product->id}", ['c_benef' => 'SP-1'])->assertSessionHasErrors('c_benef');

    $customer = saleCustomer($company, ['document' => '11.222.333/0001-81']);
    $customer->update(['state_registration' => '110.042.490.114', 'icms_taxpayer_indicator' => 1, 'final_consumer' => false]);
    $customer->addresses()->create(['company_id' => $company->id, 'type' => 'billing', 'postal_code' => '01001000', 'street' => 'Rua B', 'number' => '2', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP']);
    $this->post('/sales/orders', saleOrderData($customer, [['product_variant_id' => $variant->id, 'quantity' => '1']], ['payment_condition' => 'cash', 'payment_method' => 'pix']))->assertSessionHasNoErrors();
    $order = SaleOrder::query()->sole();
    $this->post("/sales/orders/{$order->id}/confirm")->assertSessionHasNoErrors();

    $items = [];
    $this->get("/fiscal/documents/create?origin=sale&origin_id={$order->id}")->assertInertia(function ($page) use (&$items) {
        $items = $page->toArray()['props']['prefill']['items'];

        return $page->where('prefill.items.0.c_benef', 'SP010010')->where('defaultIcmsSituation', '40');
    });
    $items[0]['c_benef'] = 'SP099090';
    $this->post('/fiscal/documents', ['type' => 'nfe', 'origin' => 'sale', 'origin_id' => $order->id, 'items' => $items, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->sole();
    $this->post("/fiscal/documents/{$document->id}/issue")->assertSessionHasNoErrors();

    expect($spedy->payloads[0]['items'][0]['taxBenefitCode'])->toBe('SP099090')->and($product->refresh()->c_benef)->toBe('SP010010');
});

test('the product form stores, edits and clears the code, and it is never filled by itself', function () {
    actingAsProductsMember(Company::factory()->create());

    $this->post('/products', ['type' => 'simple', 'name' => 'Camisa'])->assertSessionHasNoErrors();
    expect($product = Product::query()->sole())->c_benef->toBeNull();
    $base = ['name' => 'Camisa', 'unit_of_measure_id' => $product->unit_of_measure_id];

    $this->put("/products/{$product->id}", [...$base, 'c_benef' => '00123456'])->assertSessionHasNoErrors();
    expect($product->refresh()->c_benef)->toBe('00123456');
    $this->get("/products/{$product->id}")->assertInertia(fn ($page) => $page->where('product.c_benef', '00123456'));
    $this->put("/products/{$product->id}", [...$base, 'c_benef' => 'curto'])->assertSessionHasErrors(['c_benef' => 'O código de benefício fiscal (cBenef) tem 8 ou 10 letras e números, sem pontos ou traços.']);
    $this->put("/products/{$product->id}", [...$base, 'c_benef' => ''])->assertSessionHasNoErrors();
    expect($product->refresh()->c_benef)->toBeNull();
});

test('the code goes through the product spreadsheet', function () {
    actingAsProductsMember(Company::factory()->create());
    $file = UploadedFile::fake()->createWithContent('produtos.csv', "nome;cbenef\nCaneta;sp010010\nLápis;errado!\n");
    $this->post('/products/imports', ['file' => $file])->assertSessionHasNoErrors();
    $import = ProductImport::query()->sole();
    $this->get("/products/imports/{$import->id}")->assertInertia(fn ($page) => $page->where('import.rows.1.status', 'invalid'));
    $this->post("/products/imports/{$import->id}/confirm");

    expect(Product::query()->sole()->c_benef)->toBe('SP010010');
    expect($this->get('/products/export')->streamedContent())->toContain('cbenef')->toContain('SP010010');
});

test('one company never reads or changes the codes of another', function () {
    benefitReady($other = Company::factory()->create());
    actingAsFiscalMember($other, null, ['products']);
    $foreign = benefitDraft(benefitItems(1, ['c_benef' => 'SP010010']));
    $product = Product::factory()->create(['company_id' => $other->id, 'c_benef' => 'SP010010']);

    benefitReady($company = Company::factory()->create());
    actingAsFiscalMember($company, null, ['products']);
    $this->get("/fiscal/documents/{$foreign->id}/edit")->assertNotFound();
    $this->put("/fiscal/documents/{$foreign->id}", benefitData(benefitItems(1, ['c_benef' => 'SP099090'])))->assertNotFound();
    $this->put("/fiscal/items/{$product->id}", ['c_benef' => 'SP099090'])->assertNotFound();
    $this->get('/fiscal/items')->assertInertia(fn ($page) => $page->has('items.data', 0));

    expect($product->refresh()->c_benef)->toBe('SP010010')->and(FiscalDocument::query()->withoutGlobalScopes()->findOrFail($foreign->id)->items[0]['c_benef'])->toBe('SP010010');
});
