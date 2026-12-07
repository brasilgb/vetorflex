<?php

/*
| Perfil de acesso, situação do vínculo e redefinição de senha de usuários da empresa, pela própria empresa e pelo
| RootAdmin. Cobre autorização no servidor, proteção do último administrador e isolamento entre tenants.
*/

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Tenancy\Models\Company;
use App\Modules\Tenancy\Models\CompanyMembership;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

/** @return array{0: User, 1: CompanyMembership} */
function memberOf(Company $company, string $role, bool $active = true): array
{
    $user = User::factory()->create();
    $user->companies()->attach($company, ['role' => $role, 'is_active' => $active, 'permissions' => []]);

    return [$user, CompanyMembership::query()->where('company_id', $company->id)->where('user_id', $user->id)->sole()];
}

function membershipState(Company $company, User $user): ?CompanyMembership
{
    return CompanyMembership::query()->where('company_id', $company->id)->where('user_id', $user->id)->first();
}

function rootAdminUser(): User
{
    return User::factory()->create(['is_root_admin' => true]);
}

test('the owner promotes an operator to administrator and back, with history', function () {
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$operator->id}/role", ['role' => 'administrator'])
        ->assertSessionHasNoErrors();

    expect(membershipState($company, $operator)->role->value)->toBe('administrator');
    expect(AuditLog::query()->where('event', 'company.member_role_changed')->sole())
        ->user_id->toBe($owner->id)
        ->context->toMatchArray(['from' => 'operator', 'to' => 'administrator']);

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$operator->id}/role", ['role' => 'operator'])
        ->assertSessionHasNoErrors();

    expect(membershipState($company, $operator)->role->value)->toBe('operator');
});

test('an administrator only assigns operators and never edits another administrator or an owner', function () {
    $company = Company::factory()->create();
    [$administrator] = memberOf($company, 'administrator');
    [$operator] = memberOf($company, 'operator');
    [$otherAdministrator] = memberOf($company, 'administrator');
    [$owner] = memberOf($company, 'owner');

    $this->actingAs($administrator)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$operator->id}/role", ['role' => 'administrator'])
        ->assertSessionHasErrors(['role']);

    $this->actingAs($administrator)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$otherAdministrator->id}/role", ['role' => 'operator'])
        ->assertSessionHasErrors(['member']);

    $this->actingAs($administrator)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$owner->id}/status", ['is_active' => false])
        ->assertSessionHasErrors(['member']);

    expect(membershipState($company, $operator)->role->value)->toBe('operator')
        ->and(membershipState($company, $otherAdministrator)->role->value)->toBe('administrator')
        ->and(membershipState($company, $owner)->is_active)->toBeTrue();
});

test('operators get forbidden on every member administration route', function () {
    $company = Company::factory()->create();
    [$operator] = memberOf($company, 'operator');
    [$colleague] = memberOf($company, 'operator');

    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$colleague->id}/role", ['role' => 'administrator'])->assertForbidden();
    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$colleague->id}/status", ['is_active' => false])->assertForbidden();
    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->post("/company/members/{$colleague->id}/password-reset")->assertForbidden();

    expect(membershipState($company, $colleague)->role->value)->toBe('operator')
        ->and(membershipState($company, $colleague)->is_active)->toBeTrue();
});

test('deactivating a membership keeps the user access to the other companies and reactivation restores it', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    $operator->companies()->attach($other, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$operator->id}/status", ['is_active' => false])
        ->assertSessionHasNoErrors();

    expect(membershipState($company, $operator)->is_active)->toBeFalse()
        ->and(membershipState($other, $operator)->is_active)->toBeTrue();
    expect(AuditLog::query()->where('event', 'company.member_deactivated')->where('company_id', $company->id)->exists())->toBeTrue();

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$operator->id}/status", ['is_active' => true])
        ->assertSessionHasNoErrors();

    expect(membershipState($company, $operator)->is_active)->toBeTrue();
});

