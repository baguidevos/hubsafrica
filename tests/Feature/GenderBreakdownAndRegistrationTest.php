<?php

use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\Gender;
use App\Enums\ProgramStatus;
use App\Enums\ProjectStatus;
use App\Filament\Sae\Pages\AnalyticsPage;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Entrepreneur;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use App\Services\SaeGenderBreakdownService;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('gender breakdown service normalizes labels and extracts gender from answers', function () {
    expect(SaeGenderBreakdownService::normalizeGender('Femme'))->toBe(Gender::F)
        ->and(SaeGenderBreakdownService::normalizeGender('Féminin'))->toBe(Gender::F)
        ->and(SaeGenderBreakdownService::normalizeGender('Homme'))->toBe(Gender::M)
        ->and(SaeGenderBreakdownService::normalizeGender('Masculin'))->toBe(Gender::M)
        ->and(SaeGenderBreakdownService::normalizeGender('Autre'))->toBe(Gender::AUTRE)
        ->and(SaeGenderBreakdownService::normalizeGender(''))->toBeNull()
        ->and(SaeGenderBreakdownService::extractGenderFromAnswers(['sexe' => 'Femme']))->toBe(Gender::F)
        ->and(SaeGenderBreakdownService::extractGenderFromAnswers(['genre' => 'M']))->toBe(Gender::M)
        ->and(SaeGenderBreakdownService::extractGenderFromAnswers(['sector' => 'Tech']))->toBeNull();
});

test('sae gender breakdown prioritizes entrepreneur gender, falls back to application answers, and includes accounts without project', function () {
    $sae = Sae::create([
        'name' => 'SAE Genre Test',
        'slug' => 'sae-genre-test',
    ]);

    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => 'Programme AgriPulse',
        'status' => ProgramStatus::ACTIF,
        'capacity' => 50,
    ]);

    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Cohorte 1',
        'status' => CohortStatus::OUVERTE,
        'capacity' => 50,
    ]);

    // 1. Account gender = F (takes precedence over application answer M)
    $ent1 = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Awa',
        'last_name' => 'Diallo',
        'email' => 'awa.genre@example.com',
        'gender' => Gender::F,
        'status' => 'ACTIVE',
    ]);
    Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $ent1->id,
        'name' => 'AgriFemmes',
        'status' => ProjectStatus::ACTIF,
    ]);
    Application::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'cohort_id' => $cohort->id,
        'entrepreneur_id' => $ent1->id,
        'status' => ApplicationStatus::SOUMISE,
        'answers' => ['sexe' => 'Homme'],
    ]);

    // 2. Account gender = null, fallback to application answer = Femme
    $ent2 = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Mariam',
        'last_name' => 'Koné',
        'email' => 'mariam.genre@example.com',
        'gender' => null,
        'status' => 'ACTIVE',
    ]);
    Application::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'cohort_id' => $cohort->id,
        'entrepreneur_id' => $ent2->id,
        'status' => ApplicationStatus::SOUMISE,
        'answers' => ['sexe' => 'Femme'],
    ]);

    // 3. Account without project and without application, gender = M
    Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Koffi',
        'last_name' => 'Mensah',
        'email' => 'koffi.genre@example.com',
        'gender' => Gender::M,
        'status' => 'CANDIDAT',
    ]);

    // 4. Account without project, without application, without gender
    Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Inconnu',
        'last_name' => 'Genre',
        'email' => 'inconnu.genre@example.com',
        'gender' => null,
        'status' => 'CANDIDAT',
    ]);

    $service = app(SaeGenderBreakdownService::class);
    $breakdown = $service->buildForSae($sae);

    expect($breakdown['summary']['total_accounts'])->toBe(4)
        ->and($breakdown['summary']['total_applications'])->toBe(2);

    $global = collect($breakdown['global_by_gender'])->keyBy('gender');

    expect($global->get('Féminin'))->toMatchArray([
        'total_accounts' => 2,
        'with_application' => 2,
        'with_project' => 1,
        'without_project' => 1,
    ])
        ->and($global->get('Masculin'))->toMatchArray([
            'total_accounts' => 1,
            'with_application' => 0,
            'with_project' => 0,
            'without_project' => 1,
        ])
        ->and($global->get(SaeGenderBreakdownService::UNKNOWN_LABEL))->toMatchArray([
            'total_accounts' => 1,
            'with_application' => 0,
            'with_project' => 0,
            'without_project' => 1,
        ]);

    expect($breakdown['by_call_and_gender'][0]['genders'][0])->toMatchArray([
        'gender' => 'Féminin',
        'count' => 2,
        'percentage' => 100.0,
    ]);

    $response = $service->streamCsv($sae, $breakdown);
    ob_start();
    $response->sendContent();
    $csvContent = (string) ob_get_clean();

    expect($csvContent)
        ->toContain('RÉPARTITION PAR GENRE')
        ->toContain('Féminin')
        ->toContain('Masculin')
        ->toContain('Programme AgriPulse — Cohorte 1');
});

test('cohort registration persists normalized gender on entrepreneur account', function () {
    $sae = Sae::create([
        'name' => 'SAE Genre Register',
        'slug' => 'sae-genre-register',
    ]);

    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => 'Programme Tech',
        'status' => ProgramStatus::ACTIF,
        'capacity' => 20,
    ]);

    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Cohorte Tech 2026',
        'status' => CohortStatus::OUVERTE,
        'capacity' => 20,
    ]);

    $this->post(route('public.cohort.register', $cohort->slug), [
        'first_name' => 'Fatou',
        'last_name' => 'Sarr',
        'email' => 'fatou.genre@example.com',
        'phone' => '+221 77 111 22 33',
        'country' => 'Sénégal',
        'gender' => 'F',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect();

    $entrepreneur = Entrepreneur::withoutGlobalScopes()->where('email', 'fatou.genre@example.com')->first();
    expect($entrepreneur)->not->toBeNull()
        ->and($entrepreneur->gender)->toBe(Gender::F);
});

test('sae analytics page displays gender breakdown and exports csv', function () {
    $sae = Sae::create([
        'name' => 'SAE Analytics Gender',
        'slug' => 'sae-analytics-gender',
    ]);

    $user = User::factory()->create();
    $user->saes()->attach($sae->id, ['role' => 'admin']);

    Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Aissatou',
        'last_name' => 'Ndiaye',
        'email' => 'aissatou.analytics@example.com',
        'gender' => Gender::F,
        'status' => 'ACTIVE',
    ]);

    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($sae);

    Livewire::test(AnalyticsPage::class)
        ->assertSee('Répartition par genre')
        ->assertSee('Féminin')
        ->call('exportGenderBreakdownCsv')
        ->assertFileDownloaded();
});
