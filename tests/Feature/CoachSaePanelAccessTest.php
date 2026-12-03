<?php

use App\Enums\CoachStatus;
use App\Enums\CohortStatus;
use App\Enums\EntrepreneurStatus;
use App\Enums\ProgramStatus;
use App\Enums\ProjectStatus;
use App\Filament\Sae\Pages\McpIntegrationPage;
use App\Filament\Sae\Pages\Tenancy\EditSaeProfile;
use App\Filament\Sae\Resources\AuditLogs\AuditLogResource;
use App\Filament\Sae\Resources\Coaches\CoachResource;
use App\Filament\Sae\Resources\Coaches\Pages\EditCoach;
use App\Filament\Sae\Resources\CoachInvitations\CoachInvitationResource;
use App\Filament\Sae\Resources\CoachJoinRequests\CoachJoinRequestResource;
use App\Filament\Sae\Resources\CoachJoinRequests\Pages\KanbanCoachJoinRequests;
use App\Filament\Sae\Resources\Cohorts\CohortResource;
use App\Filament\Sae\Resources\Cohorts\Pages\EditCohort;
use App\Filament\Sae\Resources\Entrepreneurs\EntrepreneurResource;
use App\Filament\Sae\Resources\Entrepreneurs\Pages\EditEntrepreneur;
use App\Filament\Sae\Resources\Programs\Pages\EditProgram;
use App\Filament\Sae\Resources\Programs\ProgramResource;
use App\Filament\Sae\Resources\Programs\RelationManagers\CohortsRelationManager;
use App\Filament\Sae\Resources\Projects\Pages\EditProject;
use App\Filament\Sae\Resources\Projects\ProjectResource;
use App\Filament\Sae\Resources\Projects\RelationManagers\CoachAssignmentsRelationManager;
use App\Models\Coach;
use App\Models\CoachAssignment;
use App\Models\Cohort;
use App\Models\Entrepreneur;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use App\Support\SaeAiFeatures;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

function createCoachAccessFixture(bool $canAccessSaePanel = false, CoachStatus $coachStatus = CoachStatus::ACTIF, string $pivotStatus = 'ACTIVE', string $userStatus = 'ACTIVE'): array
{
    $owner = User::factory()->create();
    $sae = Sae::create([
        'owner_id' => $owner->id,
        'name' => 'SAE Alpha '.uniqid(),
        'slug' => 'sae-alpha-'.uniqid(),
        'ai_features' => SaeAiFeatures::allEnabled(),
    ]);
    $owner->saes()->attach($sae->id, ['role' => 'RESPONSABLE', 'status' => 'ACTIVE']);

    $coachUser = User::factory()->create(['status' => $userStatus]);
    $coachUser->saes()->attach($sae->id, ['role' => 'COACH', 'status' => $pivotStatus]);
    $coach = Coach::create([
        'sae_id' => $sae->id,
        'user_id' => $coachUser->id,
        'name' => 'Coach Encadré',
        'email' => $coachUser->email,
        'status' => $coachStatus,
        'can_access_sae_panel' => $canAccessSaePanel,
    ]);

    return compact('owner', 'sae', 'coachUser', 'coach');
}

test('coach authorization decision checks active status before explicit sae panel permission', function () {
    $activeAuthorized = new Coach(['status' => CoachStatus::ACTIF, 'can_access_sae_panel' => true]);
    $activeEnglishAuthorized = new Coach(['status' => CoachStatus::ACTIVE, 'can_access_sae_panel' => true]);
    $activeUnauthorized = new Coach(['status' => CoachStatus::ACTIF, 'can_access_sae_panel' => false]);
    $inactiveAuthorized = new Coach(['status' => CoachStatus::INACTIF, 'can_access_sae_panel' => true]);
    $suspendedAuthorized = new Coach(['status' => CoachStatus::SUSPENDU, 'can_access_sae_panel' => true]);

    expect($activeAuthorized->isAuthorizedForSaePanel())->toBeTrue()
        ->and($activeEnglishAuthorized->isAuthorizedForSaePanel())->toBeTrue()
        ->and($activeUnauthorized->isAuthorizedForSaePanel())->toBeFalse()
        ->and($inactiveAuthorized->isAuthorizedForSaePanel())->toBeFalse()
        ->and($suspendedAuthorized->isAuthorizedForSaePanel())->toBeFalse();
});

