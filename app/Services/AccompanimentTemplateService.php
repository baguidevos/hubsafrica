<?php

namespace App\Services;

use App\AccompanimentTemplates\AccompanimentTemplateInterface;
use App\AccompanimentTemplates\CubeMethodologyTemplate;
use App\Enums\AccompanimentTemplateApplyMode;
use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use App\Models\AccompanimentTemplate;
use App\Models\Cohort;
use App\Models\DeliverableDefinition;
use App\Models\EvaluationCriterion;
use App\Models\Program;
use App\Models\ProgramPhase;
use App\Models\Sae;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccompanimentTemplateService
{
    public const CUSTOM_PREFIX = 'custom:';

    /**
     * @var array<string, AccompanimentTemplateInterface>
     */
    protected array $templates = [];

    public function __construct()
    {
        $this->register(new CubeMethodologyTemplate);
    }

    public function register(AccompanimentTemplateInterface $template): self
    {
        $this->templates[$template->getKey()] = $template;

        return $this;
    }

    /**
     * @return array<string, AccompanimentTemplateInterface>
     */
    public function all(): array
    {
        return $this->templates;
    }

    public function get(string $key): ?AccompanimentTemplateInterface
    {
        return $this->templates[$key] ?? null;
    }

    /**
     * Retourne les options de sélection combinant les modèles en base (SAE + publics)
     * et les modèles système, en mettant en avant ceux correspondant au niveau ciblé.
     *
     * @return array<string, string>
     */
    public function asSelectOptions(?Sae $sae = null, ?int $levelId = null): array
    {
        $options = [];

        $customTemplates = AccompanimentTemplate::query()
            ->availableForSae($sae)
            ->with(['level:id,name', 'sae:id,name'])
            ->get()
            ->sortBy(function (AccompanimentTemplate $template) use ($levelId): array {
                $levelPriority = match (true) {
                    $levelId !== null && (int) $template->level_id === $levelId => 0,
                    $template->level_id === null => 1,
                    default => 2,
                };

                return [$levelPriority, $template->name];
            });

        foreach ($customTemplates as $template) {
            $tags = [];
            $tags[] = $template->level?->name ?? 'Transversal';

            if ($template->is_public && ! $template->isOwnedBy($sae)) {
                $tags[] = 'Public • '.($template->sae?->name ?? 'Réseau');
            } elseif ($template->is_public) {
                $tags[] = 'Public';
            }

            $options[$template->template_key] = '['.implode(' • ', $tags).'] '.$template->name;
        }

        foreach ($this->templates as $key => $template) {
            $options[$key] = "[Système] {$template->getTitle()} ({$template->getBadge()})";
        }

        return $options;
    }

    /**
     * Déploie le modèle sélectionné (personnalisé ou système) sur un programme
     * et optionnellement une cohorte.
     *
     * @return array{phases: int, startup_deliverables: int, programme_deliverables: int, criteria: int, indicators: int}
     */
    public function apply(
        string $templateKey,
        Sae $sae,
        Program $program,
        ?Cohort $cohort = null,
        AccompanimentTemplateApplyMode $mode = AccompanimentTemplateApplyMode::MERGE,
    ): array {
        if (str_starts_with($templateKey, self::CUSTOM_PREFIX)) {
            $templateId = (int) substr($templateKey, strlen(self::CUSTOM_PREFIX));
            $customTemplate = AccompanimentTemplate::query()
                ->availableForSae($sae)
                ->with(['phases', 'deliverables', 'criteria'])
                ->find($templateId);

            if (! $customTemplate) {
                throw new InvalidArgumentException("Le modèle d'accompagnement personnalisé [{$templateId}] est introuvable ou inaccessible.");
            }

            return $this->applyCustomTemplate($customTemplate, $sae, $program, $cohort, $mode);
        }

        $systemTemplate = $this->get($templateKey);

        if (! $systemTemplate) {
            throw new InvalidArgumentException("Le modèle d'accompagnement [{$templateKey}] n'est pas enregistré.");
        }

        return DB::transaction(function () use ($systemTemplate, $sae, $program, $cohort, $mode): array {
            if ($mode === AccompanimentTemplateApplyMode::REPLACE) {
                $this->clearProgramPathway($program);
            }

            return $systemTemplate->apply($sae, $program, $cohort);
        });
    }

    /**
     * Déploie un modèle d'accompagnement sur plusieurs programmes en une seule opération.
     *
     * @param  iterable<int, Program>  $programs
     * @return array{programs: int, phases: int, startup_deliverables: int, programme_deliverables: int, criteria: int, indicators: int}
     */
    public function applyToPrograms(
        string $templateKey,
        Sae $sae,
        iterable $programs,
        AccompanimentTemplateApplyMode $mode = AccompanimentTemplateApplyMode::MERGE,
    ): array {
        $totals = [
            'programs' => 0,
            'phases' => 0,
            'startup_deliverables' => 0,
            'programme_deliverables' => 0,
            'criteria' => 0,
            'indicators' => 0,
        ];

        return DB::transaction(function () use ($templateKey, $sae, $programs, $mode, $totals): array {
            foreach ($programs as $program) {
                if ((int) $program->sae_id !== (int) $sae->id) {
                    continue;
                }

                $summary = $this->apply($templateKey, $sae, $program, null, $mode);

                $totals['programs']++;
                $totals['phases'] += $summary['phases'] ?? 0;
                $totals['startup_deliverables'] += $summary['startup_deliverables'] ?? 0;
                $totals['programme_deliverables'] += $summary['programme_deliverables'] ?? 0;
                $totals['criteria'] += $summary['criteria'] ?? 0;
                $totals['indicators'] += $summary['indicators'] ?? 0;
            }

            return $totals;
        });
    }

    /**
     * Copie les phases, livrables et critères d'évaluation d'un programme source
     * vers un programme cible de la même SAE.
     *
     * @return array{phases: int, startup_deliverables: int, programme_deliverables: int, criteria: int}
     */
    public function copyPathwayBetweenPrograms(
        Program $sourceProgram,
        Program $targetProgram,
        AccompanimentTemplateApplyMode $mode = AccompanimentTemplateApplyMode::MERGE,
    ): array {
        if ((int) $sourceProgram->id === (int) $targetProgram->id) {
            throw new InvalidArgumentException('Le programme source et le programme cible doivent être différents.');
        }

        if ((int) $sourceProgram->sae_id !== (int) $targetProgram->sae_id) {
            throw new InvalidArgumentException('Impossible de copier un parcours entre deux SAE différentes.');
        }

        $sourceProgram->loadMissing(['phases', 'deliverableDefinitions.phase', 'evaluationCriteria']);

        return DB::transaction(function () use ($sourceProgram, $targetProgram, $mode): array {
            if ($mode === AccompanimentTemplateApplyMode::REPLACE) {
                $this->clearProgramPathway($targetProgram);
            }

            $counts = [
                'phases' => 0,
                'startup_deliverables' => 0,
                'programme_deliverables' => 0,
                'criteria' => 0,
            ];

            $phaseMap = [];
            foreach ($sourceProgram->phases as $sourcePhase) {
                $targetPhase = ProgramPhase::updateOrCreate(
                    [
                        'sae_id' => $targetProgram->sae_id,
                        'program_id' => $targetProgram->id,
                        'position' => $sourcePhase->position,
                    ],
                    [
                        'name' => $sourcePhase->name,
                        'description' => $sourcePhase->description,
                        'objectives' => $sourcePhase->objectives,
                        'passing_criteria' => $sourcePhase->passing_criteria,
                        'duration_weeks' => $sourcePhase->duration_weeks,
                    ]
                );

                $phaseMap[$sourcePhase->position] = $targetPhase;
                $counts['phases']++;
            }

            foreach ($sourceProgram->deliverableDefinitions as $sourceDeliverable) {
                $targetTypeValue = $sourceDeliverable->target_type instanceof DeliverableTarget
                    ? $sourceDeliverable->target_type->value
                    : (string) ($sourceDeliverable->target_type ?? DeliverableTarget::STARTUP->value);

                $responsibleRoleValue = $sourceDeliverable->responsible_role instanceof DeliverableResponsibleRole
                    ? $sourceDeliverable->responsible_role->value
                    : (string) ($sourceDeliverable->responsible_role ?? DeliverableResponsibleRole::FONDATEUR->value);

                $phasePosition = $sourceDeliverable->phase?->position;

                DeliverableDefinition::updateOrCreate(
                    [
                        'sae_id' => $targetProgram->sae_id,
                        'program_id' => $targetProgram->id,
                        'name' => $sourceDeliverable->name,
                        'target_type' => $targetTypeValue,
                    ],
                    [
                        'level_id' => $targetProgram->level_id,
                        'program_phase_id' => $phasePosition !== null ? ($phaseMap[$phasePosition]->id ?? null) : null,
                        'responsible_role' => $responsibleRoleValue,
                        'sequence_order' => $sourceDeliverable->sequence_order ?? 1,
                        'description' => $sourceDeliverable->description,
                        'instructions' => $sourceDeliverable->instructions,
                        'is_required' => (bool) $sourceDeliverable->is_required,
                        'max_score' => $sourceDeliverable->max_score ?? 100,
                        'passing_score' => $sourceDeliverable->passing_score ?? 70,
                        'max_attempts' => $sourceDeliverable->max_attempts ?? 3,
                    ]
                );

                if ($targetTypeValue === DeliverableTarget::PROGRAMME->value) {
                    $counts['programme_deliverables']++;
                } else {
                    $counts['startup_deliverables']++;
                }
            }

            foreach ($sourceProgram->evaluationCriteria as $sourceCriterion) {
                EvaluationCriterion::updateOrCreate(
                    [
                        'sae_id' => $targetProgram->sae_id,
                        'program_id' => $targetProgram->id,
                        'name' => $sourceCriterion->name,
                    ],
                    [
                        'description' => $sourceCriterion->description,
                        'weight' => $sourceCriterion->weight ?? 20,
                        'max_score' => $sourceCriterion->max_score ?? 100,
                        'position' => $sourceCriterion->position ?? 1,
                    ]
                );

                $counts['criteria']++;
            }

            return $counts;
        });
    }

    /**
     * Crée un modèle d'accompagnement réutilisable à partir du parcours d'un programme existant.
     *
     * @param  array{name: string, level_id?: ?int, subtitle?: ?string, description?: ?string, badge?: ?string, is_public?: bool}  $attributes
     */
    public function createTemplateFromProgram(Program $program, array $attributes): AccompanimentTemplate
    {
        $program->loadMissing(['phases', 'deliverableDefinitions.phase', 'evaluationCriteria']);

        return DB::transaction(function () use ($program, $attributes): AccompanimentTemplate {
            $totalDurationWeeks = $program->phases->sum(fn (ProgramPhase $phase): int => (int) ($phase->duration_weeks ?? 0));

            $template = AccompanimentTemplate::create([
                'sae_id' => $program->sae_id,
                'level_id' => array_key_exists('level_id', $attributes) ? $attributes['level_id'] : $program->level_id,
                'name' => $attributes['name'],
                'subtitle' => $attributes['subtitle'] ?? null,
                'description' => $attributes['description'] ?? $program->description,
                'badge' => $attributes['badge'] ?? null,
                'duration_weeks' => $totalDurationWeeks > 0 ? $totalDurationWeeks : null,
                'is_active' => true,
                'is_public' => (bool) ($attributes['is_public'] ?? false),
            ]);

            foreach ($program->phases as $phase) {
                $template->phases()->create([
                    'position' => $phase->position,
                    'name' => $phase->name,
                    'duration_weeks' => $phase->duration_weeks,
                    'description' => $phase->description,
                    'objectives' => $phase->objectives,
                    'passing_criteria' => $phase->passing_criteria,
                ]);
            }

            foreach ($program->deliverableDefinitions as $deliverable) {
                $template->deliverables()->create([
                    'phase_position' => $deliverable->phase?->position,
                    'target_type' => $deliverable->target_type ?? DeliverableTarget::STARTUP,
                    'responsible_role' => $deliverable->responsible_role ?? DeliverableResponsibleRole::FONDATEUR,
                    'sequence_order' => $deliverable->sequence_order ?? 1,
                    'name' => $deliverable->name,
                    'description' => $deliverable->description,
                    'instructions' => $deliverable->instructions,
                    'is_required' => (bool) $deliverable->is_required,
                    'max_score' => $deliverable->max_score ?? 100,
                    'passing_score' => $deliverable->passing_score ?? 70,
                    'max_attempts' => $deliverable->max_attempts,
                ]);
            }

            foreach ($program->evaluationCriteria as $criterion) {
                $template->criteria()->create([
                    'position' => $criterion->position ?? 1,
                    'name' => $criterion->name,
                    'description' => $criterion->description,
                    'weight' => $criterion->weight ?? 20,
                    'max_score' => $criterion->max_score ?? 100,
                ]);
            }

            return $template->load(['phases', 'deliverables', 'criteria']);
        });
    }

    /**
     * @return array{phases: int, startup_deliverables: int, programme_deliverables: int, criteria: int, indicators: int}
     */
    protected function applyCustomTemplate(
        AccompanimentTemplate $template,
        Sae $sae,
        Program $program,
        ?Cohort $cohort,
        AccompanimentTemplateApplyMode $mode,
    ): array {
        return DB::transaction(function () use ($template, $sae, $program, $cohort, $mode): array {
            if ($mode === AccompanimentTemplateApplyMode::REPLACE) {
                $this->clearProgramPathway($program);
            }

            $counts = [
                'phases' => 0,
                'startup_deliverables' => 0,
                'programme_deliverables' => 0,
                'criteria' => 0,
                'indicators' => 0,
            ];

            $phaseMap = [];
            foreach ($template->phases as $templatePhase) {
                $programPhase = ProgramPhase::updateOrCreate(
                    [
                        'sae_id' => $sae->id,
                        'program_id' => $program->id,
                        'position' => $templatePhase->position,
                    ],
                    [
                        'name' => $templatePhase->name,
                        'description' => $templatePhase->description,
                        'objectives' => $templatePhase->objectives,
                        'passing_criteria' => $templatePhase->passing_criteria,
                        'duration_weeks' => $templatePhase->duration_weeks,
                    ]
                );

                $phaseMap[$templatePhase->position] = $programPhase;
                $counts['phases']++;
            }

            if ($cohort) {
                $cohort->syncPhasesFromProgram();
            }

            foreach ($template->deliverables as $templateDeliverable) {
                $targetTypeValue = $templateDeliverable->target_type instanceof DeliverableTarget
                    ? $templateDeliverable->target_type->value
                    : (string) ($templateDeliverable->target_type ?? DeliverableTarget::STARTUP->value);

                $responsibleRoleValue = $templateDeliverable->responsible_role instanceof DeliverableResponsibleRole
                    ? $templateDeliverable->responsible_role->value
                    : (string) ($templateDeliverable->responsible_role ?? DeliverableResponsibleRole::FONDATEUR->value);

                $phasePosition = $templateDeliverable->phase_position;

                DeliverableDefinition::updateOrCreate(
                    [
                        'sae_id' => $sae->id,
                        'program_id' => $program->id,
                        'name' => $templateDeliverable->name,
                        'target_type' => $targetTypeValue,
                    ],
                    [
                        'level_id' => $program->level_id,
                        'program_phase_id' => $phasePosition !== null ? ($phaseMap[$phasePosition]->id ?? null) : null,
                        'responsible_role' => $responsibleRoleValue,
                        'sequence_order' => $templateDeliverable->sequence_order ?? 1,
                        'description' => $templateDeliverable->description,
                        'instructions' => $templateDeliverable->instructions,
                        'is_required' => (bool) $templateDeliverable->is_required,
                        'max_score' => $templateDeliverable->max_score ?? 100,
                        'passing_score' => $templateDeliverable->passing_score ?? 70,
                        'max_attempts' => $templateDeliverable->max_attempts ?? 3,
                    ]
                );

                if ($targetTypeValue === DeliverableTarget::PROGRAMME->value) {
                    $counts['programme_deliverables']++;
                } else {
                    $counts['startup_deliverables']++;
                }
            }

            foreach ($template->criteria as $templateCriterion) {
                EvaluationCriterion::updateOrCreate(
                    [
                        'sae_id' => $sae->id,
                        'program_id' => $program->id,
                        'name' => $templateCriterion->name,
                    ],
                    [
                        'description' => $templateCriterion->description,
                        'weight' => $templateCriterion->weight ?? 20,
                        'max_score' => $templateCriterion->max_score ?? 100,
                        'position' => $templateCriterion->position ?? 1,
                    ]
                );

                $counts['criteria']++;
            }

            return $counts;
        });
    }

    protected function clearProgramPathway(Program $program): void
    {
        DeliverableDefinition::withoutGlobalScopes()
            ->where('sae_id', $program->sae_id)
            ->where('program_id', $program->id)
            ->delete();

        EvaluationCriterion::withoutGlobalScopes()
            ->where('sae_id', $program->sae_id)
            ->where('program_id', $program->id)
            ->delete();

        ProgramPhase::withoutGlobalScopes()
            ->where('sae_id', $program->sae_id)
            ->where('program_id', $program->id)
            ->delete();
    }
}
