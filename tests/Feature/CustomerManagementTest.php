<?php

use App\Models\User;
use App\Modules\Customers\Enums\CustomerPermission;
use App\Modules\ModuleManager\Models\CompanyModule;
use App\Modules\ModuleManager\Models\PlatformModule;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Tenancy\Models\Company;
use Database\Seeders\CustomerDemoSeeder;
use Database\Seeders\PlatformModuleSeeder;
use Illuminate\Http\UploadedFile;

function customerUserFor(Company $company): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->companies()->attach($company, ['role' => 'owner', 'is_active' => true]);
    $module = PlatformModule::create(['identifier' => 'customers', 'name' => 'Clientes', 'description' => 'Base de clientes.', 'permissions' => CustomerPermission::catalog()]);
    CompanyModule::create(['company_id' => $company->id, 'platform_module_id' => $module->id, 'activated_by' => $user->id, 'activated_at' => now()]);

    return $user;
}

test('creates a customer with its commercial role and profile in the active company', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])->post('/customers', [
        'type' => 'individual',
        'name' => 'Maria da Silva',
        'document' => '529.982.247-25',
        'email' => 'maria@example.test',
        'addresses' => [['type' => 'main', 'street' => 'Rua A', 'city' => 'São Paulo', 'state' => 'SP']],
    ])->assertRedirect();

    $party = Party::query()->where('company_id', $company->id)->firstOrFail();
    $this->assertDatabaseHas('party_roles', ['company_id' => $company->id, 'party_id' => $party->id, 'role' => PartyRole::CUSTOMER]);
    $this->assertDatabaseHas('customer_profiles', ['company_id' => $company->id, 'party_id' => $party->id]);
    $this->assertDatabaseHas('party_addresses', ['company_id' => $company->id, 'party_id' => $party->id, 'street' => 'Rua A']);
});

test('does not expose a customer from another company', function () {
    $company = Company::factory()->create();
    $otherCompany = Company::factory()->create();
    $user = customerUserFor($company);
    $customer = Party::create(['company_id' => $otherCompany->id, 'type' => 'individual', 'name' => 'Outro Cliente']);
    $customer->roles()->create(['company_id' => $otherCompany->id, 'role' => PartyRole::CUSTOMER]);

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])
        ->get("/customers/{$customer->id}")
        ->assertNotFound();
});

test('imports valid CSV rows and skips invalid documents without aborting the import', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $csv = "tipo,nome,documento,email\nindividual,Ana Silva,52998224725,ana@example.test\nindividual,Documento inválido,11111111111,invalido@example.test,ignored";

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])
        ->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('clientes.csv', $csv)])
        ->assertRedirect('/customers');

    $this->assertDatabaseHas('parties', ['company_id' => $company->id, 'name' => 'Ana Silva', 'document' => '52998224725']);
    $this->assertDatabaseMissing('parties', ['company_id' => $company->id, 'name' => 'Documento inválido']);
    $this->assertDatabaseHas('customer_imports', ['company_id' => $company->id, 'status' => 'completed']);
});

test('returns 403 when the active company member lacks the requested customer permission', function () {
    $company = Company::factory()->create();
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);
    $module = PlatformModule::create(['identifier' => 'customers', 'name' => 'Clientes', 'description' => 'Base de clientes.', 'permissions' => CustomerPermission::catalog()]);
    CompanyModule::create(['company_id' => $company->id, 'platform_module_id' => $module->id, 'activated_by' => $user->id, 'activated_at' => now()]);

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])
        ->get('/customers')
        ->assertForbidden();
});

test('neutralizes spreadsheet formulas in the customer export and restores them on import', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $customer = Party::create(['company_id' => $company->id, 'type' => 'individual', 'name' => '=HYPERLINK("http://evil.test")', 'phone' => '+5511999990000']);
    $customer->roles()->create(['company_id' => $company->id, 'role' => PartyRole::CUSTOMER]);

    $csv = $this->actingAs($user)->withSession(['active_company_id' => $company->id])->get('/customers/export')->assertOk()->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->toContain("'+5511999990000")->not->toContain(',"=HYPERLINK');

    $this->post('/customers/import', ['file' => UploadedFile::fake()->createWithContent('clientes.csv', "nome,telefone\nAna Silva,'+5511999990000")])->assertRedirect('/customers');

    $this->assertDatabaseHas('parties', ['company_id' => $company->id, 'name' => 'Ana Silva', 'phone' => '+5511999990000']);
});

test('demo seeder creates the known-password account only in local and testing environments', function (string $environment, bool $isCreated) {
    $this->seed(PlatformModuleSeeder::class);
    $this->app->detectEnvironment(fn (): string => $environment);

    (new CustomerDemoSeeder)->run();

    expect(User::query()->where('email', 'demo@vetornew.test')->exists())->toBe($isCreated);
})->with([
    'production' => ['production', false],
    'staging' => ['staging', false],
    'local' => ['local', true],
]);