test('coach is denied sae panel access unless both active and explicitly authorized on that exact sae', function () {
    $saePanel = Filament::getPanel('sae');

    // 1. Actif mais non autorisé (défaut = false)
    $unauthorized = createCoachAccessFixture(canAccessSaePanel: false, coachStatus: CoachStatus::ACTIF);
    expect($unauthorized['coachUser']->canAccessPanel($saePanel))->toBeFalse()
        ->and($unauthorized['coachUser']->canAccessSaePanelFor($unauthorized['sae']))->toBeFalse();
    $this->actingAs($unauthorized['coachUser'])->get("/sae/{$unauthorized['sae']->slug}")->assertForbidden();
    $this->actingAs($unauthorized['coachUser'])
        ->get("/coach/{$unauthorized['sae']->slug}")
        ->assertOk()
        ->assertDontSee("/sae/{$unauthorized['sae']->slug}");

    // 2. Autorisé mais statut coach INACTIF
    $inactiveCoach = createCoachAccessFixture(canAccessSaePanel: true, coachStatus: CoachStatus::INACTIF);
    expect($inactiveCoach['coachUser']->canAccessPanel($saePanel))->toBeFalse()
        ->and($inactiveCoach['coachUser']->canAccessSaePanelFor($inactiveCoach['sae']))->toBeFalse();
    $this->actingAs($inactiveCoach['coachUser'])->get("/sae/{$inactiveCoach['sae']->slug}")->assertForbidden();

    // 3. Autorisé mais statut coach SUSPENDU
    $suspendedCoach = createCoachAccessFixture(canAccessSaePanel: true, coachStatus: CoachStatus::SUSPENDU);
    expect($suspendedCoach['coachUser']->canAccessPanel($saePanel))->toBeFalse();
    $this->actingAs($suspendedCoach['coachUser'])->get("/sae/{$suspendedCoach['sae']->slug}")->assertForbidden();

    // 4. Autorisé mais pivot sae_users INACTIVE
    $inactivePivot = createCoachAccessFixture(canAccessSaePanel: true, coachStatus: CoachStatus::ACTIF, pivotStatus: 'INACTIVE');
    expect($inactivePivot['coachUser']->canAccessPanel($saePanel))->toBeFalse();
    $this->actingAs($inactivePivot['coachUser'])->get("/sae/{$inactivePivot['sae']->slug}")->assertForbidden();

    // 5. Autorisé mais compte utilisateur INACTIVE
    $inactiveAccount = createCoachAccessFixture(canAccessSaePanel: true, coachStatus: CoachStatus::ACTIF, pivotStatus: 'ACTIVE', userStatus: 'INACTIVE');
    expect($inactiveAccount['coachUser']->canAccessPanel($saePanel))->toBeFalse();
    $this->actingAs($inactiveAccount['coachUser'])->get("/sae/{$inactiveAccount['sae']->slug}")->assertForbidden();
});

test('active and authorized coach can access only their own sae panel, keeps coach as primary portal, and sees switch links', function () {
    $fixture = createCoachAccessFixture(canAccessSaePanel: true, coachStatus: CoachStatus::ACTIF);
    $coachUser = $fixture['coachUser'];
    $saeA = $fixture['sae'];

    // Deuxième SAE où le même utilisateur est rattaché comme COACH dans le pivot mais sans profil coach autorisé sur cette SAE
    $otherOwner = User::factory()->create();
    $saeB = Sae::create([
        'owner_id' => $otherOwner->id,
        'name' => 'SAE Beta '.uniqid(),
        'slug' => 'sae-beta-'.uniqid(),
    ]);
    $coachUser->saes()->attach($saeB->id, ['role' => 'COACH', 'status' => 'ACTIVE']);

    $saePanel = Filament::getPanel('sae');

    expect($coachUser->canCreateTenants())->toBeFalse()
        ->and($coachUser->canAccessPanel($saePanel))->toBeTrue()
        ->and($coachUser->getTenants($saePanel)->pluck('id')->all())->toBe([$saeA->id])
        ->and($coachUser->resolvePrimaryPortal()['url'])->toBe('/coach');

    // Accès autorisé sur SAE A + bascule vers Espace Coach sans lien profil SAE
    $this->actingAs($coachUser)
        ->get("/sae/{$saeA->slug}")
        ->assertOk()
        ->assertSee('Espace Coach')
        ->assertDontSee('Modifier le profil & types');

    // Sur /coach/{saeA}, lien vers Espace SAE visible
    $this->actingAs($coachUser)
        ->get("/coach/{$saeA->slug}")
        ->assertOk()
        ->assertSee('Espace SAE');

    // Sur /coach/{saeB}, lien vers Espace SAE absent et accès direct /sae/{saeB} refusé (404 anti-énumération tenant)
    expect($coachUser->canAccessSaePanelFor($saeB))->toBeFalse();

    $this->actingAs($coachUser)
        ->get("/coach/{$saeB->slug}")
        ->assertOk()
        ->assertDontSee("/sae/{$saeB->slug}");

    $this->actingAs($coachUser)
        ->get("/sae/{$saeB->slug}")
        ->assertNotFound();
});

