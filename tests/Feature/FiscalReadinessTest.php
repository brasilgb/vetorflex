<?php

/*
| VETORFLEX-FISCAL-02: carta de correção só com evidência da SEFAZ, retornos de outra nota/empresa/ambiente ignorados,
| imutabilidade do documento autorizado, IBS/CBS orientado pelo contador, roteiro de preparação, liberação comercial
| por tipo no RootAdmin e confirmação do responsável. A Spedy é simulada; nenhuma requisição sai do processo.
*/

use App\Models\User;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Enums\FiscalStatus;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentCorrection;
use App\Modules\Fiscal\Models\FiscalDocumentEvent;
use App\Modules\Fiscal\Models\FiscalProviderAvailability;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Services\FiscalSettingsService;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('fiscal');
});

/** Documento emitido pelo provedor simulado (NF-e com destinatário completo, NFS-e padrão). */
function readinessDocument(string $type = 'nfe', array $item = []): FiscalDocument
{
    test()->post('/fiscal/documents', nfseDraftData($type === 'nfe' ? [
        'type' => 'nfe',
        'receiver' => ['name' => 'Comprador', 'document' => '11.222.333/0001-81', 'icms_taxpayer_indicator' => 9, 'final_consumer' => true, 'address' => ['postal_code' => '01001000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP']],
        'items' => [['description' => 'Caneca', 'quantity' => '2', 'unit_price' => '15.00', 'ncm' => '69120000', ...$item]],
    ] : []))->assertSessionHasNoErrors();
    $document = FiscalDocument::query()->latest('id')->firstOrFail();
    test()->post("/fiscal/documents/{$document->id}/issue");

    return $document->refresh();
}

test('an authorized document never has its content or fiscal identity changed', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = readinessDocument();
    expect($document->status)->toBe(FiscalStatus::Authorized);

    expect(fn () => $document->update(['total' => '1.00']))->toThrow(LogicException::class)
        ->and(fn () => FiscalDocument::query()->findOrFail($document->id)->update(['access_key' => str_repeat('9', 44)]))->toThrow(LogicException::class);

    // Arquivos e carta vigente continuam sendo atualizáveis.
    FiscalDocument::query()->findOrFail($document->id)->update(['xml_sha256' => str_repeat('a', 64)]);
    expect($document->refresh())->total->toBe('30.00')->xml_sha256->toBe(str_repeat('a', 64));
});

test('a provider return for another document, issuer or environment is ignored and recorded', function (string $field, mixed $value) {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $spedy->nextOutcome = 'enqueued';
    $document = readinessDocument('nfse');
    expect($document->status)->toBe(FiscalStatus::Processing);

    $spedy->settle((string) $document->provider_reference, 'authorized');
    data_set($spedy->invoices[$document->provider_reference], $field, $value);
    $this->post("/fiscal/documents/{$document->id}/refresh")->assertSessionHasNoErrors();

    expect($document->refresh())->status->toBe(FiscalStatus::Processing)->number->toBeNull();
    expect(FiscalDocumentEvent::query()->where('fiscal_document_id', $document->id)->where('event', 'provider_mismatch')->exists())->toBeTrue();
})->with([
    'outro identificador' => ['integrationId', 'outro-documento'],
    'outro emitente' => ['company.federalTaxNumber', '99888777000166'],
    'outro ambiente' => ['environmentType', 'production'],
]);

test('a webhook pointing to one document by id and another by reference is ignored', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $first = readinessDocument('nfse');
    $second = readinessDocument('nfse');

    spedyWebhook(['event' => 'invoice.status_changed', 'data' => ['id' => $second->provider_reference, 'integrationId' => $first->integration_id, 'status' => 'canceled']])->assertOk();

    expect($first->refresh()->status)->toBe(FiscalStatus::Authorized)->and($second->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect($spedy)->not->toBeNull();
});

