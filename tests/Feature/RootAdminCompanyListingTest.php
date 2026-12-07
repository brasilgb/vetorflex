<?php

/*
| VETORFLEX-PADRONIZACAO-FINAL: a listagem de empresas filtra, ordena e pagina no banco. A situação comercial efetiva
| em SQL precisa coincidir com TrialService::status() (regra usada pelo restante do sistema), e a paginação não pode
| misturar os filtros com a página.
*/

use App\Models\User;
use App\Modules\Commercial\Enums\CommercialStatus;
use App\Modules\Commercial\Services\TrialService;
use App\Modules\ModuleManager\Models\CompanyModule;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['is_root_admin' => true]);
});

/** Empresas em todas as combinações de situação que a regra distingue. */
function commercialFixtures(): void
{
    Company::factory()->create(['name' => 'Teste Vigente', 'commercial_status' => CommercialStatus::Trial, 'trial_ends_at' => now()->addDays(5)]);
    Company::factory()->create(['name' => 'Teste Sem Fim', 'commercial_status' => CommercialStatus::Trial, 'trial_ends_at' => null]);
    Company::factory()->create(['name' => 'Teste Vencido Ainda Trial', 'commercial_status' => CommercialStatus::Trial, 'trial_ends_at' => now()->subHour()]);
    Company::factory()->create(['name' => 'Encerrado Gravado', 'commercial_status' => CommercialStatus::Expired, 'trial_ends_at' => now()->subDays(20)]);
    Company::factory()->create(['name' => 'Contratada Antiga', 'commercial_status' => CommercialStatus::Active, 'trial_ends_at' => now()->subDays(30), 'contracted_at' => now()->subDays(10)]);
    Company::factory()->create(['name' => 'Contratada Nova', 'commercial_status' => CommercialStatus::Active, 'trial_ends_at' => null]);
    Company::factory()->create(['name' => 'Suspensa Em Teste', 'status' => 'suspended', 'commercial_status' => CommercialStatus::Trial, 'trial_ends_at' => now()->addDays(3)]);
}

test('the SQL commercial status matches the status rule used across the system for every company', function () {
    commercialFixtures();
    $trials = app(TrialService::class);

    foreach (CommercialStatus::cases() as $status) {
        $expected = Company::query()->get()->filter(fn (Company $company) => $trials->status($company) === $status)->pluck('id')->sort()->values()->all();
        $actual = Company::query()->whereEffectiveCommercialStatus($status)->pluck('id')->sort()->values()->all();

        expect($actual)->toBe($expected, "situação {$status->value}");
    }

    // Cada empresa cai em exatamente uma situação efetiva.
    $total = collect(CommercialStatus::cases())->sum(fn (CommercialStatus $status) => Company::query()->whereEffectiveCommercialStatus($status)->count());
    expect($total)->toBe(Company::query()->count());
});

test('the listing counts, filters and pagination agree with each other', function () {
    commercialFixtures();

    $this->actingAs($this->admin)->get('/rootadmin/companies?commercial=expired')->assertOk()->assertInertia(fn ($page) => $page
        ->has('companies.data', 2)
        ->where('companies.total', 2)
        ->where('counts.expired', 2)
        ->where('counts.trial', 3)
        ->where('counts.active', 2)
        ->where('counts.suspended', 1)
        ->where('filters.commercial', 'expired'));

    $this->actingAs($this->admin)->get('/rootadmin/companies?commercial=suspended')->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.name', 'Suspensa Em Teste'));
});

test('search escapes LIKE wildcards and matches name or slug', function () {
    Company::factory()->create(['name' => 'Loja 100% Verde', 'slug' => 'loja-100-verde']);
    Company::factory()->create(['name' => 'Loja Cem Verde', 'slug' => 'loja-cem-verde']);

    $this->actingAs($this->admin)->get('/rootadmin/companies?search=100%25')->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.name', 'Loja 100% Verde'));
    $this->actingAs($this->admin)->get('/rootadmin/companies?search=cem-verde')->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.slug', 'loja-cem-verde'));
    $this->actingAs($this->admin)->get('/rootadmin/companies?search=_')->assertInertia(fn ($page) => $page
        ->has('companies.data', 0));
});

test('module filter returns only companies with the application active', function () {
    $module = PlatformModule::create(['identifier' => 'customers', 'name' => 'Clientes', 'description' => 'Base de clientes.', 'permissions' => []]);
    $with = Company::factory()->create(['name' => 'Com Aplicação']);
    Company::factory()->create(['name' => 'Sem Aplicação']);
    CompanyModule::query()->create(['company_id' => $with->id, 'platform_module_id' => $module->id, 'activated_at' => now()]);

    $this->actingAs($this->admin)->get("/rootadmin/companies?module={$module->id}")->assertInertia(fn ($page) => $page
        ->has('companies.data', 1)->where('companies.data.0.name', 'Com Aplicação'));
});

test('sorting by commercial status uses the effective situation and keeps pagination stable', function () {
    commercialFixtures();

    $response = $this->actingAs($this->admin)->get('/rootadmin/companies?sort=commercial&direction=asc')->assertOk();
    $names = collect($response->viewData('page')['props']['companies']['data'])->pluck('name')->all();
    $situations = collect($response->viewData('page')['props']['companies']['data'])->pluck('subscription.status')->all();

    // Expiradas (efetivas) antes das demais na ordem alfabética dos valores: active, expired, trial.
    expect($situations)->toBe(collect($situations)->sort()->values()->all());
    expect($names)->toHaveCount(7);
});

test('the listing does not run a query per company', function () {
    Company::factory()->count(3)->create();
    DB::enableQueryLog();
    $this->actingAs($this->admin)->get('/rootadmin/companies')->assertOk();
    $few = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();
    Company::factory()->count(30)->create();
    DB::enableQueryLog();

    $this->actingAs($this->admin)->get('/rootadmin/companies')->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($few);
});

test('the listing is restricted to root administrators', function () {
    $this->actingAs(User::factory()->create())->get('/rootadmin/companies')->assertForbidden();
});
