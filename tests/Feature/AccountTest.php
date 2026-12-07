<?php

/*
| "Minha conta": dados pessoais e senha, disponíveis a qualquer usuário autenticado. Cobre o redirecionamento das URLs
| antigas, unicidade do e-mail, a senha atual e a confirmação.
*/

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Support\Facades\Hash;

test('guests are sent to the login page for every account route', function () {
    $this->get('/conta/dados')->assertRedirect('/login');
    $this->get('/conta/senha')->assertRedirect('/login');
});

test('the old settings addresses redirect to My account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/profile')->assertRedirect('/conta/dados');
    $this->actingAs($user)->get('/settings/security')->assertRedirect('/conta/senha');
    $this->actingAs($user)->get('/settings/appearance')->assertRedirect('/conta/aparencia');
});

test('every authenticated user reaches My account, with or without a company', function () {
    $user = User::factory()->create();
    $company = Company::factory()->create();
    $user->companies()->attach($company, ['role' => 'operator', 'is_active' => true, 'permissions' => []]);

    $this->actingAs($user)->get('/conta/dados')->assertOk()->assertInertia(fn ($page) => $page->component('settings/profile'));
    $this->actingAs($user)->get('/conta/senha')->assertOk()->assertInertia(fn ($page) => $page->component('settings/security'));
    $this->actingAs($user)->get('/conta/aparencia')->assertOk();

    $this->actingAs(User::factory()->create())->get('/conta/dados')->assertOk();
});

test('the user edits name and email of the own account', function () {
    $user = User::factory()->create(['name' => 'Nome Antigo', 'email' => 'antigo@cliente.test']);

    $this->actingAs($user)->patch('/conta/dados', ['name' => 'Nome Novo', 'email' => 'novo@cliente.test'])
        ->assertRedirect('/conta/dados')->assertSessionHasNoErrors();

    expect($user->refresh())->name->toBe('Nome Novo')->email->toBe('novo@cliente.test');
});

test('changing the email clears its verification marker, which the fiscal responsibility relies on', function () {
    $user = User::factory()->create(['email' => 'antigo@cliente.test', 'email_verified_at' => now()]);

    $this->actingAs($user)->patch('/conta/dados', ['name' => $user->name, 'email' => 'antigo@cliente.test']);
    expect($user->refresh()->email_verified_at)->not->toBeNull();

    $this->actingAs($user)->patch('/conta/dados', ['name' => $user->name, 'email' => 'novo@cliente.test']);
    expect($user->refresh()->email_verified_at)->toBeNull();
});

test('a duplicated email is refused with a message in portuguese and the account is unchanged', function () {
    User::factory()->create(['email' => 'ja-existe@cliente.test']);
    $user = User::factory()->create(['email' => 'meu@cliente.test']);

    $this->actingAs($user)->patch('/conta/dados', ['name' => 'Eu', 'email' => 'ja-existe@cliente.test'])
        ->assertSessionHasErrors(['email' => 'O e-mail já está em uso.']);

    expect($user->refresh()->email)->toBe('meu@cliente.test');
});

test('the password changes with the correct current password', function () {
    $user = User::factory()->create(['password' => 'senha-atual-123']);

    $this->actingAs($user)->put('/conta/senha', [
        'current_password' => 'senha-atual-123',
        'password' => 'Nova-senha-456',
        'password_confirmation' => 'Nova-senha-456',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('Nova-senha-456', $user->refresh()->password))->toBeTrue();
});

test('a wrong current password is refused with a message in portuguese and the password is kept', function () {
    $user = User::factory()->create(['password' => 'senha-atual-123']);

    $this->actingAs($user)->put('/conta/senha', [
        'current_password' => 'senha-errada',
        'password' => 'Nova-senha-456',
        'password_confirmation' => 'Nova-senha-456',
    ])->assertSessionHasErrors(['current_password' => 'A senha atual está incorreta.']);

    expect(Hash::check('senha-atual-123', $user->refresh()->password))->toBeTrue();
});

test('a password confirmation that does not match is refused', function () {
    $user = User::factory()->create(['password' => 'senha-atual-123']);

    $this->actingAs($user)->put('/conta/senha', [
        'current_password' => 'senha-atual-123',
        'password' => 'Nova-senha-456',
        'password_confirmation' => 'diferente-789',
    ])->assertSessionHasErrors(['password']);
});
