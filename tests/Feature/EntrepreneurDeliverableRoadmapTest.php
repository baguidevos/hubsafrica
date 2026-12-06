<?php

use App\Enums\CohortStatus;
use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableSubmissionStatus;
use App\Enums\EntrepreneurStatus;
use App\Enums\ProgramPhaseStatus;
use App\Enums\ProgramStatus;
use App\Exceptions\DeliverableSubmissionException;
use App\Filament\Entrepreneur\Resources\Applications\ApplicationResource;
use App\Filament\Entrepreneur\Resources\DeliverableSubmissions\Pages\ListDeliverableSubmissions;
use App\Models\Cohort;
use App\Models\CohortPhase;
use App\Models\DeliverableDefinition;
use App\Models\DeliverableSubmission;
use App\Models\Enrollment;
use App\Models\Entrepreneur;
use App\Models\Evaluation;
use App\Models\Program;
use App\Models\ProgramPhase;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use App\Services\EntrepreneurDeliverableRoadmapService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->sae = Sae::first() ?? Sae::create([
        'name' => 'SAE Impact Hub Test',
        'slug' => 'sae-impact-hub-test',
    ]);

    $this->entrepreneurUser = User::factory()->create();
    $this->entrepreneur = Entrepreneur::create([
        'sae_id' => $this->sae->id,
        'user_id' => $this->entrepreneurUser->id,
        'first_name' => 'Koffi',
        'last_name' => 'Mensah',
        'email' => $this->entrepreneurUser->email,
        'status' => EntrepreneurStatus::ACTIVE,
    ]);

    $this->project = Project::create([
        'sae_id' => $this->sae->id,
        'entrepreneur_id' => $this->entrepreneur->id,
        'name' => 'AgriTech Togo',
    ]);

    $this->actingAs($this->entrepreneurUser);
    Filament::setCurrentPanel(Filament::getPanel('entrepreneur'));
    Filament::setTenant($this->sae);
});

function createEnrolledCohortFixture(Sae $sae, Entrepreneur $entrepreneur, Project $project): array
{
    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => 'Programme Incubation 2026',
        'status' => ProgramStatus::ACTIF,
        'is_active' => true,
    ]);

    $phaseOneProgram = ProgramPhase::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Phase 1 : Diagnostic & Idéation',
        'position' => 1,
        'duration_weeks' => 4,
    ]);

    $phaseTwoProgram = ProgramPhase::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Phase 2 : Structuration & Modèle Économique',
        'position' => 2,
        'duration_weeks' => 6,
    ]);

    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Cohorte Pilote 2026',
        'status' => CohortStatus::EN_COURS,
        'start_date' => now()->subWeeks(2),
    ]);

    $cohortPhaseOne = CohortPhase::create([
        'sae_id' => $sae->id,
        'cohort_id' => $cohort->id,
        'program_phase_id' => $phaseOneProgram->id,
        'name' => $phaseOneProgram->name,
        'position' => 1,
        'starts_on' => now()->subWeeks(2),
        'ends_on' => now()->addWeeks(2),
        'status' => ProgramPhaseStatus::EN_COURS,
    ]);

    $cohortPhaseTwo = CohortPhase::create([
        'sae_id' => $sae->id,
        'cohort_id' => $cohort->id,
        'program_phase_id' => $phaseTwoProgram->id,
        'name' => $phaseTwoProgram->name,
        'position' => 2,
        'starts_on' => now()->addWeeks(2),
        'ends_on' => now()->addWeeks(8),
        'status' => ProgramPhaseStatus::A_VENIR,
    ]);

    $enrollment = Enrollment::create([
        'sae_id' => $sae->id,
        'cohort_id' => $cohort->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => 'ACTIF',
        'enrolled_at' => now()->subWeek(),
    ]);

    return [
        'program' => $program,
        'cohort' => $cohort,
        'phaseOneProgram' => $phaseOneProgram,
        'phaseTwoProgram' => $phaseTwoProgram,
        'cohortPhaseOne' => $cohortPhaseOne,
        'cohortPhaseTwo' => $cohortPhaseTwo,
        'enrollment' => $enrollment,
    ];
}

test('shows educational empty state with links when entrepreneur has no active cohort enrollment', function () {
    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee("Vous n'êtes inscrit(e) dans aucune cohorte active pour le moment", escape: false)
        ->assertSee('Voir mes candidatures')
        ->assertSee('Découvrir les programmes')
        ->assertSeeHtml(ApplicationResource::getUrl())
        ->assertSeeHtml(route('public.programmes'));
});