test('authorized coach is strictly blocked from sae profile, mcp keys, audit logs, and coach management', function () {
    ['sae' => $sae, 'coachUser' => $coachUser] = createCoachAccessFixture(canAccessSaePanel: true);

    $this->actingAs($coachUser);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($sae);

    expect(EditSaeProfile::canView($sae))->toBeFalse()
        ->and(McpIntegrationPage::canAccess())->toBeFalse()
        ->and(McpIntegrationPage::shouldRegisterNavigation())->toBeFalse()
        ->and(AuditLogResource::canAccess())->toBeFalse()
        ->and(CoachResource::canAccess())->toBeFalse()
        ->and(CoachInvitationResource::canAccess())->toBeFalse()
        ->and(CoachJoinRequestResource::canAccess())->toBeFalse()
        ->and(KanbanCoachJoinRequests::canAccess())->toBeFalse();

    $this->get(route('filament.sae.tenant.profile', ['tenant' => $sae]))->assertNotFound();
    $this->get(McpIntegrationPage::getUrl(['tenant' => $sae]))->assertForbidden();
    $this->get(AuditLogResource::getUrl('index', ['tenant' => $sae]))->assertForbidden();
    $this->get(CoachResource::getUrl('index', ['tenant' => $sae]))->assertForbidden();
    $this->get(CoachInvitationResource::getUrl('index', ['tenant' => $sae]))->assertForbidden();
    $this->get(CoachJoinRequestResource::getUrl('index', ['tenant' => $sae]))->assertForbidden();
    $this->get(CoachJoinRequestResource::getUrl('kanban', ['tenant' => $sae]))->assertForbidden();
});

test('authorized coach can use operational modules and reports but cannot delete critical entities or revoke coach assignments', function () {
    ['owner' => $owner, 'sae' => $sae, 'coachUser' => $coachUser, 'coach' => $coach] = createCoachAccessFixture(canAccessSaePanel: true);

    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => 'Programme Opérationnel',
        'status' => ProgramStatus::ACTIF,
    ]);
    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Cohorte 1',
        'status' => CohortStatus::OUVERTE,
    ]);
    $entrepreneurUser = User::factory()->create();
    $entrepreneurUser->saes()->attach($sae->id, ['role' => 'ENTREPRENEUR', 'status' => 'ACTIVE']);
    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'user_id' => $entrepreneurUser->id,
        'first_name' => 'Awa',
        'last_name' => 'Diallo',
        'email' => $entrepreneurUser->email,
        'status' => EntrepreneurStatus::ACTIVE,
    ]);
    $project = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $entrepreneur->id,
        'name' => 'Projet Protégé SAE',
        'status' => ProjectStatus::ACTIF,
    ]);
    $assignment = CoachAssignment::create([
        'sae_id' => $sae->id,
        'coach_id' => $coach->id,
        'project_id' => $project->id,
        'status' => 'ACTIF',
    ]);

    // Côté Coach autorisé : consultation OK, rapports OK, suppressions critiques bloquées
    $this->actingAs($coachUser);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($sae);

    expect(ProjectResource::canDelete($project))->toBeFalse()
        ->and(ProjectResource::canDeleteAny())->toBeFalse()
        ->and(ProgramResource::canDelete($program))->toBeFalse()
        ->and(ProgramResource::canDeleteAny())->toBeFalse()
        ->and(CohortResource::canDelete($cohort))->toBeFalse()
        ->and(CohortResource::canDeleteAny())->toBeFalse()
        ->and(EntrepreneurResource::canDelete($entrepreneur))->toBeFalse()
        ->and(EntrepreneurResource::canDeleteAny())->toBeFalse();

    $this->get(ProjectResource::getUrl('index', ['tenant' => $sae]))->assertOk();
    $this->get(ProgramResource::getUrl('index', ['tenant' => $sae]))->assertOk();
    $this->get(CohortResource::getUrl('index', ['tenant' => $sae]))->assertOk();
    $this->get(EntrepreneurResource::getUrl('index', ['tenant' => $sae]))->assertOk();
    $this->get(route('sae.reports.impact.print', ['tenant' => $sae->slug]))->assertOk();

    Livewire::test(EditProject::class, ['record' => $project->id])
        ->assertSuccessful()
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(EditProgram::class, ['record' => $program->id])
        ->assertSuccessful()
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(EditCohort::class, ['record' => $cohort->id])
        ->assertSuccessful()
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(EditEntrepreneur::class, ['record' => $entrepreneur->id])
        ->assertSuccessful()
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(CohortsRelationManager::class, [
        'ownerRecord' => $program,
        'pageClass' => EditProgram::class,
    ])->assertTableActionHidden('delete', $cohort);

    Livewire::test(CoachAssignmentsRelationManager::class, [
        'ownerRecord' => $project,
        'pageClass' => EditProject::class,
    ])
        ->assertTableActionHidden('assign_coach')
        ->assertTableActionHidden('end_assignment', $assignment)
        ->assertTableActionHidden('delete', $assignment);

    // Un entrepreneur reste strictement bloqué sur les rapports SAE
    $this->actingAs($entrepreneurUser)
        ->get(route('sae.reports.impact.print', ['tenant' => $sae->slug]))
        ->assertForbidden();

    // Le Responsable SAE conserve tous ses droits (y compris toggle accès SAE sur EditCoach et suppression)
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($sae);

    expect(EditSaeProfile::canView($sae))->toBeTrue()
        ->and(McpIntegrationPage::canAccess())->toBeTrue()
        ->and(AuditLogResource::canAccess())->toBeTrue()
        ->and(CoachResource::canAccess())->toBeTrue()
        ->and(ProjectResource::canDelete($project))->toBeTrue()
        ->and(ProgramResource::canDelete($program))->toBeTrue()
        ->and(CohortResource::canDelete($cohort))->toBeTrue()
        ->and(EntrepreneurResource::canDelete($entrepreneur))->toBeTrue();

    Livewire::test(EditCoach::class, ['record' => $coach->id])
        ->assertSuccessful()
        ->fillForm(['can_access_sae_panel' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($coach->fresh()->can_access_sae_panel)->toBeFalse()
        ->and($coachUser->canAccessSaePanelFor($sae))->toBeFalse();
});

