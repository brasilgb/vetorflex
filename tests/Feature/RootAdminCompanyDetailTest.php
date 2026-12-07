<?php

/*
| VETORFLEX-PADRONIZACAO-FINAL: a administração individual da empresa reúne, por categoria, o que já existe (cadastro,
| aplicações, comercial, usuários, pagamentos, fiscal e histórico), sem expor dados fiscais do cliente nem credenciais.
*/

use App\Models\User;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['is_root_admin' => true]);
});

test('the company detail opens on the requested category and rejects unknown categories', function () {
    $company = Company::factory()->create(['name' => 'Padaria Central']);

    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('root-admin/company-show')->where('tab', 'details')->where('company.name', 'Padaria Central'));

    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=fiscal")->assertInertia(fn ($page) => $page->where('tab', 'fiscal'));
    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=inexistente")->assertSessionHasErrors('tab');
});

test('the company detail lists modules with their state, members and the commercial summary', function () {
    $company = Company::factory()->create();
    $module = PlatformModule::create(['identifier' => 'customers', 'name' => 'Clientes', 'description' => 'Base de clientes.', 'permissions' => []]);
    $company->moduleAssignments()->create(['platform_module_id' => $module->id, 'activated_at' => now()]);
    $member = User::factory()->create(['name' => 'Maria Dona']);
    $company->users()->attach($member, ['role' => 'owner', 'is_active' => true]);

    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=modules")->assertInertia(fn ($page) => $page
        ->where('modules.0.active', true)
        ->where('company.active_modules', [$module->id])
        ->where('company.subscription.status', 'active')
        ->where('company.users_count', 1)
        ->where('company.owners_count', 1)
        ->where('members.0.name', 'Maria Dona')
        ->where('members.0.role.value', 'owner'));
});

test('the fiscal category never exposes the tax identity, provider keys or certificate data of the company', function () {
    fiscalReady($company = Company::factory()->create(['name' => 'Gama LTDA']));

    $response = $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=fiscal")->assertOk();
    $fiscal = $response->viewData('page')['props']['fiscal'];

    expect($fiscal)->not->toBeNull()
        ->and($fiscal)->toHaveKeys(['company', 'environment', 'types', 'certificate'])
        ->and($fiscal)->not->toHaveKeys(['cnpj', 'legal_name', 'address', 'nfce_csc', 'provider_credentials']);
    $this->assertStringNotContainsString('chave-empresa-teste', json_encode($fiscal));
});

test('a company without fiscal setup shows no fiscal data', function () {
    $company = Company::factory()->create();

    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=fiscal")->assertInertia(fn ($page) => $page->where('fiscal', null));
});

test('the history category lists the audited actions of the company', function () {
    $company = Company::factory()->create(['name' => 'Oficina Nova']);

    $this->actingAs($this->admin)->patch("/rootadmin/companies/{$company->id}/status", ['status' => 'suspended', 'reason' => 'Inadimplência'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get("/rootadmin/companies/{$company->id}?tab=history")->assertInertia(fn ($page) => $page
        ->where('history.0.event', 'company.suspended')->where('history.0.company', 'Oficina Nova'));
});

test('the company detail is restricted to root administrators', function () {
    $company = Company::factory()->create();

    $this->actingAs(User::factory()->create())->get("/rootadmin/companies/{$company->id}")->assertForbidden();
});