test('displays founder and unassigned deliverables grouped by phase and excludes coach or saei deliverables', function () {
    $fixture = createEnrolledCohortFixture($this->sae, $this->entrepreneur, $this->project);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'sequence_order' => 1,
        'name' => 'Business Model Canvas',
        'description' => 'Cartographie du modèle économique',
        'instructions' => 'Format PDF recommandé.',
        'is_required' => true,
        'max_attempts' => 3,
    ]);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseTwoProgram']->id,
        'responsible_role' => null,
        'sequence_order' => 1,
        'name' => 'Plan Financier 3 ans',
        'is_required' => false,
        'max_attempts' => 3,
    ]);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => null,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'sequence_order' => 1,
        'name' => 'Charte Engagement Startup',
        'is_required' => true,
        'max_attempts' => 2,
    ]);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::COACH,
        'sequence_order' => 2,
        'name' => 'Compte-rendu interne Coach',
        'is_required' => true,
    ]);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseTwoProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::SAEI,
        'sequence_order' => 2,
        'name' => 'Rapport Bailleur SAEI',
        'is_required' => true,
    ]);

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('Phase 1 : Diagnostic & Idéation')
        ->assertSee('Phase 2 : Structuration & Modèle Économique')
        ->assertSee('Livrables généraux')
        ->assertSee('Business Model Canvas')
        ->assertSee('Plan Financier 3 ans')
        ->assertSee('Charte Engagement Startup')
        ->assertDontSee('Compte-rendu interne Coach')
        ->assertDontSee('Rapport Bailleur SAEI')
        ->assertSee('0 / 3 livrables validés');
});

test('submitting v1 then v2 creates two distinct versioned records and preserves history with coach feedback', function () {
    Storage::fake('public');

    $fixture = createEnrolledCohortFixture($this->sae, $this->entrepreneur, $this->project);

    $definition = DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'sequence_order' => 1,
        'name' => 'Pitch Deck',
        'is_required' => true,
        'max_attempts' => 3,
        'deadline' => now()->addDays(5),
    ]);

    $firstUpload = UploadedFile::fake()->create('pitch-v1.pdf', 120, 'application/pdf');

    Livewire::test(ListDeliverableSubmissions::class)
        ->callAction(
            TestAction::make('submitDeliverable')->arguments(['definition' => $definition->id]),
            data: [
                'file_path' => $firstUpload,
                'file_name' => 'Pitch Deck v1',
                'comment' => 'Première version du pitch.',
            ],
        )
        ->assertNotified();

    $firstSubmission = DeliverableSubmission::query()
        ->where('definition_id', $definition->id)
        ->firstOrFail();

    expect($firstSubmission->version)->toBe(1)
        ->and($firstSubmission->cohort_phase_id)->toBe($fixture['cohortPhaseOne']->id)
        ->and($firstSubmission->cohort_id)->toBe($fixture['cohort']->id)
        ->and($firstSubmission->project_id)->toBe($this->project->id)
        ->and($firstSubmission->is_late)->toBeFalse()
        ->and($firstSubmission->status)->toBe(DeliverableSubmissionStatus::SOUMIS);

    $coachUser = User::factory()->create(['name' => 'Coach Aminata']);
    $firstSubmission->update(['status' => DeliverableSubmissionStatus::CORRECTION_DEMANDEE]);

    Evaluation::create([
        'sae_id' => $this->sae->id,
        'submission_id' => $firstSubmission->id,
        'evaluator_id' => $coachUser->id,
        'score' => 62,
        'feedback' => 'Ajoutez la slide sur la taille du marché cible.',
        'status' => 'CORRECTION_DEMANDEE',
        'evaluated_at' => now(),
    ]);

    $secondUpload = UploadedFile::fake()->create('pitch-v2.pdf', 140, 'application/pdf');

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('Ajoutez la slide sur la taille du marché cible.')
        ->assertSee('Déposer la v2')
        ->callAction(
            TestAction::make('submitDeliverable')->arguments(['definition' => $definition->id]),
            data: [
                'file_path' => $secondUpload,
                'file_name' => 'Pitch Deck v2 corrigé',
                'comment' => 'Slide marché ajoutée.',
            ],
        )
        ->assertNotified();

    $submissions = DeliverableSubmission::query()
        ->where('definition_id', $definition->id)
        ->orderBy('version')
        ->get();

    expect($submissions)->toHaveCount(2)
        ->and($submissions[0]->version)->toBe(1)
        ->and($submissions[0]->file_name)->toBe('Pitch Deck v1')
        ->and($submissions[1]->version)->toBe(2)
        ->and($submissions[1]->file_name)->toBe('Pitch Deck v2 corrigé')
        ->and($submissions[1]->status)->toBe(DeliverableSubmissionStatus::SOUMIS);

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('Historique (2)')
        ->call('setViewMode', 'history')
        ->assertCanSeeTableRecords($submissions);
});

