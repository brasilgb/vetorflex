<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

test('the password policy accepts numeric passwords with at least 8 characters, also in production', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);
    $passes = fn (string $password): bool => Validator::make(['password' => $password], ['password' => Password::default()])->passes();

    expect($passes('12345678'))->toBeTrue();
    expect($passes('abcdefgh'))->toBeTrue();
    expect($passes('1234567'))->toBeFalse();
})->with(['production', 'testing']);

test('a user can change the password to a numeric one with 8 characters', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => '12345678',
        'password_confirmation' => '12345678',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('12345678', $user->refresh()->password))->toBeTrue();
});
