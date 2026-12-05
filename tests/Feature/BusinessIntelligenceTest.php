<?php

use App\Models\User;
use App\Modules\Commercial\Data\ProvisioningRequest;
use App\Modules\Commercial\Services\CompanyProvisioning;
use App\Modules\Core\Bi\BiPeriod;
use App\Modules\Finance\Models\FinanceTitle;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\ModuleManager\Services\ModuleActivationService;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Models\SaleOrder;
use App\Modules\Tenancy\Models\Company;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PlatformModuleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * VETORFLEX-BI-01 — Business Intelligence modular: cada módulo expõe os próprios indicadores, o painel só organiza
 * os módulos habilitados que o usuário pode ver, com isolamento entre empresas e precisão dos cálculos.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(PlatformModuleSeeder::class);
});

const BI_MODULES = ['customers', 'products', 'inventory', 'purchases', 'sales', 'pos', 'finance', 'payments', 'fiscal'];

/** @return array{0: Company, 1: User} */
function biCompany(array $modules, ?User $owner = null): array
{
    $owner ??= User::factory()->create();
    $company = app(CompanyProvisioning::class)->provision(new ProvisioningRequest(key: (string) Str::uuid(), owner: $owner, actor: $owner, companyName: 'Empresa '.implode('+', $modules), modules: $modules, trialDays: 90, onlyAvailable: false));
    test()->actingAs($owner)->withSession(['active_company_id' => $company->id]);

    return [$company, $owner];
}

test('smoke: every module section renders for a company with all modules', function () {
    biCompany(BI_MODULES);

    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('dashboard')->has('bi.sections', 9));

    foreach (BI_MODULES as $module) {
        $this->get("/bi/{$module}?period=last_30")->assertOk();
    }
});

test('smoke: every module section computes over the demonstration data of every demo company and preset', function () {
    $this->seed(DatabaseSeeder::class);
    $user = User::query()->where('email', 'demo@vetornew.test')->sole();
    $withData = [];

    foreach ($user->companies()->get() as $company) {
        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        foreach (['today', 'last_7', 'this_month', 'last_month', 'this_year'] as $preset) {
            $sections = collect($this->get("/dashboard?period={$preset}")->assertOk()->viewData('page')['props']['bi']['sections']);

            foreach ($sections as $section) {
                $this->get("/bi/{$section['module']}?period={$preset}")->assertOk();
                $withData[$section['module']] = ($withData[$section['module']] ?? false) || $section['has_data'];
            }
        }
    }

    // Todos os nove providers foram calculados sobre dados reais de demonstração, não só sobre estados vazios.
    expect(collect($withData)->filter()->keys()->sort()->values()->all())->toBe(collect(BI_MODULES)->sort()->values()->all());
});

/** Venda confirmada de um item avulso, com o valor e o cliente informados. */
function biSale(string $total, ?Party $customer = null): SaleOrder
{
    test()->post('/sales/orders', saleOrderData($customer, [['description' => 'Serviço', 'quantity' => '1', 'unit_price' => $total]]))->assertSessionHasNoErrors();
    $order = SaleOrder::query()->latest('id')->firstOrFail();
    test()->post("/sales/orders/{$order->id}/confirm")->assertSessionHasNoErrors();

    return $order->refresh();
}

/** @return array<string, mixed> Seção do módulo no painel do usuário autenticado. */
function biSection(string $module, string $query = ''): ?array
{
    $sections = test()->get('/dashboard'.$query)->assertOk()->viewData('page')['props']['bi']['sections'];

    return collect($sections)->firstWhere('module', $module);
}

/** @return mixed Valor de um indicador da seção. */
function biMetric(array $section, string $key, string $field = 'value'): mixed
{
    $metric = collect($section['metrics'])->firstWhere('key', $key);
    expect($metric)->not->toBeNull("indicador {$key} ausente");

    return $metric[$field];
}

