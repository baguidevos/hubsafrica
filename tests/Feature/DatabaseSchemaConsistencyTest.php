<?php

use App\Enums\CohortStatus;
use App\Enums\DeliverableSubmissionStatus;
use App\Enums\EntrepreneurStatus;
use App\Enums\IndicatorCategory;
use App\Enums\ProgramStatus;
use App\Enums\ProjectStatus;
use App\Filament\Entrepreneur\Widgets\EntrepreneurStatsOverviewWidget;
use App\Models\Cohort;
use App\Models\DeliverableDefinition;
use App\Models\DeliverableSubmission;
use App\Models\Enrollment;
use App\Models\Entrepreneur;
use App\Models\Indicator;
use App\Models\IndicatorEntry;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

test('entrepreneurs table supports fillable city attribute', function () {
    $sae = Sae::create([
        'name' => 'SAE Schema Audit',
        'slug' => 'sae-schema-audit-'.uniqid(),
    ]);

    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Kossi',
        'last_name' => 'Mensah',
        'email' => 'kossi-'.uniqid().'@example.com',
        'country' => 'Togo',
        'territory' => 'Maritime',
        'city' => 'Lomé',
        'status' => 'ACTIVE',
    ]);

    expect($entrepreneur->fresh()->city)->toBe('Lomé');
});

test('unused legacy events tables are dropped and expected audit and tenant indexes exist', function () {
    expect(Schema::hasTable('events'))->toBeFalse()
        ->and(Schema::hasTable('event_user'))->toBeFalse()
        ->and(Schema::hasIndex('audit_logs', 'audit_logs_entity_entity_id_index'))->toBeTrue()
        ->and(Schema::hasIndex('deliverable_submissions', 'deliverable_submissions_sae_id_status_index'))->toBeTrue()
        ->and(Schema::hasIndex('documents', 'documents_documentable_type_documentable_id_index'))->toBeFalse();
});

test('deliverable submission status enum only exposes canonical statuses without duplicates', function () {
    $values = array_map(
        fn (DeliverableSubmissionStatus $status): string => $status->value,
        DeliverableSubmissionStatus::cases()
    );

    expect($values)->toBe([
        'BROUILLON',
        'SOUMIS',
        'EN_EVALUATION',
        'VALIDE',
        'REJETEE',
        'CORRECTION_DEMANDEE',
    ]);
});

test('entrepreneur stats widget counts validated deliverables using canonical VALIDE status', function () {
    $sae = Sae::create([
        'name' => 'SAE Livrables',
        'slug' => 'sae-livrables-'.uniqid(),
    ]);
    $user = User::factory()->create();
    $user->saes()->attach($sae->id, ['role' => 'ENTREPRENEUR', 'status' => 'ACTIVE']);
    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'user_id' => $user->id,
        'first_name' => 'Amina',
        'last_name' => 'Kone',
        'email' => $user->email,
        'status' => EntrepreneurStatus::ACTIVE,
    ]);
    $project = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $entrepreneur->id,
        'name' => 'AgriTech',
        'status' => ProjectStatus::ACTIF,
    ]);
    $definition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'name' => 'Business Model Canvas',
        'target_type' => 'STARTUP',
    ]);

    DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $definition->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => DeliverableSubmissionStatus::VALIDE,
    ]);
    DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $definition->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => DeliverableSubmissionStatus::SOUMIS,
    ]);

    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('entrepreneur'));
    Filament::setTenant($sae);

    Livewire::test(EntrepreneurStatsOverviewWidget::class)
        ->assertSuccessful()
        ->assertSee('1 / 2');
});

test('deleting a project preserves enrollments, deliverables, and indicator entries via set null on mysql and migrations are idempotent', function () {
    if (DB::getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL/MariaDB-specific foreign key enforcement test.');
    }

    // Vérification des règles ON DELETE SET NULL et FK formulaires
    $fkOnDelete = function (string $table, string $column): ?string {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if ($fk['columns'] === [$column]) {
                return strtolower((string) $fk['on_delete']);
            }
        }

        return null;
    };

    expect($fkOnDelete('enrollments', 'project_id'))->toBe('set null')
        ->and($fkOnDelete('deliverable_submissions', 'project_id'))->toBe('set null')
        ->and($fkOnDelete('indicator_entries', 'project_id'))->toBe('set null')
        ->and($fkOnDelete('indicator_entries', 'enrollment_id'))->toBe('set null')
        ->and($fkOnDelete('form_builder_forms', 'sae_id'))->toBe('set null')
        ->and($fkOnDelete('form_builder_submissions', 'user_id'))->toBe('set null')
        ->and($fkOnDelete('form_unlocks', 'form_id'))->toBe('cascade')
        ->and($fkOnDelete('form_unlocks', 'submission_id'))->toBe('set null')
        ->and($fkOnDelete('form_attempts', 'form_id'))->toBe('cascade');

    // Vérification comportementale réelle : supprimer un projet conserve l'enrôlement, le livrable et l'indicateur
    $sae = Sae::create(['name' => 'SAE FK Check', 'slug' => 'sae-fk-'.uniqid()]);
    $program = Program::create(['sae_id' => $sae->id, 'name' => 'Prog FK', 'status' => ProgramStatus::ACTIF]);
    $cohort = Cohort::create(['sae_id' => $sae->id, 'program_id' => $program->id, 'name' => 'Cohorte FK', 'status' => CohortStatus::OUVERTE]);
    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Yao',
        'last_name' => 'Mensah',
        'email' => 'yao-'.uniqid().'@example.com',
        'status' => EntrepreneurStatus::ACTIVE,
    ]);
    $project = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $entrepreneur->id,
        'name' => 'Projet FK',
        'status' => ProjectStatus::ACTIF,
    ]);
    $enrollment = Enrollment::create([
        'sae_id' => $sae->id,
        'cohort_id' => $cohort->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => 'ACTIF',
    ]);
    $definition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'name' => 'Pitch Deck',
        'target_type' => 'STARTUP',
    ]);
    $submission = DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $definition->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => DeliverableSubmissionStatus::VALIDE,
    ]);
    $indicator = Indicator::create([
        'sae_id' => $sae->id,
        'name' => 'Emplois créés',
        'category' => IndicatorCategory::PORTEE,
    ]);
    $entry = IndicatorEntry::create([
        'sae_id' => $sae->id,
        'indicator_id' => $indicator->id,
        'project_id' => $project->id,
        'enrollment_id' => $enrollment->id,
        'period_on' => now()->toDateString(),
        'value' => 12,
    ]);

    $project->delete();

    expect($enrollment->fresh())->not->toBeNull()
        ->and($enrollment->fresh()->project_id)->toBeNull()
        ->and($submission->fresh())->not->toBeNull()
        ->and($submission->fresh()->project_id)->toBeNull()
        ->and($entry->fresh())->not->toBeNull()
        ->and($entry->fresh()->project_id)->toBeNull()
        ->and($entry->fresh()->enrollment_id)->toBe($enrollment->id);

    // Vérification d'idempotence : relancer up() des 2 migrations ne doit lever aucune erreur
    $fkMigration = require database_path('migrations/2026_11_28_105403_harden_foreign_keys_integrity.php');
    $fkMigration->up();

    $indexMigration = require database_path('migrations/2026_11_28_105405_optimize_tenant_and_audit_indexes.php');
    $indexMigration->up();
});
