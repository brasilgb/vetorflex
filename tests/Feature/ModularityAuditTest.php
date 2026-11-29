<?php

use App\Models\User;
use App\Modules\Commercial\Data\ProvisioningRequest;
use App\Modules\Commercial\Services\CompanyProvisioning;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\ModuleManager\Services\ModuleActivationService;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Tenancy\Models\Company;
use Database\Seeders\PlatformModuleSeeder;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * OMNICHANNEL-12.1 — auditoria da arquitetura modular: cada composição de aplicações acessa somente o que contratou,
 * menus e URLs dos módulos ausentes ficam bloqueados e nenhuma tela das aplicações habilitadas quebra.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(PlatformModuleSeeder::class);
});

/** Página inicial de cada aplicação oficial. */
const MODULE_HOME = [
    'customers' => '/customers',
    'products' => '/products',
    'inventory' => '/inventory',
    'purchases' => '/purchases',
    'sales' => '/sales',
    'pos' => '/pos',
    'finance' => '/finance',
    'payments' => '/payments',
    'fiscal' => '/fiscal',
];

/** @return array{0: Company, 1: User} */
function modularCompany(array $modules): array
{
    $owner = User::factory()->create();
    $company = app(CompanyProvisioning::class)->provision(new ProvisioningRequest(key: (string) Str::uuid(), owner: $owner, actor: $owner, companyName: 'Empresa '.implode('+', $modules), modules: $modules, trialDays: 14, onlyAvailable: false));
    test()->actingAs($owner)->withSession(['active_company_id' => $company->id]);

    return [$company, $owner];
}

test('the catalog declares only the nine official applications with consistent dependencies', function () {
    $modules = PlatformModule::query()->get();

    expect($modules->pluck('identifier')->sort()->values()->all())->toBe(collect(array_keys(MODULE_HOME))->sort()->values()->all());
    expect($modules->every(fn (PlatformModule $module) => $module->development_status === PlatformModule::IMPLEMENTED))->toBeTrue();
    $modules->each(fn (PlatformModule $module) => expect(array_diff($module->dependencies ?? [], $modules->pluck('identifier')->all()))->toBe([]));
});

test('each composition reaches only its applications, in the menu and by direct URL', function (array $modules) {
    modularCompany($modules);

    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('tenant.modules', fn ($enabled) => collect($enabled)->pluck('identifier')->sort()->values()->all() === collect($modules)->sort()->values()->all())
        ->where('overview.applications', fn ($apps) => collect($apps)->pluck('identifier')->sort()->values()->all() === collect($modules)->sort()->values()->all()));

    foreach (MODULE_HOME as $identifier => $url) {
        $status = $this->get($url)->getStatusCode();

        in_array($identifier, $modules, true)
            ? expect($status)->toBeLessThan(400, "{$identifier} habilitado deveria abrir ({$url} respondeu {$status})")
            : expect($status)->toBe(403, "{$identifier} desabilitado deveria ser bloqueado ({$url} respondeu {$status})");
    }
})->with([
    'somente Clientes' => [['customers']],
    'somente Produtos' => [['products']],
    'Produtos e Estoque' => [['products', 'inventory']],
    'Produtos e Compras' => [['products', 'purchases']],
    'Clientes, Produtos e Vendas' => [['customers', 'products', 'sales']],
    'PDV (composição mínima: sem dependências)' => [['pos']],
    'somente Financeiro' => [['finance']],
    'somente Pagamentos' => [['payments']],
    'somente Documentos Fiscais' => [['fiscal']],
    'todas as aplicações' => [array_keys(MODULE_HOME)],
]);

test('deactivating and reactivating an application blocks access and preserves its data', function () {
    [$company, $owner] = modularCompany(['customers', 'sales']);
    $this->post('/customers', ['type' => 'individual', 'name' => 'Cliente Preservado'])->assertSessionHasNoErrors();
    $module = PlatformModule::query()->where('identifier', 'customers')->sole();
    $activation = app(ModuleActivationService::class);

    $activation->deactivate($company, $module, $owner);
    $this->get('/customers')->assertForbidden();
    $this->get('/sales')->assertOk();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('tenant.modules', fn ($enabled) => collect($enabled)->pluck('identifier')->all() === ['sales']));
    expect(Party::query()->where('company_id', $company->id)->where('name', 'Cliente Preservado')->exists())->toBeTrue();

    $activation->activate($company, $module, $owner);
    $this->get('/customers')->assertOk()->assertInertia(fn ($page) => $page->where('customers.data.0.name', 'Cliente Preservado'));
    expect(PartyRole::query()->where('company_id', $company->id)->where('role', PartyRole::CUSTOMER)->count())->toBe(1);
});

test('every page of every application opens without server errors when all applications are enabled', function () {
    modularCompany(array_keys(MODULE_HOME));
    $prefixes = array_map(fn (string $url) => ltrim($url, '/'), array_values(MODULE_HOME));
    $failures = [];
    $visited = 0;

    foreach (Route::getRoutes() as $route) {
        /** @var RoutingRoute $route */
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! Str::startsWith($uri, [...$prefixes, 'company/', 'settings/', 'dashboard', 'assinatura'])) {
            continue;
        }

        $response = $this->get('/'.$uri);
        $visited++;

        if ($response->getStatusCode() >= 500) {
            $failures[] = "{$uri}: {$response->getStatusCode()} ".Str::limit((string) $response->exception?->getMessage(), 160);
        }
    }

    expect($visited)->toBeGreaterThan(60);
    expect($failures)->toBe([]);
});

test('pages of an application the company does not have are blocked for every route of that module', function () {
    modularCompany(['customers']);
    $blocked = [];

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! Str::startsWith($uri, ['products', 'inventory', 'purchases', 'sales', 'pos', 'finance', 'payments', 'fiscal'])) {
            continue;
        }

        $status = $this->get('/'.$uri)->getStatusCode();

        if ($status !== 403) {
            $blocked[] = "{$uri}: {$status}";
        }
    }

    expect($blocked)->toBe([]);
});

test('every RootAdmin and public page opens without server errors', function () {
    modularCompany(['customers']);
    $this->actingAs(User::factory()->create(['is_root_admin' => true]));
    $failures = [];

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! (Str::startsWith($uri, 'rootadmin') || in_array($uri, ['/', 'termos', 'privacidade', 'robots.txt', 'sitemap.xml', 'cadastro'], true))) {
            continue;
        }

        $status = $this->get('/'.ltrim($uri, '/'))->getStatusCode();

        if ($status >= 400) {
            $failures[] = "{$uri}: {$status}";
        }
    }

    expect($failures)->toBe([]);
});
