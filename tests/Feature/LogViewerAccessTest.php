<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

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

test('blocks unauthenticated visitors from accessing log viewer api', function () {
    $this->getJson('/hubs-hq/logs/api/folders')
        ->assertForbidden();
});

test('blocks non-super-admin users from accessing log viewer api', function () {
    $regularUser = User::factory()->create();

    $this->actingAs($regularUser)
        ->getJson('/hubs-hq/logs/api/folders')
        ->assertForbidden();
});

test('allows super admin to access log viewer api via session cookie regardless of referer', function (?string $referer) {
    $superAdmin = User::factory()->create(['email' => 'admin@hubsafrica.org']);

    auth('web')->login($superAdmin);
    session()->save();
    $sessionId = session()->getId();

    session()->flush();
    session()->setId(null);
    Auth::forgetGuards();

    $request = $this->withCredentials()
        ->withCookie(config('session.cookie'), $sessionId);

    if ($referer !== null) {
        $request->withHeader('Referer', $referer);
    }

    $request->getJson('/hubs-hq/logs/api/folders')
        ->assertOk();
})->with([
    'non-matching referer' => ['https://www.hubafricav2.com/hubs-hq/logs'],
    'missing referer' => [null],
]);