test('a correction letter only counts with the SEFAZ event and its protocol', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = readinessDocument();
    $spedy->nextCorrection = 'pending';

    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertSessionHasNoErrors();
    expect(FiscalDocumentCorrection::query()->sole())->status->toBe('pending')->protocol->toBeNull();
    expect($document->refresh())->correction_count->toBe(0)->correction_letter->toBeNull();
    $this->get("/fiscal/documents/{$document->id}")->assertInertia(fn ($page) => $page->where('abilities.correct', false)->where('abilities.check_correction', true)->where('corrections.0.status_label', 'Aguardando SEFAZ'));

    // Outra carta enquanto a anterior não foi confirmada: recusada, nada enviado.
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Beta.'])->assertSessionHasErrors('letter');
    expect($spedy->requests)->toHaveCount(1);

    $spedy->settleCorrection((string) $document->provider_reference);
    $this->post("/fiscal/documents/{$document->id}/corrections/check")->assertSessionHasNoErrors();

    $correction = FiscalDocumentCorrection::query()->sole();
    expect($correction)->status->toBe('registered')->protocol->toStartWith('DEMO')->xml_path->not->toBeNull()->and($correction->sequence)->toBe(1);
    expect($document->refresh())->correction_count->toBe(1)->correction_letter->toBe('Onde se lê Rua A, leia-se Rua Alfa.');
    expect(fn () => FiscalDocumentCorrection::query()->sole()->update(['letter' => 'Outro texto qualquer de carta.']))->toThrow(LogicException::class);
});

test('a correction letter refused by SEFAZ is recorded with the authority code', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = readinessDocument();
    $spedy->nextCorrection = 'event_rejected';

    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertSessionHasNoErrors();

    expect(FiscalDocumentCorrection::query()->sole())->status->toBe('rejected')->code->toBe('573')->message->toContain('[573]');
    expect($document->refresh()->correction_count)->toBe(0);
});

test('a correction letter without response is confirmed by the events, never resent blindly', function () {
    $spedy = fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $document = readinessDocument();

    // Chegou e foi registrada, mas a resposta se perdeu: a conciliação encontra o evento.
    $spedy->nextCorrection = 'timeout_received';
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa.'])->assertSessionHasErrors('letter');
    expect(FiscalDocumentCorrection::query()->sole()->status)->toBe('unconfirmed');
    $this->artisan('fiscal:reconcile')->assertSuccessful();
    expect(FiscalDocumentCorrection::query()->sole()->status)->toBe('registered');

    // Não chegou: sem evento depois do prazo, dada como não registrada, e uma nova carta pode seguir.
    $spedy->nextCorrection = 'timeout';
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa. Sala 2.'])->assertSessionHasErrors('letter');
    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa. Sala 3.'])->assertSessionHasErrors('letter');
    $this->travel(16)->minutes();
    $this->artisan('fiscal:reconcile')->assertSuccessful();
    expect(FiscalDocumentCorrection::query()->latest('id')->firstOrFail()->status)->toBe('not_found');

    $this->post("/fiscal/documents/{$document->id}/correction", ['letter' => 'Onde se lê Rua A, leia-se Rua Alfa. Sala 3.'])->assertSessionHasNoErrors();
    expect($document->refresh())->correction_count->toBe(2)->correction_letter->toBe('Onde se lê Rua A, leia-se Rua Alfa. Sala 3.');
    expect(count($spedy->requests))->toBe(3);
});

