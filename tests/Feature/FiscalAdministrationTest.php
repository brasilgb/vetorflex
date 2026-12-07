<?php

/*
| ABRASIL-PADRAO-FISCAL-02: a configuração fiscal é editada por categoria sem apagar as demais, o roteiro informa a
| situação de cada categoria, uma empresa só de NFS-e fica pronta sem produtos, e a central do RootAdmin filtra e
| pagina as empresas emitentes.
*/

use App\Models\User;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Services\FiscalSettingsService;
use App\Modules\Tenancy\Models\Company;

beforeEach(function () {
    $this->withoutVite();
});

test('a category saved alone keeps every other category of the fiscal setup', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);
    $before = FiscalSetting::query()->sole();

    $this->post('/fiscal/settings', ['series' => ['nfse' => '7']])->assertSessionHasNoErrors();

    $after = $before->refresh();
    expect($after->series['nfse'])->toBe('7')
        ->and($after->series['nfe'])->toBe('1')
        ->and($after->cnpj)->toBe($before->getOriginal('cnpj'))
        ->and($after->enabled_types)->toBe(['nfse', 'nfe', 'nfce'])
        ->and($after->product_defaults)->toEqual($before->product_defaults)
        ->and($after->nfse)->toEqual($before->nfse)
        ->and($after->certificate_expires_at)->not->toBeNull()
        ->and($after->tax_settings_confirmed_at)->not->toBeNull()
        ->and($after->nfce_csc)->toBe('csc-teste');
});

test('an empty request changes nothing and an absent modality list is not read as none', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);

    $this->post('/fiscal/settings', [])->assertSessionHasNoErrors();
    expect(FiscalSetting::query()->sole()->enabled_types)->toBe(['nfse', 'nfe', 'nfce']);

    $this->post('/fiscal/settings', ['enabled_types' => []])->assertSessionHasNoErrors();
    expect(FiscalSetting::query()->sole()->enabled_types)->toBe([]);
});

test('a partial category with an invalid value is refused and the stored setup stays intact', function () {
    fiscalReady($company = Company::factory()->create());
    actingAsFiscalMember($company);

    $this->post('/fiscal/settings', ['cnpj' => '123'])->assertSessionHasErrors('cnpj');
    $this->post('/fiscal/settings', ['address' => ['street' => 'Rua X']])->assertSessionHasErrors(['address.postal_code', 'address.number']);

    expect(FiscalSetting::query()->sole()->cnpj)->toBe('11222333000181');
});

test('the setup reports the situation of each category for the company modalities', function () {
    fiscalReady($company = Company::factory()->create(), ['enabled_types' => ['nfse']]);
    actingAsFiscalMember($company);

    $this->get('/fiscal/settings')->assertOk()->assertInertia(fn ($page) => $page->has('categories', 7)
        ->where('categories.0.key', 'emitter')->where('categories.0.status', 'attention')
        ->where('categories.1.key', 'modalities')->where('categories.1.status', 'done')
        ->where('categories.2.key', 'certificate')->where('categories.2.status', 'done')
        ->where('categories.3.key', 'tax')->where('categories.3.status', 'done')
        ->where('categories.4.key', 'ibs_cbs')->where('categories.4.status', 'attention')
        ->where('categories.5.key', 'nfse')->where('categories.5.status', 'done')
        ->where('categories.6.key', 'sefaz')->where('categories.6.status', 'skipped'));
});

test('a company that only issues NFS-e is ready without products, PDV or stock', function () {
    fiscalReady($company = Company::factory()->create(), [
        'enabled_types' => ['nfse'], 'state_registration' => null, 'product_defaults' => [],
        'nfce_csc_id' => null, 'nfce_csc' => null, 'tax_regime' => 'simplesNacional',
    ]);
    actingAsFiscalMember($company);

    $setting = FiscalSetting::query()->sole();

    expect(app(FiscalSettingsService::class)->blockers($setting, DocumentType::Nfse))->toBe([]);
});

test('root admin lists the emitting companies with search, status filter and server pagination', function () {
    $admin = User::factory()->create(['is_root_admin' => true]);
    fiscalReady($alpha = Company::factory()->create(['name' => 'Alfa Serviços']));
    fiscalReady($beta = Company::factory()->create(['name' => 'Beta Comércio']));
    FiscalSetting::query()->where('company_id', $beta->id)->update(['issuance_blocked_at' => now(), 'issuance_block_reason' => 'Motivo de teste para bloqueio']);

    $this->actingAs($admin)->get('/rootadmin/fiscal?search=Alfa')->assertOk()->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.company', 'Alfa Serviços')
        ->where('filters.search', 'Alfa'));

    $this->actingAs($admin)->get('/rootadmin/fiscal?status=blocked')->assertOk()->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.company', 'Beta Comércio'));

    $this->actingAs($admin)->get('/rootadmin/fiscal?status=invalido')->assertSessionHasErrors('status');
});

test('the root admin company list never exposes the provider key or the certificate password', function () {
    $admin = User::factory()->create(['is_root_admin' => true]);
    fiscalReady($company = Company::factory()->create(['name' => 'Gama LTDA']));

    $this->actingAs($admin)->get('/rootadmin/fiscal')->assertOk()
        ->assertDontSee('chave-empresa-teste')
        ->assertDontSee('csc-teste');
});
