<?php

use App\Enums\AccompanimentTemplateApplyMode;
use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use App\Enums\ProgramPhaseStatus;
use App\Models\AccompanimentTemplate;
use App\Models\Cohort;
use App\Models\DeliverableDefinition;
use App\Models\EvaluationCriterion;
use App\Models\Level;
use App\Models\Program;
use App\Models\ProgramPhase;
use App\Models\Sae;
use App\Services\AccompanimentTemplateService;

beforeEach(function () {
    $this->sae = Sae::create([
        'name' => 'SAE Alpha',
        'slug' => 'sae-alpha-'.uniqid(),
    ]);

    $this->otherSae = Sae::create([
        'name' => 'SAE Beta',
        'slug' => 'sae-beta-'.uniqid(),
    ]);

    $this->preincubationLevel = Level::create([
        'sae_id' => $this->sae->id,
        'name' => 'Préincubation',
        'order' => 1,
    ]);

    $this->accelerationLevel = Level::create([
        'sae_id' => $this->sae->id,
        'name' => 'Accélération',
        'order' => 2,
    ]);

    $this->service = app(AccompanimentTemplateService::class);
});

function createPreincubationTemplate(Sae $sae, ?Level $level = null, bool $isPublic = false): AccompanimentTemplate
{
    $template = AccompanimentTemplate::create([
        'sae_id' => $sae->id,
        'level_id' => $level?->id,
        'name' => 'Parcours Préincubation Standard',
        'subtitle' => 'Validation problème-solution & MVP',
        'duration_weeks' => 8,
        'is_active' => true,
        'is_public' => $isPublic,
    ]);

    $template->phases()->createMany([
        [
            'position' => 1,
            'name' => 'Phase 1 : Idéation & Cadrage',
            'duration_weeks' => 3,
            'objectives' => 'Clarifier le problème',
            'passing_criteria' => 'Fiche problème validée',
        ],
        [
            'position' => 2,
            'name' => 'Phase 2 : Validation MVP',
            'duration_weeks' => 5,
            'objectives' => 'Tester le prototype',
            'passing_criteria' => '10 entretiens clients réalisés',
        ],
    ]);

    $template->deliverables()->createMany([
        [
            'phase_position' => 1,
            'target_type' => DeliverableTarget::STARTUP,
            'responsible_role' => DeliverableResponsibleRole::FONDATEUR,
            'sequence_order' => 1,
            'name' => 'Lean Canvas',
            'is_required' => true,
            'max_score' => 100,
            'passing_score' => 70,
        ],
        [
            'phase_position' => 2,
            'target_type' => DeliverableTarget::PROGRAMME,
            'responsible_role' => DeliverableResponsibleRole::COACH,
            'sequence_order' => 2,
            'name' => 'Compte-rendu comité mi-parcours',
            'is_required' => true,
            'max_score' => 100,
            'passing_score' => 75,
        ],
    ]);

    $template->criteria()->createMany([
        [
            'position' => 1,
            'name' => 'Clarté du problème',
            'weight' => 50,
            'max_score' => 100,
        ],
        [
            'position' => 2,
            'name' => 'Traction initiale',
            'weight' => 50,
            'max_score' => 100,
        ],
    ]);

    return $template->load(['phases', 'deliverables', 'criteria']);
}

test('private accompaniment templates are scoped to their owning SAE while public templates are usable across SAEs', function () {
    $privateTemplate = createPreincubationTemplate($this->sae, $this->preincubationLevel, isPublic: false);
    $publicTemplate = createPreincubationTemplate($this->sae, null, isPublic: true);

    expect($privateTemplate->is_public)->toBeFalse()
        ->and($publicTemplate->is_public)->toBeTrue();

    $optionsForOwner = $this->service->asSelectOptions($this->sae, $this->preincubationLevel->id);
    $optionsForOther = $this->service->asSelectOptions($this->otherSae);

    expect($optionsForOwner)->toHaveKeys([$privateTemplate->template_key, $publicTemplate->template_key])
        ->and($optionsForOther)->toHaveKey($publicTemplate->template_key)
        ->and($optionsForOther)->not->toHaveKey($privateTemplate->template_key);

    $otherProgram = Program::create([
        'sae_id' => $this->otherSae->id,
        'name' => 'Programme Beta',
        'status' => 'ACTIF',
    ]);

    expect(fn () => $this->service->apply($privateTemplate->template_key, $this->otherSae, $otherProgram))
        ->toThrow(InvalidArgumentException::class);

    $summary = $this->service->apply($publicTemplate->template_key, $this->otherSae, $otherProgram);

    expect($summary['phases'])->toBe(2)
        ->and($summary['startup_deliverables'])->toBe(1)
        ->and($summary['programme_deliverables'])->toBe(1)
        ->and($summary['criteria'])->toBe(2);
});