/** Membro com permissões individuais de Clientes (sem ser proprietário). */
function customerMemberWith(Company $company, array $permissions): User
{
    $owner = customerUserFor($company);
    $member = User::factory()->create(['email_verified_at' => now()]);
    $member->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => $permissions]);

    return $member;
}

function customerOf(Company $company, array $attributes = []): Party
{
    $customer = Party::create(['company_id' => $company->id, 'type' => 'individual', 'name' => 'Cliente Sensível', 'document' => '52998224725', 'birth_date' => '1990-05-10', ...$attributes]);
    $customer->roles()->create(['company_id' => $company->id, 'role' => PartyRole::CUSTOMER]);
    $customer->customerProfile()->create(['company_id' => $company->id, 'credit_limit' => '1500.00']);

    return $customer;
}

test('documents, birth date and credit limit are hidden and protected without the specific permissions', function () {
    $company = Company::factory()->create();
    $member = customerMemberWith($company, ['customers.view', 'customers.update', 'customers.export']);
    $customer = customerOf($company);
    $this->actingAs($member)->withSession(['active_company_id' => $company->id]);

    $this->get("/customers/{$customer->id}")->assertOk()->assertInertia(fn ($page) => $page->component('customers/show')
        ->where('customer.document', null)->where('customer.has_document', true)->where('customer.birth_date', null)
        ->where('customer.profile.credit_limit', null)->where('can.view_sensitive', false)->where('can.manage_credit', false));
    $this->get('/customers')->assertInertia(fn ($page) => $page->where('customers.data.0.document', null));
    $this->get('/customers?search=52998')->assertInertia(fn ($page) => $page->has('customers.data', 0));
    expect($this->get('/customers/export')->streamedContent())->not->toContain('52998224725');

    $this->put("/customers/{$customer->id}", ['type' => 'individual', 'name' => 'Cliente Renomeado', 'document' => '', 'birth_date' => '', 'credit_limit' => '999999'])->assertSessionHasNoErrors();

    expect($customer->refresh())->name->toBe('Cliente Renomeado')->document->toBe('52998224725')->birth_date->format('Y-m-d')->toBe('1990-05-10');
    expect($customer->customerProfile->credit_limit)->toBe('1500.00');
});

test('with the specific permissions the sensitive data is visible and editable', function () {
    $company = Company::factory()->create();
    $member = customerMemberWith($company, ['customers.view', 'customers.update', 'customers.view_sensitive', 'customers.manage_credit']);
    $customer = customerOf($company);
    $this->actingAs($member)->withSession(['active_company_id' => $company->id]);

    $this->get("/customers/{$customer->id}")->assertInertia(fn ($page) => $page->where('customer.document', '529.982.247-25')->where('customer.profile.credit_limit', '1500.00'));
    $this->get('/customers?search=529.982')->assertInertia(fn ($page) => $page->has('customers.data', 1));

    $this->put("/customers/{$customer->id}", ['type' => 'individual', 'name' => 'Cliente Sensível', 'document' => '', 'credit_limit' => '2000'])->assertSessionHasNoErrors();
    expect($customer->refresh()->document)->toBeNull()->and($customer->customerProfile->credit_limit)->toBe('2000.00');
});

test('editing keeps address and contact identifiers, accepts every address type and confirms with a toast', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $customer = customerOf($company);
    $kept = $customer->addresses()->create(['company_id' => $company->id, 'type' => 'main', 'street' => 'Rua Antiga', 'city' => 'Campinas', 'state' => 'SP']);
    $removed = $customer->addresses()->create(['company_id' => $company->id, 'type' => 'billing', 'street' => 'Rua Removida']);
    $contact = $customer->contacts()->create(['company_id' => $company->id, 'name' => 'Paula']);
    $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

    $this->put("/customers/{$customer->id}", [
        'type' => 'individual', 'name' => 'Cliente Sensível',
        'addresses' => [
            ['id' => $kept->id, 'type' => 'commercial', 'street' => 'Rua Nova', 'city' => 'Campinas', 'state' => 'SP'],
            ['type' => 'delivery', 'street' => 'Rua da Entrega', 'state' => 'MG'],
        ],
        'contacts' => [['id' => $contact->id, 'name' => 'Paula Souza', 'position' => 'Compras']],
    ])->assertRedirect("/customers/{$customer->id}")->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Cliente atualizado com sucesso.');

    expect($kept->refresh())->street->toBe('Rua Nova')->type->value->toBe('commercial');
    $this->assertDatabaseMissing('party_addresses', ['id' => $removed->id]);
    $this->assertDatabaseHas('party_addresses', ['party_id' => $customer->id, 'type' => 'delivery', 'street' => 'Rua da Entrega']);
    expect($contact->refresh())->name->toBe('Paula Souza')->position->toBe('Compras');

    $this->put("/customers/{$customer->id}", ['type' => 'individual', 'name' => 'X', 'addresses' => [['type' => 'shipping']]])->assertSessionHasErrors('addresses.0.type');
    $this->get("/customers/{$customer->id}")->assertInertia(fn ($page) => $page->has('addressTypes', 5)->where('customer.addresses.0.type', 'commercial'));
    $this->assertDatabaseHas('audit_logs', ['company_id' => $company->id, 'event' => 'customer.updated']);
});