test('regime normal companies need the accountant decision on IBS/CBS before issuing', function () {
    $spedy = fiscalReady($company = Company::factory()->create(), [
        'tax_regime' => 'regimeNormal',
        'product_defaults' => ['unit' => 'UN', 'origin' => '0', 'cfop' => '5102', 'icms_situation' => '41', 'pis_situation' => '07', 'cofins_situation' => '07'],
    ]);
    actingAsFiscalMember($company);
    $setting = FiscalSetting::query()->sole();
    $settings = app(FiscalSettingsService::class);

    expect($settings->blockers($setting, DocumentType::Nfe))->toContain('Defina com o contador o tratamento do IBS/CBS (Reforma Tributária) nas configurações fiscais.');

    // Envio definido, sem códigos: a NFS-e é bloqueada, e o item de NF-e sem CST/classificação aparece na pré-visualização.
    $setting->update(['ibs_cbs' => ['mode' => 'send']]);
    expect($settings->blockers($setting->refresh(), DocumentType::Nfse))->toContain('Informe CST, classificação tributária, indicador da operação do IBS/CBS da NFS-e (fornecidos pelo contador).');
    $this->post('/fiscal/documents', nfseDraftData(['type' => 'nfe', 'receiver' => ['name' => 'Comprador', 'document' => '11222333000181', 'icms_taxpayer_indicator' => 9, 'final_consumer' => true, 'address' => ['postal_code' => '01001000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP']], 'items' => [['description' => 'Caneca', 'quantity' => '1', 'unit_price' => '10.00', 'ncm' => '69120000', 'c_benef' => 'SP099999']]]));
    $draft = FiscalDocument::query()->latest('id')->firstOrFail();
    $this->get("/fiscal/documents/{$draft->id}")->assertInertia(fn ($page) => $page->where('preview.ready', false)
        ->where('preview.problems', fn ($problems) => collect($problems)->contains(fn ($problem) => str_contains($problem, 'IBS/CBS de "Caneca"'))));

    // Com os códigos do contador: enviados como informados, sem alíquotas ou valores presumidos.
    $setting->update(['ibs_cbs' => ['mode' => 'send', 'cst' => '000', 'classification' => '000001', 'nfse_cst' => '000', 'nfse_classification' => '000001', 'nfse_operation_indicator' => '100301']]);
    $this->post("/fiscal/documents/{$draft->id}/issue")->assertSessionHasNoErrors();
    expect($draft->refresh()->status)->toBe(FiscalStatus::Authorized);
    expect(end($spedy->payloads)['items'][0]['taxes']['ibsCbs'])->toBe(['cst' => 0, 'classification' => 1]);

    $nfse = readinessDocument('nfse');
    expect($nfse->status)->toBe(FiscalStatus::Authorized)->and(end($spedy->payloads)['ibsCbs'])->toBe(['cst' => 0, 'classification' => 1, 'operationIndicatorCode' => '100301', 'isPersonalUse' => false]);
});