test('periods resolve the presets and the previous period of the same length', function (string $preset, array $current, array $previous) {
    $period = BiPeriod::resolve($preset, null, null, 'America/Sao_Paulo', CarbonImmutable::parse('2026-11-15 10:00', 'America/Sao_Paulo'));

    expect([$period->from(), $period->until()])->toBe($current)
        ->and([$period->previousFrom(), $period->previousUntil()])->toBe($previous);
})->with([
    'hoje' => ['today', ['2026-11-15', '2026-11-15'], ['2026-11-14', '2026-11-14']],
    'ontem' => ['yesterday', ['2026-11-14', '2026-11-14'], ['2026-11-13', '2026-11-13']],
    'últimos 7 dias' => ['last_7', ['2026-11-09', '2026-11-15'], ['2026-11-02', '2026-11-08']],
    'últimos 30 dias' => ['last_30', ['2026-10-17', '2026-11-15'], ['2026-09-17', '2026-10-16']],
    'mês atual' => ['this_month', ['2026-11-01', '2026-11-15'], ['2026-10-01', '2026-10-15']],
    'mês anterior' => ['last_month', ['2026-10-01', '2026-10-31'], ['2026-09-01', '2026-09-30']],
    'ano atual' => ['this_year', ['2026-01-01', '2026-11-15'], ['2025-01-01', '2025-11-15']],
    'atalho inválido vira o mês atual' => ['qualquer', ['2026-11-01', '2026-11-15'], ['2026-10-01', '2026-10-15']],
]);

test('custom periods compare with the previous window, group long ranges by month and reject invalid ranges', function () {
    $short = BiPeriod::resolve('custom', '2026-03-31', '2026-04-02', 'UTC');
    expect([$short->previousFrom(), $short->previousUntil(), $short->granularity()])->toBe(['2026-03-28', '2026-03-30', 'day']);

    $long = BiPeriod::resolve('custom', '2026-01-01', '2026-06-30', 'UTC');
    expect($long->granularity())->toBe('month')->and(collect($long->buckets())->pluck('key')->all())->toBe(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06']);

    // Fim de mês: o mês atual em 31/03 compara com fevereiro inteiro, sem transbordar para março.
    $endOfMonth = BiPeriod::resolve('this_month', null, null, 'UTC', CarbonImmutable::parse('2026-03-31 12:00'));
    expect([$endOfMonth->previousFrom(), $endOfMonth->previousUntil()])->toBe(['2026-02-01', '2026-02-28']);

    expect(fn () => BiPeriod::resolve('custom', '2026-05-10', '2026-05-01', 'UTC'))->toThrow(ValidationException::class);
    expect(fn () => BiPeriod::resolve('custom', null, null, 'UTC'))->toThrow(ValidationException::class);
});

test('the dashboard and the module pages follow the enabled modules of each composition', function (array $modules) {
    biCompany($modules);

    $sections = collect($this->get('/dashboard')->assertOk()->viewData('page')['props']['bi']['sections']);
    expect($sections->pluck('module')->sort()->values()->all())->toBe(collect($modules)->sort()->values()->all());

    foreach (BI_MODULES as $module) {
        $this->get("/bi/{$module}")->assertStatus(in_array($module, $modules, true) ? 200 : 403);
    }

    $this->get('/bi/inexistente')->assertNotFound();
})->with([
    'somente Clientes' => [['customers']],
    'Produtos e Estoque' => [['products', 'inventory']],
    'Clientes, Produtos e Vendas' => [['customers', 'products', 'sales']],
    'Produtos, Estoque e Compras' => [['products', 'inventory', 'purchases']],
    'somente Financeiro' => [['finance']],
    'todos os módulos' => [BI_MODULES],
]);

test('a company without records gets empty states instead of zeros', function () {
    biCompany(BI_MODULES);

    $sections = collect($this->get('/dashboard')->viewData('page')['props']['bi']['sections']);

    expect($sections)->toHaveCount(9)
        ->and($sections->every(fn (array $section): bool => $section['has_data'] === false && $section['metrics'] === [] && $section['alerts'] === []))->toBeTrue();
});

test('sales indicators are exact: cancelled orders are excluded and the previous period is compared', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-10 12:00', 'America/Sao_Paulo'));
    [$company] = biCompany(['customers', 'products', 'sales']);
    $ana = saleCustomer($company, ['name' => 'Ana']);
    $bruno = saleCustomer($company, ['name' => 'Bruno']);
    biSale('60.00', $ana);

    $this->travelTo(CarbonImmutable::parse('2026-11-12 12:00', 'America/Sao_Paulo'));
    biSale('100.00', $ana);
    biSale('50.00', $ana);
    biSale('30.00', $bruno);
    $cancelled = biSale('500.00', $bruno);
    $this->post("/sales/orders/{$cancelled->id}/cancel", ['reason' => 'Cliente desistiu'])->assertSessionHasNoErrors();

    $sales = biSection('sales');
    expect(biMetric($sales, 'sold'))->toBe('180.00')
        ->and(biMetric($sales, 'sold', 'previous'))->toBe('60.00')
        ->and(biMetric($sales, 'orders'))->toBe(3)
        ->and(biMetric($sales, 'ticket'))->toBe('60.00')
        ->and(biMetric($sales, 'cancelled'))->toBe(1);
    expect(collect($sales['series'][0]['points'])->firstWhere('key', '2026-11-12')['value'])->toBe('180.00')
        ->and(collect($sales['series'][0]['points'])->firstWhere('key', '2026-11-10')['previous'])->toBe('60.00');

    $customers = biSection('customers');
    expect(biMetric($customers, 'buyers'))->toBe(2)
        ->and(biMetric($customers, 'recurrence'))->toBe('50.0')
        ->and(collect($customers['rankings'])->firstWhere('key', 'top_customers')['rows'][0])->toMatchArray(['label' => 'Ana', 'value' => '150.00', 'href' => "/customers/{$ana->id}"]);

    // Queda de vendas: no mês seguinte, sem vendas até o dia 12, o painel alerta em relação ao período anterior.
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00', 'America/Sao_Paulo'));
    expect(collect(biSection('sales')['alerts'])->pluck('message')->implode(' '))->toContain('abaixo do período anterior');
});

