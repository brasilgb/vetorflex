<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('signed-in users receive the support contact; guests do not', function () {
    config(['commercial.contact.email' => 'suporte@abrasilsistemas.com.br']);
    $this->withoutVite();

    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('support.email', null));

    $this->actingAs(User::factory()->create())->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page->where('support.email', 'suporte@abrasilsistemas.com.br'));
});