test('dual-role user is manager only on managed sae and restricted coach on coached sae', function () {
    $dualUser = User::factory()->create();

    $managedSae = Sae::create([
        'owner_id' => $dualUser->id,
        'name' => 'SAE Dirigée',
        'slug' => 'sae-dirigee-'.uniqid(),
        'ai_features' => SaeAiFeatures::allEnabled(),
    ]);
    $dualUser->saes()->attach($managedSae->id, ['role' => 'RESPONSABLE', 'status' => 'ACTIVE']);

    $otherOwner = User::factory()->create();
    $coachedSae = Sae::create([
        'owner_id' => $otherOwner->id,
        'name' => 'SAE Coachée',
        'slug' => 'sae-coachee-'.uniqid(),
        'ai_features' => SaeAiFeatures::allEnabled(),
    ]);
    $dualUser->saes()->attach($coachedSae->id, ['role' => 'COACH', 'status' => 'ACTIVE']);
    Coach::create([
        'sae_id' => $coachedSae->id,
        'user_id' => $dualUser->id,
        'name' => 'Double Rôle',
        'email' => $dualUser->email,
        'status' => CoachStatus::ACTIF,
        'can_access_sae_panel' => true,
    ]);

    $this->actingAs($dualUser);
    Filament::setCurrentPanel(Filament::getPanel('sae'));

    // Sur sa SAE dirigée : pleins droits de gouvernance
    Filament::setTenant($managedSae);
    expect($dualUser->canManageSae($managedSae))->toBeTrue()
        ->and(EditSaeProfile::canView($managedSae))->toBeTrue()
        ->and(CoachResource::canAccess())->toBeTrue()
        ->and(McpIntegrationPage::canAccess())->toBeTrue();

    // Sur la SAE où il est uniquement coach autorisé : périmètre strictement encadré
    Filament::setTenant($coachedSae);
    expect($dualUser->canManageSae($coachedSae))->toBeFalse()
        ->and($dualUser->canAccessSaePanelFor($coachedSae))->toBeTrue()
        ->and(EditSaeProfile::canView($coachedSae))->toBeFalse()
        ->and(CoachResource::canAccess())->toBeFalse()
        ->and(McpIntegrationPage::canAccess())->toBeFalse();
});