test('applying a custom template in merge mode preserves existing unrelated items while replace mode clears them first', function () {
    $template = createPreincubationTemplate($this->sae, $this->preincubationLevel);

    $program = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Préincubation 2026',
        'status' => 'ACTIF',
    ]);

    ProgramPhase::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'position' => 9,
        'name' => 'Ancienne Phase Spécifique',
    ]);

    DeliverableDefinition::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'name' => 'Ancien Livrable',
        'target_type' => DeliverableTarget::STARTUP->value,
        'responsible_role' => DeliverableResponsibleRole::FONDATEUR->value,
    ]);

    EvaluationCriterion::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'name' => 'Ancien Critère',
        'weight' => 10,
        'max_score' => 100,
        'position' => 9,
    ]);

    // 1. Mode MERGE : conserve les anciens éléments + ajoute ceux du modèle
    $this->service->apply($template->template_key, $this->sae, $program, null, AccompanimentTemplateApplyMode::MERGE);

    expect($program->phases()->count())->toBe(3)
        ->and($program->deliverableDefinitions()->count())->toBe(3)
        ->and($program->evaluationCriteria()->count())->toBe(3);

    // 2. Mode REPLACE : supprime les anciens et ne garde que ceux du modèle
    $this->service->apply($template->template_key, $this->sae, $program, null, AccompanimentTemplateApplyMode::REPLACE);

    expect($program->phases()->count())->toBe(2)
        ->and($program->deliverableDefinitions()->count())->toBe(2)
        ->and($program->evaluationCriteria()->count())->toBe(2)
        ->and($program->phases()->where('name', 'Ancienne Phase Spécifique')->exists())->toBeFalse()
        ->and($program->deliverableDefinitions()->where('name', 'Ancien Livrable')->exists())->toBeFalse()
        ->and($program->evaluationCriteria()->where('name', 'Ancien Critère')->exists())->toBeFalse();
});

test('bulk applying a template to multiple programs isolates phases, deliverables, and criteria per program', function () {
    $template = createPreincubationTemplate($this->sae, $this->preincubationLevel);

    $programA = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Préincubation Agri',
        'status' => 'ACTIF',
    ]);

    $programB = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Préincubation Tech',
        'status' => 'ACTIF',
    ]);

    $totals = $this->service->applyToPrograms(
        $template->template_key,
        $this->sae,
        [$programA, $programB],
        AccompanimentTemplateApplyMode::MERGE,
    );

    expect($totals['programs'])->toBe(2)
        ->and($totals['phases'])->toBe(4)
        ->and($totals['startup_deliverables'])->toBe(2)
        ->and($totals['programme_deliverables'])->toBe(2)
        ->and($totals['criteria'])->toBe(4)
        ->and($programA->phases()->count())->toBe(2)
        ->and($programB->phases()->count())->toBe(2)
        ->and($programA->deliverableDefinitions()->count())->toBe(2)
        ->and($programB->deliverableDefinitions()->count())->toBe(2)
        ->and($programA->evaluationCriteria()->count())->toBe(2)
        ->and($programB->evaluationCriteria()->count())->toBe(2);

    // Vérifie que les livrables de chaque programme pointent bien vers ses propres phases
    $deliverableA = $programA->deliverableDefinitions()->where('name', 'Lean Canvas')->first();
    $deliverableB = $programB->deliverableDefinitions()->where('name', 'Lean Canvas')->first();

    expect($deliverableA->program_phase_id)->not->toBeNull()
        ->and($deliverableB->program_phase_id)->not->toBeNull()
        ->and($deliverableA->program_phase_id)->not->toBe($deliverableB->program_phase_id);
});