test('finance shows realized, open and overdue amounts separately from sales revenue', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-12 12:00', 'America/Sao_Paulo'));
    [$company] = biCompany(['finance', 'customers', 'products', 'sales']);
    biSale('180.00');
    $account = financeAccount($company, '0.00');
    $this->post('/finance/titles', financeTitleData('receivable', ['amount' => '100.00']))->assertSessionHasNoErrors();
    $title = FinanceTitle::query()->where('company_id', $company->id)->where('amount', '100.00')->latest('id')->firstOrFail();
    $this->post("/finance/titles/{$title->id}/settlements", settlementData($account, '100.00'))->assertSessionHasNoErrors();
    $this->post('/finance/titles', financeTitleData('receivable', ['amount' => '40.00', 'due_date' => '2026-11-01', 'competence_date' => '2026-11-01']))->assertSessionHasNoErrors();

    $finance = biSection('finance');
    expect(biMetric($finance, 'received'))->toBe('100.00')
        ->and(biMetric($finance, 'overdue_receivable'))->toBe('40.00')
        ->and(biMetric($finance, 'default_rate'))->not->toBeNull()
        ->and(collect($finance['alerts'])->pluck('level')->all())->toContain('danger');
    // Os 180,00 vendidos aparecem só em Vendas; o Financeiro só conta o que foi baixado.
    expect(biMetric(biSection('sales'), 'sold'))->toBe('180.00');
});

test('inventory counts entries and exits, excluding transfers between warehouses', function () {
    [$company] = biCompany(['products', 'inventory']);
    stockItem($company, '10');
    stockItem($company, '5', minimum: '8');

    $inventory = biSection('inventory');
    expect(biMetric($inventory, 'entries'))->toBe('15')
        ->and(biMetric($inventory, 'exits'))->toBe('0')
        ->and(biMetric($inventory, 'low_stock'))->toBe(1)
        ->and(biMetric($inventory, 'turnover'))->toBeNull();
});

test('limited users see only the indicators they are allowed to', function () {
    [$company] = biCompany(['customers', 'products', 'sales', 'finance']);
    biSale('80.00', saleCustomer($company));
    $operator = User::factory()->create();
    $operator->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => ['customers.view', 'sales.view']]);
    $this->actingAs($operator)->withSession(['active_company_id' => $company->id]);

    $page = $this->get('/dashboard')->viewData('page')['props'];
    $customers = collect($page['bi']['sections'])->firstWhere('module', 'customers');

    expect(collect($page['bi']['sections'])->pluck('module')->all())->toBe(['customers'])
        ->and(collect($customers['metrics'])->pluck('key')->all())->not->toContain('buyers')
        ->and($customers['notes'])->not->toBeEmpty();
    // Os números do resumo das aplicações também respeitam a permissão de indicadores.
    expect(collect($page['overview']['applications'])->firstWhere('identifier', 'finance')['indicators'])->toBe([])
        ->and(collect($page['overview']['applications'])->firstWhere('identifier', 'customers')['indicators'])->not->toBe([]);

    $this->get('/bi/sales')->assertForbidden();
    $this->get('/bi/finance')->assertForbidden();
    $this->get('/bi/customers')->assertOk();
});

