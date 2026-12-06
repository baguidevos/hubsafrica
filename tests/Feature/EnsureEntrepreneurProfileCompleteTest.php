<?php

use App\Enums\Gender;
use App\Models\Entrepreneur;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createPortalEntrepreneurContext(bool $completeProfile = false, bool $withProject = true): array
{
    $owner = User::factory()->create();
    $sae = Sae::create([
        'owner_id' => $owner->id,
        'name' => 'Incubateur Middleware',
        'slug' => 'incubateur-middleware-'.uniqid(),
    ]);

    $entrepreneurUser = User::factory()->create();
    $entrepreneurUser->saes()->attach($sae->id, [
        'role' => 'ENTREPRENEUR',
        'status' => 'ACTIVE',
    ]);

    $profileAttributes = [
        'sae_id' => $sae->id,
        'user_id' => $entrepreneurUser->id,
        'first_name' => 'Awa',
        'last_name' => 'Diallo',
        'email' => $entrepreneurUser->email,
    ];

    if ($completeProfile) {
        $profileAttributes = array_merge($profileAttributes, [
            'phone' => '+221770001122',
            'gender' => Gender::F,
            'birth_date' => '1994-06-15',
            'country' => 'Sénégal',
            'territory' => 'Dakar',
            'education_level' => 'Master',
            'profession' => 'Ingénieure',
            'professional_status' => 'Indépendant',
        ]);
    }

    $entrepreneur = Entrepreneur::create($profileAttributes);

    if ($withProject) {
        Project::create([
            'sae_id' => $sae->id,
            'entrepreneur_id' => $entrepreneur->id,
            'name' => 'AgriTech Hub',
            'sector' => 'AgriTech',
            'territory' => 'Dakar',
            'team_size' => 3,
        ]);
    }

    return [$sae, $entrepreneurUser, $entrepreneur];
}

test('redirects entrepreneur with incomplete profile to profile page when accessing other portal menus', function () {
    [$sae, $entrepreneurUser] = createPortalEntrepreneurContext(completeProfile: false, withProject: true);

    $profileUrl = route('filament.entrepreneur.pages.profile-page', ['tenant' => $sae]);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}")
        ->assertRedirect($profileUrl);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}/deliverable-submissions")
        ->assertRedirect($profileUrl);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}/guide-page")
        ->assertRedirect($profileUrl);

    $this->actingAs($entrepreneurUser)
        ->get($profileUrl)
        ->assertOk();
});

test('does not cause redirect loop when entrepreneur has neither complete profile nor project', function () {
    [$sae, $entrepreneurUser] = createPortalEntrepreneurContext(completeProfile: false, withProject: false);

    $profileUrl = route('filament.entrepreneur.pages.profile-page', ['tenant' => $sae]);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}")
        ->assertRedirect($profileUrl);

    $this->actingAs($entrepreneurUser)
        ->get($profileUrl)
        ->assertOk();
});

test('unlocks all portal menus immediately once entrepreneur profile is completed', function () {
    [$sae, $entrepreneurUser, $entrepreneur] = createPortalEntrepreneurContext(completeProfile: false, withProject: true);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}")
        ->assertRedirect(route('filament.entrepreneur.pages.profile-page', ['tenant' => $sae]));

    $entrepreneur->update([
        'phone' => '+221770001122',
        'gender' => Gender::F,
        'birth_date' => '1994-06-15',
        'country' => 'Sénégal',
        'territory' => 'Dakar',
        'education_level' => 'Master',
        'profession' => 'Ingénieure',
        'professional_status' => 'Indépendant',
    ]);

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}")
        ->assertOk();

    $this->actingAs($entrepreneurUser)
        ->get("/portal/{$sae->slug}/guide-page")
        ->assertOk();
});

test('allows super admin to bypass entrepreneur profile completion middleware', function () {
    [$sae] = createPortalEntrepreneurContext(completeProfile: false, withProject: true);

    $superAdmin = User::factory()->create(['email' => 'admin@hubsafrica.org']);

    $this->actingAs($superAdmin)
        ->get("/portal/{$sae->slug}")
        ->assertOk();
});