test('copying a pathway between programs duplicates phases, deliverables, and criteria and honors merge vs replace', function () {
    $sourceProgram = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Programme Source',
        'status' => 'ACTIF',
    ]);

    $targetProgram = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Programme Cible',
        'status' => 'ACTIF',
    ]);

    $template = createPreincubationTemplate($this->sae, $this->preincubationLevel);
    $this->service->apply($template->template_key, $this->sae, $sourceProgram);

    ProgramPhase::create([
        'sae_id' => $this->sae->id,
        'program_id' => $targetProgram->id,
        'position' => 5,
        'name' => 'Phase Existante Cible',
    ]);

    // Guard clause : impossible de copier vers soi-même
    expect(fn () => $this->service->copyPathwayBetweenPrograms($sourceProgram, $sourceProgram))
        ->toThrow(InvalidArgumentException::class);

    // Copie en mode MERGE
    $summaryMerge = $this->service->copyPathwayBetweenPrograms($sourceProgram, $targetProgram, AccompanimentTemplateApplyMode::MERGE);
    expect($summaryMerge['phases'])->toBe(2)
        ->and($targetProgram->phases()->count())->toBe(3)
        ->and($targetProgram->deliverableDefinitions()->count())->toBe(2)
        ->and($targetProgram->evaluationCriteria()->count())->toBe(2);

    // Copie en mode REPLACE
    $this->service->copyPathwayBetweenPrograms($sourceProgram, $targetProgram, AccompanimentTemplateApplyMode::REPLACE);
    expect($targetProgram->phases()->count())->toBe(2)
        ->and($targetProgram->phases()->where('name', 'Phase Existante Cible')->exists())->toBeFalse();
});

test('a program pathway can be saved as a reusable template for its level', function () {
    $program = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Programme Modèle Préincubation',
        'status' => 'ACTIF',
    ]);

    $sourceTemplate = createPreincubationTemplate($this->sae, $this->preincubationLevel);
    $this->service->apply($sourceTemplate->template_key, $this->sae, $program);

    $savedTemplate = $this->service->createTemplateFromProgram($program, [
        'name' => 'Template Extrait Préincubation',
        'is_public' => false,
    ]);

    expect($savedTemplate->sae_id)->toBe($this->sae->id)
        ->and($savedTemplate->level_id)->toBe($this->preincubationLevel->id)
        ->and($savedTemplate->is_public)->toBeFalse()
        ->and($savedTemplate->duration_weeks)->toBe(8)
        ->and($savedTemplate->phases)->toHaveCount(2)
        ->and($savedTemplate->deliverables)->toHaveCount(2)
        ->and($savedTemplate->criteria)->toHaveCount(2);
});

test('system CUBE template isolates deliverables when applied to multiple programs', function () {
    $programA = Program::create([
        'sae_id' => $this->sae->id,
        'name' => 'CUBE Cohorte 1',
        'status' => 'ACTIF',
    ]);

    $programB = Program::create([
        'sae_id' => $this->sae->id,
        'name' => 'CUBE Cohorte 2',
        'status' => 'ACTIF',
    ]);

    $this->service->applyToPrograms('cube-saei-kpital', $this->sae, [$programA, $programB]);

    expect($programA->phases()->count())->toBe(6)
        ->and($programB->phases()->count())->toBe(6)
        ->and($programA->deliverableDefinitions()->count())->toBeGreaterThan(0)
        ->and($programB->deliverableDefinitions()->count())->toBe($programA->deliverableDefinitions()->count());
});