test('companies are isolated, also in the cache', function () {
    [$first] = biCompany(['customers', 'products', 'sales']);
    biSale('100.00');
    expect(biMetric(biSection('sales'), 'sold'))->toBe('100.00');

    biCompany(['customers', 'products', 'sales']);
    biSale('999.00');
    expect(biMetric(biSection('sales'), 'sold'))->toBe('999.00');

    $this->actingAs($first->users()->first())->withSession(['active_company_id' => $first->id]);
    expect(biMetric(biSection('sales'), 'sold'))->toBe('100.00');
});

test('deactivating a module removes its indicators and reactivating restores them', function () {
    [$company, $owner] = biCompany(['customers', 'products', 'sales']);
    biSale('70.00');
    $sales = PlatformModule::query()->where('identifier', 'sales')->sole();

    app(ModuleActivationService::class)->deactivate($company, $sales, $owner);
    expect(biSection('sales'))->toBeNull();
    $this->get('/bi/sales')->assertForbidden();

    app(ModuleActivationService::class)->activate($company, $sales, $owner);
    expect(biMetric(biSection('sales'), 'sold'))->toBe('70.00');
});

test('blocks that read another module disappear with it, even with its records and a warm cache', function () {
    [$company, $owner] = biCompany(['customers', 'products', 'sales']);
    purchasableVariant($company, isService: true);
    biSale('70.00', saleCustomer($company, ['name' => 'Ana']));
    $sales = PlatformModule::query()->where('identifier', 'sales')->sole();

    // Com Vendas: compradores em Clientes e mais vendidos em Produtos (e o cache aquecido).
    expect(biMetric(biSection('customers'), 'buyers'))->toBe(1)
        ->and(collect(biSection('products')['rankings'])->pluck('key')->all())->toContain('top_sold');

    app(ModuleActivationService::class)->deactivate($company, $sales, $owner);

    $customers = biSection('customers');
    expect(collect($customers['metrics'])->pluck('key')->all())->not->toContain('buyers')
        ->and(collect($customers['rankings'])->pluck('key')->all())->not->toContain('top_customers')
        ->and(collect(biSection('products')['rankings'])->pluck('key')->all())->not->toContain('top_sold');
});

test('cached indicators are reused until the refresh and new records then appear', function () {
    biCompany(['customers', 'products', 'sales']);
    biSale('10.00');
    expect(biMetric(biSection('sales'), 'sold'))->toBe('10.00');

    DB::enableQueryLog();
    biSection('sales');
    $cached = count(DB::getQueryLog());
    DB::disableQueryLog();

    biSale('5.00');
    expect(biMetric(biSection('sales'), 'sold'))->toBe('10.00');
    $this->post('/bi/refresh')->assertRedirect();
    expect(biMetric(biSection('sales'), 'sold'))->toBe('15.00')
        ->and($cached)->toBeLessThan(30);
});

test('the module page keeps the custom period and validates it', function () {
    biCompany(['customers']);

    $this->get('/bi/customers?period=custom&from=2026-01-01&until=2026-06-30')->assertOk()
        ->assertInertia(fn ($page) => $page->component('bi/module')->where('period.granularity', 'month')->where('period.from', '2026-01-01'));
    $this->get('/bi/customers?period=custom&from=2026-06-30&until=2026-01-01')->assertSessionHasErrors('until');
    $this->get('/bi/customers?period=custom')->assertSessionHasErrors(['from', 'until']);
});

test('root admin sees the platform subscriptions apart from the subscribers operations', function () {
    $admin = User::factory()->create(['is_root_admin' => true]);
    Company::factory()->create(['commercial_status' => 'trial', 'trial_started_at' => now()->subDays(3), 'trial_ends_at' => now()->addDays(11)]);
    Company::factory()->create(['commercial_status' => 'active', 'trial_started_at' => now()->subDays(40), 'contracted_at' => now()->subDays(20)]);
    Company::factory()->create(['commercial_status' => 'expired', 'trial_started_at' => now()->subDays(40), 'trial_ends_at' => now()->subDays(26)]);

    $this->actingAs($admin)->get('/rootadmin')->assertOk()->assertInertia(fn ($page) => $page
        ->where('commercial.trialing', 1)
        ->where('commercial.contracted', 1)
        ->where('commercial.expired', 1)
        ->where('commercial.conversion_rate', 50)
        ->where('commercial.mrr', null));
});
