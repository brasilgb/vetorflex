<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

/*
| "Minha conta": área independente, disponível a qualquer usuário autenticado, qualquer que seja a combinação de módulos
| contratados. Os nomes de rota são mantidos; as URLs antigas redirecionam para a nova área.
*/
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/conta/dados');
    Route::redirect('settings/profile', '/conta/dados');
    Route::redirect('settings/security', '/conta/senha');
    Route::redirect('settings/appearance', '/conta/aparencia');

    Route::redirect('conta', '/conta/dados')->name('account');

    Route::get('conta/dados', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('conta/dados', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('conta/dados', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('conta/senha', [SecurityController::class, 'edit'])->name('security.edit');
    Route::put('conta/senha', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('conta/aparencia', 'settings/appearance')->name('appearance.edit');
});