test('accompaniment templates can be exported to JSON and re-imported with level auto-matching', function () {
    $original = createPreincubationTemplate($this->sae, $this->preincubationLevel, isPublic: true);

    $json = $this->service->exportToJson($original);
    $imported = $this->service->importFromJson($this->sae, $json);

    expect($imported->id)->not->toBe($original->id)
        ->and($imported->name)->toBe($original->name)
        ->and($imported->level_id)->toBe($this->preincubationLevel->id)
        ->and($imported->is_public)->toBeFalse()
        ->and($imported->phases)->toHaveCount(2)
        ->and($imported->deliverables)->toHaveCount(2)
        ->and($imported->criteria)->toHaveCount(2);

    expect(fn () => $this->service->importFromJson($this->sae, '{invalid-json'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->importFromJson($this->sae, json_encode(['phases' => []])))
        ->toThrow(InvalidArgumentException::class);
});

test('the prepared Pre-Incubation CUBE JSON file imports cleanly and deploys onto a program', function () {
    $jsonPath = database_path('data/templates/pre-incubation-cube.json');

    expect(file_exists($jsonPath))->toBeTrue();

    $template = $this->service->importFromJson($this->sae, file_get_contents($jsonPath));

    expect($template->level_id)->toBe($this->preincubationLevel->id)
        ->and($template->is_public)->toBeFalse()
        ->and($template->duration_weeks)->toBe(12)
        ->and($template->phases)->toHaveCount(7)
        ->and($template->deliverables)->toHaveCount(26)
        ->and($template->criteria)->toHaveCount(4);

    $program = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Pré-Incubation CUBE 2026',
        'status' => 'ACTIF',
    ]);

    $summary = $this->service->apply($template->template_key, $this->sae, $program);

    expect($summary['phases'])->toBe(7)
        ->and($summary['startup_deliverables'] + $summary['programme_deliverables'])->toBe(26)
        ->and($summary['criteria'])->toBe(4)
        ->and($program->deliverableDefinitions()->whereNull('program_phase_id')->count())->toBe(0);
});

test('apply mode resolver accepts both enum instances and string values', function () {
    expect(AccompanimentTemplateApplyMode::resolve(AccompanimentTemplateApplyMode::REPLACE))
        ->toBe(AccompanimentTemplateApplyMode::REPLACE)
        ->and(AccompanimentTemplateApplyMode::resolve('replace'))
        ->toBe(AccompanimentTemplateApplyMode::REPLACE)
        ->and(AccompanimentTemplateApplyMode::resolve('merge'))
        ->toBe(AccompanimentTemplateApplyMode::MERGE)
        ->and(AccompanimentTemplateApplyMode::resolve(null))
        ->toBe(AccompanimentTemplateApplyMode::MERGE);
});

test('replacing or merging a template cleanly resyncs existing cohort phases without duplicate position errors', function () {
    $program = Program::create([
        'sae_id' => $this->sae->id,
        'level_id' => $this->preincubationLevel->id,
        'name' => 'Programme Cohorte Active',
        'status' => 'ACTIF',
    ]);

    ProgramPhase::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'position' => 1,
        'name' => 'Ancienne Phase 1',
        'duration_weeks' => 2,
    ]);

    ProgramPhase::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'position' => 2,
        'name' => 'Ancienne Phase 2',
        'duration_weeks' => 2,
    ]);

    ProgramPhase::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'position' => 3,
        'name' => 'Ancienne Phase 3 Orpheline',
        'duration_weeks' => 2,
    ]);

    $cohort = Cohort::create([
        'sae_id' => $this->sae->id,
        'program_id' => $program->id,
        'name' => 'Promotion 2026',
        'start_date' => now()->startOfDay(),
    ]);

    $cohort->syncPhasesFromProgram();

    // Passe la phase 1 en EN_COURS pour vérifier que son statut est préservé
    $cohort->phases()->where('position', 1)->update(['status' => ProgramPhaseStatus::EN_COURS]);

    $template = createPreincubationTemplate($this->sae, $this->preincubationLevel);

    // Applique le modèle (2 phases) en mode REPLACE : ne doit pas crasher sur unique(cohort_id, position)
    $this->service->apply($template->template_key, $this->sae, $program, null, AccompanimentTemplateApplyMode::REPLACE);

    $syncedPhases = $cohort->phases()->orderBy('position')->get();

    expect($syncedPhases)->toHaveCount(2)
        ->and($syncedPhases[0]->name)->toBe('Phase 1 : Idéation & Cadrage')
        ->and($syncedPhases[0]->program_phase_id)->not->toBeNull()
        ->and($syncedPhases[0]->status)->toBe(ProgramPhaseStatus::EN_COURS)
        ->and($syncedPhases[1]->name)->toBe('Phase 2 : Validation MVP')
        ->and($syncedPhases[1]->program_phase_id)->not->toBeNull();
});