test('the item IBS/CBS codes override the company default and changing the treatment asks for a new confirmation', function () {
    $spedy = fiscalReady($company = Company::factory()->create(), ['ibs_cbs' => ['mode' => 'send', 'cst' => '000', 'classification' => '000001']]);
    actingAsFiscalMember($company);

    readinessDocument('nfe', ['ibs_cbs_cst' => '200', 'ibs_cbs_classification' => '200001']);
    expect(end($spedy->payloads)['items'][0]['taxes']['ibsCbs'])->toBe(['cst' => 200, 'classification' => 200001]);

    $data = ['legal_name' => 'Empresa Teste LTDA', 'cnpj' => '11222333000181', 'address' => ['postal_code' => '01001000', 'street' => 'Rua Teste', 'number' => '10', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP'],
        'city_code' => '3550308', 'tax_regime' => 'simplesNacional', 'environment' => 'homologation', 'enabled_types' => ['nfse', 'nfe', 'nfce'], 'ibs_cbs' => ['mode' => 'not_required']];
    $this->post('/fiscal/settings', $data)->assertSessionHasNoErrors();
    expect(FiscalSetting::query()->sole())->tax_settings_confirmed_at->toBeNull()->and(FiscalSetting::query()->sole()->ibsCbsMode())->toBe('not_required');
    $this->post('/fiscal/settings', [...$data, 'ibs_cbs' => ['mode' => 'send', 'cst' => '12']])->assertSessionHasErrors('ibs_cbs.cst');
});

test('the setup checklist explains each pending step and where to solve it', function () {
    fiscalReady($company = Company::factory()->create(), ['state_registration' => null, 'certificate_expires_at' => now()->addDays(10), 'nfce_csc' => null]);
    actingAsFiscalMember($company);

    $this->get('/fiscal/settings')->assertOk()->assertInertia(fn ($page) => $page->has('checklist', 10)
        ->where('checklist.0.key', 'company')->where('checklist.0.status', 'done')
        ->where('checklist.1.key', 'registrations')->where('checklist.1.status', 'pending')
        ->where('checklist.2.key', 'accreditation')->where('checklist.2.status', 'attention')
        ->where('checklist.3.key', 'certificate')->where('checklist.3.status', 'attention')
        ->where('checklist.6.key', 'csc')->where('checklist.6.status', 'pending')
        ->where('checklist.9.key', 'homologation')->where('checklist.9.status', 'attention'));

    $this->post('/fiscal/settings', ['legal_name' => 'Empresa Teste LTDA', 'cnpj' => '11222333000181', 'state_registration' => '110042490114',
        'address' => ['postal_code' => '01001000', 'street' => 'Rua Teste', 'number' => '10', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP'],
        'city_code' => '3550308', 'tax_regime' => 'simplesNacional', 'environment' => 'homologation', 'enabled_types' => ['nfse'],
        'readiness' => ['city_accreditation' => true]])->assertSessionHasNoErrors();

    $this->get('/fiscal/settings')->assertInertia(fn ($page) => $page->where('checklist.2.status', 'done')->where('checklist.6.status', 'skipped'));
});

test('root admin authorizes production before the tenant sets up the issuer, without a test invoice or verified email', function () {
    $other = Company::factory()->create();
    fiscalReady($other, ['environment' => 'production']);
    $company = Company::factory()->create();
    $owner = actingAsFiscalMember($company);
    $owner->forceFill(['email_verified_at' => null])->save();
    FiscalProviderAvailability::query()->update(['environment' => 'production']);
    $admin = User::factory()->create(['is_root_admin' => true]);

    // A empresa ainda não abriu o fiscal: a página da empresa no RootAdmin prepara a configuração para a autorização.
    expect(FiscalSetting::query()->where('company_id', $company->id)->exists())->toBeFalse();
    $this->actingAs($admin)->get("/rootadmin/companies/{$company->id}?tab=fiscal")->assertOk()
        ->assertInertia(fn ($page) => $page->where('fiscal.is_registered', false)->where('fiscal.released_types', [])->where('fiscal.homologated_types', []));
    $setting = FiscalSetting::query()->where('company_id', $company->id)->sole();
    expect($setting->enabled_types)->toBe([]);

    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/access", ['all' => false, 'allowed_types' => ['nfse']])->assertSessionHasNoErrors();
    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/release", ['released_types' => ['nfse', 'nfe']])->assertSessionHasErrors('released_types');
    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/release", ['released_types' => ['nfse']])->assertSessionHasNoErrors();
    expect($setting->refresh())->released_types->toBe(['nfse'])->production_released_by->toBe($admin->name)
        ->and($owner->refresh()->email_verified_at)->toBeNull();

    // Com a autorização dada, a emissão segue bloqueada pelas pendências técnicas do cadastro.
    actingAsFiscalMember($company, user: $owner);
    $setting->update(['environment' => 'production']);
    $settings = app(FiscalSettingsService::class);
    expect($settings->blockers($setting->refresh(), DocumentType::Nfse))->toContain('Habilite a NFS-e nas configurações fiscais.', 'Cadastre a empresa como emissora no provedor fiscal.', 'Envie o certificado digital A1 da empresa.')
        ->not->toContain('A emissão de NFS-e em produção ainda não foi liberada pela plataforma para esta empresa.');
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $draft = FiscalDocument::query()->where('company_id', $company->id)->latest('id')->firstOrFail();
    $this->post("/fiscal/documents/{$draft->id}/issue")->assertSessionHasErrors('fiscal');
    expect($draft->refresh()->status)->toBe(FiscalStatus::Draft);

    // Emitente cadastrado e configuração concluída: emite em produção sem nova aprovação e sem e-mail confirmado.
    fiscalReady($company, ['environment' => 'production']);
    FiscalProviderAvailability::query()->update(['environment' => 'production']);
    expect($settings->blockers($setting->refresh(), DocumentType::Nfse))->toBe([])
        ->and($settings->blockers($setting, DocumentType::Nfe))->toBe(['NF-e não está liberada para esta empresa. Contate o suporte para habilitar.']);
    $this->post("/fiscal/documents/{$draft->id}/issue")->assertSessionHasNoErrors();
    expect($draft->refresh()->status)->not->toBe(FiscalStatus::Draft)->and($draft->environment)->toBe('production')
        ->and($owner->refresh()->email_verified_at)->toBeNull();

    // Tipo não autorizado: recusado.
    $this->post('/fiscal/documents', nfseDraftData([
        'type' => 'nfe',
        'receiver' => ['name' => 'Comprador', 'document' => '11.222.333/0001-81', 'icms_taxpayer_indicator' => 9, 'final_consumer' => true, 'address' => ['postal_code' => '01001000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP']],
        'items' => [['description' => 'Caneca', 'quantity' => '2', 'unit_price' => '15.00', 'ncm' => '69120000']],
    ]));
    $nfe = FiscalDocument::query()->where('company_id', $company->id)->where('type', 'nfe')->sole();
    $this->post("/fiscal/documents/{$nfe->id}/issue")->assertSessionHasErrors('fiscal');
    expect($nfe->refresh()->status)->toBe(FiscalStatus::Draft);

    // A autorização é da empresa: a outra, sem autorização, continua bloqueada em produção.
    expect($settings->blockers(FiscalSetting::query()->where('company_id', $other->id)->sole(), DocumentType::Nfse))
        ->toContain('A emissão de NFS-e em produção ainda não foi liberada pela plataforma para esta empresa.');

    // Revogação: a emissão em produção volta a ser recusada.
    $this->actingAs($admin)->patch("/rootadmin/fiscal/companies/{$setting->id}/release", ['released_types' => []])->assertSessionHasNoErrors();
    expect($setting->refresh())->released_types->toBe([])->production_released_at->toBeNull();
    actingAsFiscalMember($company, user: $owner);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $revoked = FiscalDocument::query()->where('company_id', $company->id)->latest('id')->firstOrFail();
    $this->post("/fiscal/documents/{$revoked->id}/issue")->assertSessionHasErrors('fiscal');
    expect($revoked->refresh()->status)->toBe(FiscalStatus::Draft);
});

test('root admin blocks issuance and limits the document types of a company', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $draft = FiscalDocument::query()->find(readinessDocument('nfse')->id);
    $setting = FiscalSetting::query()->sole();
    $admin = User::factory()->create(['is_root_admin' => true]);

    $this->actingAs($admin);
    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/block", ['blocked' => true, 'reason' => 'curto'])->assertSessionHasErrors('reason');
    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/block", ['blocked' => true, 'reason' => 'Certificado de outro CNPJ enviado por engano'])->assertSessionHasNoErrors();
    $this->patch("/rootadmin/fiscal/companies/{$setting->id}/access", ['all' => false, 'allowed_types' => ['nfse']])->assertSessionHasNoErrors();

    $settings = app(FiscalSettingsService::class);
    expect($settings->blockers($setting->refresh(), DocumentType::Nfse))->toBe(['Emissão bloqueada pela plataforma: Certificado de outro CNPJ enviado por engano Contate o suporte.']);

    actingAsFiscalMember($company);
    $this->post('/fiscal/documents', nfseDraftData())->assertSessionHasNoErrors();
    $blocked = FiscalDocument::query()->latest('id')->firstOrFail();
    $this->post("/fiscal/documents/{$blocked->id}/issue")->assertSessionHasErrors('fiscal');
    expect($blocked->refresh()->status)->toBe(FiscalStatus::Draft)->and($draft?->status)->toBe(FiscalStatus::Authorized);

    $this->actingAs($admin)->patch("/rootadmin/fiscal/companies/{$setting->id}/block", ['blocked' => false])->assertSessionHasNoErrors();
    expect($settings->blockers($setting->refresh(), DocumentType::Nfse))->toBe([])
        ->and($settings->blockers($setting, DocumentType::Nfe))->toBe(['NF-e não está liberada para esta empresa. Contate o suporte para habilitar.']);
});
