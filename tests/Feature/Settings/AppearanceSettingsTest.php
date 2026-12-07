<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the appearance settings page, which holds the lite mode switch, renders for signed-in users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('appearance'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Appearance'));
});

test('guests are sent to the login page instead of the appearance settings', function () {
    $this->get(route('appearance'))->assertRedirect(route('login'));
});
