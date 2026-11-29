<?php

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Products\Enums\ProductPermission;
use App\Modules\Purchases\Enums\PurchasePermission;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/** @param list<string> $permissions */
function companyMember(Company $company, string $role, array $permissions = []): User
{
    $user = User::factory()->create();
    $user->companies()->attach($company, ['role' => $role, 'is_active' => true, 'permissions' => $permissions]);

    return $user;
}

/** @return list<string> */
function permissionsOf(Company $company, User $user): array
{
    return $user->companies()->whereKey($company->id)->first()->pivot->permissions ?? [];
}

test('owner grants and revokes permissions of enabled modules with history', function () {
    $company = Company::factory()->create();
    $owner = actingAsPurchasesMember($company);
    $operator = companyMember($company, 'operator', ['purchases.view', 'legacy.permission']);

    $this->put("/company/members/{$operator->id}/permissions", ['permissions' => ['purchases.create', 'products.view']])->assertSessionHasNoErrors();

    expect(permissionsOf($company, $operator))->toBe(['legacy.permission', 'products.view', 'purchases.create']);
    expect(AuditLog::query()->where('event', 'company.permissions_changed')->sole())
        ->user_id->toBe($owner->id)
        ->context->toMatchArray(['granted' => ['products.view', 'purchases.create'], 'revoked' => ['purchases.view']]);

    $this->get('/company/members')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('company/members')->has('history', 1)->has('modules', 2));
});

test('administrators cannot grant what they do not have nor edit owners and administrators', function () {
    $company = Company::factory()->create();
    actingAsPurchasesMember($company);
    $owner = User::query()->firstOrFail();
    $administrator = companyMember($company, 'administrator', ['purchases.view', 'purchases.create']);
    $otherAdministrator = companyMember($company, 'administrator');
    $operator = companyMember($company, 'operator', ['purchases.view_cost']);
    $this->actingAs($administrator)->withSession(['active_company_id' => $company->id]);

    $this->put("/company/members/{$operator->id}/permissions", ['permissions' => ['purchases.view_cost']])->assertSessionHasErrors('permissions');
    $this->put("/company/members/{$operator->id}/permissions", ['permissions' => ['purchases.create']])->assertSessionHasNoErrors();
    $this->put("/company/members/{$otherAdministrator->id}/permissions", ['permissions' => ['purchases.view']])->assertSessionHasErrors('permissions');
    $this->put("/company/members/{$owner->id}/permissions", ['permissions' => []])->assertSessionHasErrors('permissions');
    $this->put("/company/members/{$administrator->id}/permissions", ['permissions' => ['purchases.view']])->assertSessionHasErrors('permissions');

    expect(permissionsOf($company, $operator))->toBe(['purchases.create', 'purchases.view_cost']);
    expect(permissionsOf($company, $otherAdministrator))->toBe([]);
});

test('operators cannot manage permissions and other companies are isolated', function () {
    $company = Company::factory()->create();
    actingAsPurchasesMember($company, [PurchasePermission::View, ProductPermission::View]);
    $this->get('/company/members')->assertForbidden();

    $other = Company::factory()->create();
    $outsider = companyMember($other, 'operator');
    actingAsPurchasesMember($company);
    $this->put("/company/members/{$outsider->id}/permissions", ['permissions' => ['purchases.view']])->assertSessionHasErrors('permissions');
    expect(permissionsOf($other, $outsider))->toBe([]);
});

test('root admin flag cannot be changed from the company panel', function () {
    $company = Company::factory()->create();
    actingAsPurchasesMember($company);
    $operator = companyMember($company, 'operator');

    $this->put("/company/members/{$operator->id}/permissions", ['permissions' => ['purchases.view'], 'is_root_admin' => true, 'role' => 'owner'])->assertSessionHasNoErrors();

    expect($operator->fresh()->is_root_admin)->toBeFalse();
    expect($operator->companies()->first()->pivot->role->value)->toBe('operator');
});

test('the owner registers a new user with a numeric 8-character password and no permissions', function () {
    $company = Company::factory()->create();
    $owner = actingAsPurchasesMember($company);

    $this->post('/company/members', [
        'name' => ' Caixa Loja ', 'email' => 'Caixa@Loja.test', 'role' => 'operator',
        'password' => '12345678', 'password_confirmation' => '12345678',
    ])->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'caixa@loja.test')->sole();
    expect($user)->name->toBe('Caixa Loja')->is_root_admin->toBeFalse()->email_verified_at->not->toBeNull();
    expect(Hash::check('12345678', $user->password))->toBeTrue();
    $membership = $user->companies()->whereKey($company->id)->sole()->pivot;
    expect($membership->role->value)->toBe('operator');
    expect($membership->permissions)->toBe([]);
    expect(AuditLog::query()->where('event', 'company.member_added')->sole()->user_id)->toBe($owner->id);

    $this->get('/company/members')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('members', 2)->where('assignable_roles.0.value', 'administrator')->where('assignable_roles.1.value', 'operator'));
});

test('an existing account is linked without changing its name or password', function () {
    $company = Company::factory()->create();
    actingAsPurchasesMember($company);
    $existing = companyMember(Company::factory()->create(), 'owner');
    $hash = $existing->password;

    $this->post('/company/members', ['name' => 'Outro Nome', 'email' => strtoupper($existing->email), 'role' => 'administrator'])->assertSessionHasNoErrors();

    $existing->refresh();
    expect($existing->password)->toBe($hash)->and($existing->name)->not->toBe('Outro Nome');
    expect($existing->companies()->whereKey($company->id)->sole()->pivot->role->value)->toBe('administrator');
    expect($existing->companies()->count())->toBe(2);
});

test('member registration validates password, duplicates and the actor role', function () {
    $company = Company::factory()->create();
    actingAsPurchasesMember($company);
    $operator = companyMember($company, 'operator');
    $administrator = companyMember($company, 'administrator');
    $new = ['name' => 'Novo', 'email' => 'novo@loja.test', 'password' => '12345678', 'password_confirmation' => '12345678'];

    $this->post('/company/members', [...$new, 'role' => 'operator', 'password' => '', 'password_confirmation' => ''])->assertSessionHasErrors('password');
    $this->post('/company/members', [...$new, 'role' => 'operator', 'password' => '1234567', 'password_confirmation' => '1234567'])->assertSessionHasErrors('password');
    $this->post('/company/members', [...$new, 'role' => 'owner'])->assertSessionHasErrors('role');
    $this->post('/company/members', [...$new, 'email' => $operator->email, 'role' => 'operator'])->assertSessionHasErrors('email');

    $this->actingAs($administrator)->withSession(['active_company_id' => $company->id]);
    $this->post('/company/members', [...$new, 'role' => 'administrator'])->assertSessionHasErrors('role');
    $this->post('/company/members', [...$new, 'role' => 'operator'])->assertSessionHasNoErrors();

    $this->actingAs($operator)->withSession(['active_company_id' => $company->id]);
    $this->post('/company/members', [...$new, 'email' => 'outro@loja.test', 'role' => 'operator'])->assertForbidden();

    expect(User::query()->where('email', 'outro@loja.test')->exists())->toBeFalse();
    expect(User::query()->where('email', 'novo@loja.test')->sole()->companies()->sole()->pivot->role->value)->toBe('operator');
});