test('a supplier with the same document becomes a customer instead of being rejected', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $supplier = Party::create(['company_id' => $company->id, 'type' => 'company', 'name' => 'Distribuidora Sul', 'document' => '11222333000181']);
    $supplier->roles()->create(['company_id' => $company->id, 'role' => PartyRole::SUPPLIER]);
    $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

    $this->post('/customers', ['type' => 'company', 'name' => 'Distribuidora Sul', 'document' => '11.222.333/0001-81'])->assertRedirect("/customers/{$supplier->id}");
    $this->assertDatabaseHas('party_roles', ['party_id' => $supplier->id, 'role' => PartyRole::CUSTOMER]);
    expect(Party::query()->where('company_id', $company->id)->count())->toBe(1);

    $this->post('/customers', ['type' => 'company', 'name' => 'Duplicado', 'document' => '11222333000181'])->assertSessionHasErrors('document');
});

test('customers is cataloged as an implemented module', function () {
    $this->seed(PlatformModuleSeeder::class);

    expect(PlatformModule::query()->where('identifier', 'customers')->sole())->development_status->toBe(PlatformModule::IMPLEMENTED)->version->toBe('1.0.0')->dependencies->toBe([]);
});

test('the full create page is available to who can create customers', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])->get('/customers/create')
        ->assertOk()->assertInertia(fn ($page) => $page->component('customers/create')->has('addressTypes')->where('can.create', true));
});

test('creates a complete customer with internal code, contacts and unique code per company', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $session = $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

    $session->post('/customers', [
        'type' => 'company', 'name' => 'Mercado Bom Preço LTDA', 'trade_name' => 'Bom Preço', 'document' => '11.222.333/0001-81',
        'internal_code' => 'C-001', 'mobile' => '(11) 98888-7777', 'whatsapp' => '(11) 98888-7777', 'state_registration' => 'ISENTO',
        'payment_terms' => '30 dias', 'classification' => 'Atacado',
        'addresses' => [['type' => 'main', 'postal_code' => '01310-100', 'street' => 'Avenida Paulista', 'number' => '1000', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP']],
        'contacts' => [['name' => 'Joana', 'position' => 'Compras', 'phone' => '(11) 3333-4444', 'is_primary' => true]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $party = Party::query()->where('company_id', $company->id)->sole();
    expect($party->document)->toBe('11222333000181');
    $this->assertDatabaseHas('customer_profiles', ['party_id' => $party->id, 'internal_code' => 'C-001', 'classification' => 'Atacado']);
    $this->assertDatabaseHas('party_contacts', ['party_id' => $party->id, 'name' => 'Joana', 'position' => 'Compras']);

    $session->post('/customers', ['type' => 'individual', 'name' => 'Outro', 'internal_code' => 'C-001'])->assertSessionHasErrors('internal_code');
    $session->put("/customers/{$party->id}", ['type' => 'company', 'name' => 'Mercado Bom Preço LTDA', 'internal_code' => 'C-001'])->assertSessionHasNoErrors();
    $session->get('/customers?search=C-001')->assertInertia(fn ($page) => $page->has('customers.data', 1));
});

test('warns about possible duplicates by e-mail and phone digits, and by document only with permission', function () {
    $company = Company::factory()->create();
    $user = customerUserFor($company);
    $existing = Party::create(['company_id' => $company->id, 'type' => 'individual', 'name' => 'Ana Souza', 'document' => '52998224725', 'email' => 'ana@example.test', 'mobile' => '(11) 98888-7777']);
    $existing->roles()->create(['company_id' => $company->id, 'role' => PartyRole::CUSTOMER]);
    $session = $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

    $session->getJson('/customers/duplicates?email=ANA@example.test')->assertOk()->assertJsonPath('matches.0.name', 'Ana Souza');
    $session->getJson('/customers/duplicates?phones[]=11988887777')->assertJsonPath('matches.0.id', $existing->id);
    $session->getJson('/customers/duplicates?document=529.982.247-25')->assertJsonCount(1, 'matches');
    $session->getJson("/customers/duplicates?email=ana@example.test&exclude={$existing->id}")->assertJsonCount(0, 'matches');
    $session->getJson('/customers/duplicates?email=outra@example.test')->assertJsonCount(0, 'matches');

    $operator = User::factory()->create();
    $operator->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => [CustomerPermission::View->value]]);
    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->getJson('/customers/duplicates?document=52998224725')->assertJsonCount(0, 'matches');
});
