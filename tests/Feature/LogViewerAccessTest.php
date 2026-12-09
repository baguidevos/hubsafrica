<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('blocks unauthenticated visitors from accessing log viewer', function () {
    $this->get('/hubs-hq/logs')
        ->assertForbidden();
});

test('blocks non-super-admin users from accessing log viewer', function () {
    $regularUser = User::factory()->create();

    $this->actingAs($regularUser)
        ->get('/hubs-hq/logs')
        ->assertForbidden();
});

test('allows super admin to access log viewer', function () {
    $superAdmin = User::factory()->create(['email' => 'admin@hubsafrica.org']);

    $this->actingAs($superAdmin)
        ->get('/hubs-hq/logs')
        ->assertOk();
});