test('the last active administrator of a company cannot be deactivated or demoted', function () {
    $company = Company::factory()->create();
    [$lastAdministrator] = memberOf($company, 'administrator');
    memberOf($company, 'owner', active: false);

    $this->actingAs(rootAdminUser())->patch("/rootadmin/companies/{$company->id}/members/{$lastAdministrator->id}/status", ['is_active' => false])
        ->assertSessionHasErrors(['member']);
    $this->actingAs(rootAdminUser())->patch("/rootadmin/companies/{$company->id}/members/{$lastAdministrator->id}/role", ['role' => 'operator'])
        ->assertSessionHasErrors(['member']);

    expect(membershipState($company, $lastAdministrator))->role->value->toBe('administrator')
        ->and(membershipState($company, $lastAdministrator)->is_active)->toBeTrue();
});

test('a membership of another company cannot be changed through this company', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$outsider] = memberOf($other, 'operator');

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$outsider->id}/role", ['role' => 'administrator'])->assertNotFound();
    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch("/company/members/{$outsider->id}/status", ['is_active' => false])->assertNotFound();

    expect(membershipState($other, $outsider)->role->value)->toBe('operator')
        ->and(membershipState($other, $outsider)->is_active)->toBeTrue();
});

test('sending a password reset link notifies the member without changing the password', function () {
    Notification::fake();
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    $hash = $operator->password;

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->post("/company/members/{$operator->id}/password-reset")
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($operator, ResetPassword::class);
    expect($operator->refresh()->password)->toBe($hash);
    expect(AuditLog::query()->where('event', 'company.member_password_reset_sent')->sole()->user_id)->toBe($owner->id);
});

test('a second reset link within the throttle window is refused with a message in portuguese', function () {
    Notification::fake();
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])->post("/company/members/{$operator->id}/password-reset");
    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->post("/company/members/{$operator->id}/password-reset")
        ->assertSessionHasErrors(['member']);

    Notification::assertSentToTimes($operator, ResetPassword::class, 1);
});

test('the platform administrator registers, links and manages members from the company record', function () {
    $company = Company::factory()->create(['name' => 'Padaria Central']);
    $admin = rootAdminUser();

    $this->actingAs($admin)->post("/rootadmin/companies/{$company->id}/members", [
        'name' => 'Maria Nova', 'email' => 'maria@cliente.test', 'role' => 'operator',
        'password' => '12345678', 'password_confirmation' => '12345678',
    ])->assertSessionHasNoErrors();

    $maria = User::query()->where('email', 'maria@cliente.test')->sole();
    expect(membershipState($company, $maria)->role->value)->toBe('operator');

    $existing = User::factory()->create(['name' => 'Conta Existente', 'password' => 'senha-original-1']);
    $hash = $existing->password;
    $this->actingAs($admin)->post("/rootadmin/companies/{$company->id}/members", [
        'name' => 'Outro Nome', 'email' => $existing->email, 'role' => 'administrator',
        'password' => '12345678', 'password_confirmation' => '12345678',
    ])->assertSessionHasNoErrors();

    expect($existing->refresh())->name->toBe('Conta Existente')->password->toBe($hash);
    expect(membershipState($company, $existing)->role->value)->toBe('administrator');

    $this->actingAs($admin)->patch("/rootadmin/companies/{$company->id}/members/{$maria->id}/role", ['role' => 'administrator'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->patch("/rootadmin/companies/{$company->id}/members/{$maria->id}/status", ['is_active' => false])->assertSessionHasNoErrors();

    expect(membershipState($company, $maria))->role->value->toBe('administrator')->is_active->toBeFalse();
    expect(AuditLog::query()->where('user_id', $admin->id)->where('company_id', $company->id)->pluck('event')->all())
        ->toContain('company.member_role_changed', 'company.member_deactivated');
});

test('the platform administrator never changes an owner and never assigns the owner role', function () {
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    $admin = rootAdminUser();

    $this->actingAs($admin)->patch("/rootadmin/companies/{$company->id}/members/{$owner->id}/status", ['is_active' => false])
        ->assertSessionHasErrors(['member']);
    $this->actingAs($admin)->patch("/rootadmin/companies/{$company->id}/members/{$operator->id}/role", ['role' => 'owner'])
        ->assertSessionHasErrors(['role']);

    expect(membershipState($company, $owner)->is_active)->toBeTrue()
        ->and(membershipState($company, $operator)->role->value)->toBe('operator');
});

test('the platform routes refuse users who are not platform administrators', function () {
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');

    $this->actingAs($owner)->post("/rootadmin/companies/{$company->id}/members", [
        'name' => 'X', 'email' => 'x@cliente.test', 'role' => 'operator', 'password' => '12345678', 'password_confirmation' => '12345678',
    ])->assertForbidden();
    $this->actingAs($owner)->patch("/rootadmin/companies/{$company->id}/members/{$operator->id}/status", ['is_active' => false])->assertForbidden();

    expect(membershipState($company, $operator)->is_active)->toBeTrue();
});

test('the members page tells whether the user can manage the team, by role', function (string $role, bool $canManage) {
    $company = Company::factory()->create();
    [$user] = memberOf($company, $role);

    $this->actingAs($user)->withSession(['active_company_id' => $company->id])
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('tenant.canManageTeam', $canManage));
})->with([
    'owner' => ['owner', true],
    'administrator' => ['administrator', true],
    'operator' => ['operator', false],
]);

test('a user without any company has no team management and still reaches My account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/conta/dados')->assertOk();
    $this->actingAs($user)->get('/company/members')->assertForbidden();
});