test('allows submission after deadline and flags it as late', function () {
    $fixture = createEnrolledCohortFixture($this->sae, $this->entrepreneur, $this->project);

    $definition = DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'name' => 'Étude de marché',
        'is_required' => true,
        'max_attempts' => 3,
        'deadline' => now()->subDays(2),
    ]);

    $service = app(EntrepreneurDeliverableRoadmapService::class);

    $submission = $service->submitDeliverable(
        enrollment: $fixture['enrollment'],
        definition: $definition,
        submittedBy: $this->entrepreneurUser,
        filePath: 'deliverables/etude-marche.pdf',
        fileName: 'Etude de marché finale.pdf',
    );

    expect($submission->version)->toBe(1)
        ->and($submission->is_late)->toBeTrue();

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('Étude de marché')
        ->assertSee('En retard');
});

test('rejects new submission when deliverable is already validated', function () {
    $fixture = createEnrolledCohortFixture($this->sae, $this->entrepreneur, $this->project);

    $definition = DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'name' => 'Statuts Juridiques',
        'is_required' => true,
        'max_attempts' => 3,
    ]);

    DeliverableSubmission::create([
        'sae_id' => $this->sae->id,
        'definition_id' => $definition->id,
        'cohort_id' => $fixture['cohort']->id,
        'cohort_phase_id' => $fixture['cohortPhaseOne']->id,
        'project_id' => $this->project->id,
        'entrepreneur_id' => $this->entrepreneur->id,
        'submitted_by_id' => $this->entrepreneurUser->id,
        'version' => 1,
        'file_path' => 'deliverables/statuts.pdf',
        'file_name' => 'statuts.pdf',
        'status' => DeliverableSubmissionStatus::VALIDE,
        'submitted_at' => now()->subDay(),
    ]);

    $service = app(EntrepreneurDeliverableRoadmapService::class);

    expect(fn () => $service->submitDeliverable(
        enrollment: $fixture['enrollment'],
        definition: $definition,
        submittedBy: $this->entrepreneurUser,
        filePath: 'deliverables/statuts-v2.pdf',
        fileName: 'statuts-v2.pdf',
    ))->toThrow(DeliverableSubmissionException::class);

    expect(DeliverableSubmission::query()->where('definition_id', $definition->id)->count())->toBe(1);

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('1 / 1 livrables validés')
        ->assertDontSee('Déposer la v2');
});

test('rejects new submission when max attempts has been reached', function () {
    $fixture = createEnrolledCohortFixture($this->sae, $this->entrepreneur, $this->project);

    $definition = DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $fixture['program']->id,
        'program_phase_id' => $fixture['phaseOneProgram']->id,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
        'name' => 'Plan Marketing',
        'is_required' => true,
        'max_attempts' => 2,
    ]);

    $service = app(EntrepreneurDeliverableRoadmapService::class);

    $service->submitDeliverable(
        enrollment: $fixture['enrollment'],
        definition: $definition,
        submittedBy: $this->entrepreneurUser,
        filePath: 'deliverables/marketing-v1.pdf',
        fileName: 'marketing-v1.pdf',
    );

    $service->submitDeliverable(
        enrollment: $fixture['enrollment'],
        definition: $definition,
        submittedBy: $this->entrepreneurUser,
        filePath: 'deliverables/marketing-v2.pdf',
        fileName: 'marketing-v2.pdf',
    );

    try {
        $service->submitDeliverable(
            enrollment: $fixture['enrollment'],
            definition: $definition,
            submittedBy: $this->entrepreneurUser,
            filePath: 'deliverables/marketing-v3.pdf',
            fileName: 'marketing-v3.pdf',
        );
        $this->fail('Expected DeliverableSubmissionException to be thrown.');
    } catch (DeliverableSubmissionException $exception) {
        expect($exception->errorCode)->toBe(DeliverableSubmissionException::MAX_ATTEMPTS_REACHED);
    }

    expect(DeliverableSubmission::query()->where('definition_id', $definition->id)->count())->toBe(2);

    Livewire::test(ListDeliverableSubmissions::class)
        ->assertSee('Nombre maximal de tentatives atteint')
        ->assertSee('2 / 2 tentative(s)')
        ->assertDontSee('Déposer la v3');
});
