<?php

use App\Enums\CoachingSessionStatus;
use App\Enums\CoachingSessionType;
use App\Enums\Gender;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Pages\ListCoachingSessions;
use App\Models\Coach;
use App\Models\CoachingSession;
use App\Models\CoachingSessionAttendee;
use App\Models\Entrepreneur;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('entrepreneur coaching sessions table resolves attendance through project_id without SQL errors', function () {
    $owner = User::factory()->create();
    $sae = Sae::create([
        'owner_id' => $owner->id,
        'name' => 'SAE Coaching Test',
        'slug' => 'sae-coaching-test-'.uniqid(),
    ]);

    $coachUser = User::factory()->create(['name' => 'Coach Aminata']);
    $coach = Coach::create([
        'sae_id' => $sae->id,
        'user_id' => $coachUser->id,
        'name' => 'Coach Aminata',
        'email' => $coachUser->email,
    ]);

    $entrepreneurUser = User::factory()->create();
    $entrepreneurUser->saes()->attach($sae->id, [
        'role' => 'ENTREPRENEUR',
        'status' => 'ACTIVE',
    ]);

    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'user_id' => $entrepreneurUser->id,
        'first_name' => 'Koffi',
        'last_name' => 'Mensah',
        'email' => $entrepreneurUser->email,
        'phone' => '+22890001122',
        'gender' => Gender::M,
        'birth_date' => '1993-03-10',
        'country' => 'Togo',
        'territory' => 'Lomé',
        'education_level' => 'Master',
        'profession' => 'Fondateur',
        'professional_status' => 'Indépendant',
    ]);

    $project = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $entrepreneur->id,
        'name' => 'EcoFarm',
        'sector' => 'AgriTech',
        'territory' => 'Lomé',
        'team_size' => 3,
    ]);

    $collectiveSession = CoachingSession::create([
        'sae_id' => $sae->id,
        'coach_id' => $coach->id,
        'type' => CoachingSessionType::COLLECTIF,
        'date' => now()->addDay(),
        'duration' => 90,
        'theme' => 'Atelier Business Model',
        'status' => CoachingSessionStatus::PLANIFIEE,
    ]);

    CoachingSessionAttendee::create([
        'coaching_session_id' => $collectiveSession->id,
        'project_id' => $project->id,
        'attended' => true,
    ]);

    $this->actingAs($entrepreneurUser);
    Filament::setCurrentPanel(Filament::getPanel('entrepreneur'));
    Filament::setTenant($sae);

    Livewire::test(ListCoachingSessions::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$collectiveSession])
        ->assertSee('Atelier Business Model')
        ->assertSee('Présent');
});