test('removing a user deletes only the current company membership and records the action', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    $operator->companies()->attach($other, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->delete("/company/members/{$operator->id}")
        ->assertSessionHasNoErrors();

    expect(membershipState($company, $operator))->toBeNull()
        ->and(membershipState($other, $operator)->is_active)->toBeTrue()
        ->and($operator->fresh())->not->toBeNull();
    expect(AuditLog::query()->where('event', 'company.member_removed')->sole())
        ->user_id->toBe($owner->id)
        ->company_id->toBe($company->id)
        ->auditable_id->toBe($operator->id);
});

test('removal protects owners and root admins even on a direct request', function () {
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$otherOwner] = memberOf($company, 'owner');
    [$rootAdmin] = memberOf($company, 'operator');
    $rootAdmin->update(['is_root_admin' => true]);

    foreach ([$owner, $otherOwner, $rootAdmin] as $protected) {
        $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
            ->delete("/company/members/{$protected->id}")
            ->assertSessionHasErrors(['member']);

        expect(membershipState($company, $protected))->not->toBeNull();
    }
});

test('removal rejects users from another tenant and operators acting on colleagues', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    [$outsider] = memberOf($other, 'operator');

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->delete("/company/members/{$outsider->id}")->assertNotFound();

    $this->actingAs($operator)->withSession(['active_company_id' => $company->id])
        ->delete("/company/members/{$owner->id}")->assertForbidden();

    expect(membershipState($other, $outsider))->not->toBeNull()
        ->and(membershipState($company, $owner))->not->toBeNull();
});

test('the initial owner can edit their own data and return to the users table', function () {
    $company = Company::factory()->create();
    [$owner] = memberOf($company, 'owner');
    [$operator] = memberOf($company, 'operator');
    $operatorName = $operator->name;

    $this->actingAs($owner)->withSession(['active_company_id' => $company->id])
        ->patch('/company/members/my-profile', [
            'name' => 'Proprietário atualizado',
            'email' => 'proprietario-atualizado@example.test',
            'member' => $operator->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('company.members.index'));

    expect($owner->refresh())->name->toBe('Proprietário atualizado')
        ->email->toBe('proprietario-atualizado@example.test');
    expect($operator->refresh()->name)->toBe($operatorName);
});
