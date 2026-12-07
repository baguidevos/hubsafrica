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
use App\Models\Level;
use App\Models\Program;
use App\Models\ProgramPhase;
use App\Models\Sae;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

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
        bool $syncCohorts = true,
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

            return $this->applyCustomTemplate($customTemplate, $sae, $program, $cohort, $mode, $syncCohorts);
        }

        $systemTemplate = $this->get($templateKey);

        if (! $systemTemplate) {
            throw new InvalidArgumentException("Le modèle d'accompagnement [{$templateKey}] n'est pas enregistré.");
        }

        return DB::transaction(function () use ($systemTemplate, $sae, $program, $cohort, $mode, $syncCohorts): array {
            if ($mode === AccompanimentTemplateApplyMode::REPLACE) {
                $this->clearProgramPathway($program);
            }

            $summary = $systemTemplate->apply($sae, $program, null);

            $this->syncProgramCohorts($program, $cohort, $mode, $syncCohorts);

            return $summary;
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
        bool $syncCohorts = true,
    ): array {
        if ((int) $sourceProgram->id === (int) $targetProgram->id) {
            throw new InvalidArgumentException('Le programme source et le programme cible doivent être différents.');
        }

        if ((int) $sourceProgram->sae_id !== (int) $targetProgram->sae_id) {
            throw new InvalidArgumentException('Impossible de copier un parcours entre deux SAE différentes.');
        }

        $sourceProgram->loadMissing(['phases', 'deliverableDefinitions.phase', 'evaluationCriteria']);

        return DB::transaction(function () use ($sourceProgram, $targetProgram, $mode, $syncCohorts): array {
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
                        'accompaniment_template_id' => $sourceDeliverable->accompaniment_template_id,
                        'accompaniment_template_name' => $sourceDeliverable->accompaniment_template_name,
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

            $this->syncProgramCohorts($targetProgram, null, $mode, $syncCohorts);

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
     * Exporte un modèle d'accompagnement en tableau structuré prêt à sérialiser en JSON.
     *
     * @return array<string, mixed>
     */
    public function exportToArray(AccompanimentTemplate $template): array
    {
        $template->loadMissing(['level:id,name', 'phases', 'deliverables', 'criteria']);

        return [
            'schema_version' => 1,
            'name' => $template->name,
            'subtitle' => $template->subtitle,
            'description' => $template->description,
            'badge' => $template->badge,
            'level_name' => $template->level?->name,
            'duration_weeks' => $template->duration_weeks,
            'is_public' => (bool) $template->is_public,
            'phases' => $template->phases->map(fn ($phase): array => [
                'position' => $phase->position,
                'name' => $phase->name,
                'duration_weeks' => $phase->duration_weeks,
                'description' => $phase->description,
                'objectives' => $phase->objectives,
                'passing_criteria' => $phase->passing_criteria,
            ])->values()->all(),
            'deliverables' => $template->deliverables->map(fn ($deliverable): array => [
                'phase_position' => $deliverable->phase_position,
                'sequence_order' => $deliverable->sequence_order,
                'name' => $deliverable->name,
                'target_type' => $deliverable->target_type instanceof DeliverableTarget
                    ? $deliverable->target_type->value
                    : (string) $deliverable->target_type,
                'responsible_role' => $deliverable->responsible_role instanceof DeliverableResponsibleRole
                    ? $deliverable->responsible_role->value
                    : (string) $deliverable->responsible_role,
                'description' => $deliverable->description,
                'instructions' => $deliverable->instructions,
                'is_required' => (bool) $deliverable->is_required,
                'max_score' => $deliverable->max_score,
                'passing_score' => $deliverable->passing_score,
                'max_attempts' => $deliverable->max_attempts,
            ])->values()->all(),
            'criteria' => $template->criteria->map(fn ($criterion): array => [
                'position' => $criterion->position,
                'name' => $criterion->name,
                'description' => $criterion->description,
                'weight' => $criterion->weight,
                'max_score' => $criterion->max_score,
            ])->values()->all(),
        ];
    }

    public function exportToJson(AccompanimentTemplate $template): string
    {
        return json_encode(
            $this->exportToArray($template),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    public function importFromJson(
        Sae $sae,
        string $jsonContent,
        ?int $overrideLevelId = null,
        ?bool $overrideIsPublic = null,
    ): AccompanimentTemplate {
        if (blank($jsonContent)) {
            throw new InvalidArgumentException('Le contenu JSON est vide.');
        }

        try {
            $decoded = json_decode($jsonContent, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException("JSON invalide : {$exception->getMessage()}", previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Le JSON doit représenter un objet modèle valide.');
        }

        return $this->importFromArray($sae, $decoded, $overrideLevelId, $overrideIsPublic);
    }

    /**
     * Importe un modèle d'accompagnement depuis un tableau structuré.
     *
     * @param  array<string, mixed>  $payload
     */
    public function importFromArray(
        Sae $sae,
        array $payload,
        ?int $overrideLevelId = null,
        ?bool $overrideIsPublic = null,
    ): AccompanimentTemplate {
        $name = isset($payload['name']) && is_string($payload['name']) ? trim($payload['name']) : '';

        if ($name === '') {
            throw new InvalidArgumentException('Le champ obligatoire "name" est manquant ou vide dans le JSON.');
        }

        $phases = $payload['phases'] ?? [];
        $deliverables = $payload['deliverables'] ?? [];
        $criteria = $payload['criteria'] ?? [];

        if (! is_array($phases) || ! is_array($deliverables) || ! is_array($criteria)) {
            throw new InvalidArgumentException('Les champs "phases", "deliverables" et "criteria" doivent être des listes JSON.');
        }

        $resolvedLevelId = $overrideLevelId ?? $this->resolveLevelIdByName($sae, is_string($payload['level_name'] ?? null) ? $payload['level_name'] : null);
        $isPublic = $overrideIsPublic ?? false;

        return DB::transaction(function () use ($sae, $payload, $name, $phases, $deliverables, $criteria, $resolvedLevelId, $isPublic): AccompanimentTemplate {
            $template = AccompanimentTemplate::create([
                'sae_id' => $sae->id,
                'level_id' => $resolvedLevelId,
                'name' => $name,
                'subtitle' => is_string($payload['subtitle'] ?? null) ? $payload['subtitle'] : null,
                'description' => is_string($payload['description'] ?? null) ? $payload['description'] : null,
                'badge' => is_string($payload['badge'] ?? null) ? $payload['badge'] : null,
                'duration_weeks' => isset($payload['duration_weeks']) && is_numeric($payload['duration_weeks'])
                    ? max(1, (int) $payload['duration_weeks'])
                    : null,
                'is_active' => true,
                'is_public' => $isPublic,
            ]);

            foreach (array_values($phases) as $index => $phaseData) {
                if (! is_array($phaseData)) {
                    continue;
                }

                $phaseName = isset($phaseData['name']) && is_string($phaseData['name']) ? trim($phaseData['name']) : '';
                if ($phaseName === '') {
                    continue;
                }

                $template->phases()->create([
                    'position' => isset($phaseData['position']) && is_numeric($phaseData['position'])
                        ? max(1, (int) $phaseData['position'])
                        : $index + 1,
                    'name' => $phaseName,
                    'duration_weeks' => isset($phaseData['duration_weeks']) && is_numeric($phaseData['duration_weeks'])
                        ? max(1, (int) $phaseData['duration_weeks'])
                        : null,
                    'description' => is_string($phaseData['description'] ?? null) ? $phaseData['description'] : null,
                    'objectives' => is_string($phaseData['objectives'] ?? null) ? $phaseData['objectives'] : null,
                    'passing_criteria' => is_string($phaseData['passing_criteria'] ?? null) ? $phaseData['passing_criteria'] : null,
                ]);
            }

            foreach (array_values($deliverables) as $index => $deliverableData) {
                if (! is_array($deliverableData)) {
                    continue;
                }

                $deliverableName = isset($deliverableData['name']) && is_string($deliverableData['name']) ? trim($deliverableData['name']) : '';
                if ($deliverableName === '') {
                    continue;
                }

                $targetType = DeliverableTarget::tryFrom((string) ($deliverableData['target_type'] ?? ''))
                    ?? DeliverableTarget::STARTUP;

                $responsibleRole = DeliverableResponsibleRole::tryFrom((string) ($deliverableData['responsible_role'] ?? ''))
                    ?? DeliverableResponsibleRole::FONDATEUR;

                $template->deliverables()->create([
                    'phase_position' => isset($deliverableData['phase_position']) && is_numeric($deliverableData['phase_position'])
                        ? max(1, (int) $deliverableData['phase_position'])
                        : null,
                    'sequence_order' => isset($deliverableData['sequence_order']) && is_numeric($deliverableData['sequence_order'])
                        ? max(1, (int) $deliverableData['sequence_order'])
                        : $index + 1,
                    'name' => $deliverableName,
                    'target_type' => $targetType,
                    'responsible_role' => $responsibleRole,
                    'description' => is_string($deliverableData['description'] ?? null) ? $deliverableData['description'] : null,
                    'instructions' => is_string($deliverableData['instructions'] ?? null) ? $deliverableData['instructions'] : null,
                    'is_required' => array_key_exists('is_required', $deliverableData) ? (bool) $deliverableData['is_required'] : true,
                    'max_score' => isset($deliverableData['max_score']) && is_numeric($deliverableData['max_score'])
                        ? max(1, (int) $deliverableData['max_score'])
                        : 100,
                    'passing_score' => isset($deliverableData['passing_score']) && is_numeric($deliverableData['passing_score'])
                        ? max(0, (int) $deliverableData['passing_score'])
                        : 70,
                    'max_attempts' => isset($deliverableData['max_attempts']) && is_numeric($deliverableData['max_attempts'])
                        ? max(1, (int) $deliverableData['max_attempts'])
                        : null,
                ]);
            }

            foreach (array_values($criteria) as $index => $criterionData) {
                if (! is_array($criterionData)) {
                    continue;
                }

                $criterionName = isset($criterionData['name']) && is_string($criterionData['name']) ? trim($criterionData['name']) : '';
                if ($criterionName === '') {
                    continue;
                }

                $template->criteria()->create([
                    'position' => isset($criterionData['position']) && is_numeric($criterionData['position'])
                        ? max(1, (int) $criterionData['position'])
                        : $index + 1,
                    'name' => $criterionName,
                    'description' => is_string($criterionData['description'] ?? null) ? $criterionData['description'] : null,
                    'weight' => isset($criterionData['weight']) && is_numeric($criterionData['weight'])
                        ? max(1, (int) $criterionData['weight'])
                        : 20,
                    'max_score' => isset($criterionData['max_score']) && is_numeric($criterionData['max_score'])
                        ? max(1, (int) $criterionData['max_score'])
                        : 100,
                ]);
            }

            return $template->load(['level', 'phases', 'deliverables', 'criteria']);
        });
    }

    protected function resolveLevelIdByName(Sae $sae, ?string $levelName): ?int
    {
        if (blank($levelName)) {
            return null;
        }

        $normalizedTarget = Str::of($levelName)->ascii()->lower()->replace(['-', '_', ' '], '')->toString();

        $matchedLevel = Level::withoutGlobalScopes()
            ->where('sae_id', $sae->id)
            ->get(['id', 'name'])
            ->first(function (Level $level) use ($normalizedTarget): bool {
                $normalizedName = Str::of($level->name)->ascii()->lower()->replace(['-', '_', ' '], '')->toString();

                return $normalizedName === $normalizedTarget
                    || str_contains($normalizedName, $normalizedTarget)
                    || str_contains($normalizedTarget, $normalizedName);
            });

        return $matchedLevel?->id;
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
        bool $syncCohorts = true,
    ): array {
        return DB::transaction(function () use ($template, $sae, $program, $cohort, $mode, $syncCohorts): array {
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

            $this->syncProgramCohorts($program, $cohort, $mode, $syncCohorts);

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
                        'accompaniment_template_id' => $template->id,
                        'accompaniment_template_name' => $template->name,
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

    protected function syncProgramCohorts(
        Program $program,
        ?Cohort $cohort,
        AccompanimentTemplateApplyMode $mode,
        bool $syncCohorts,
    ): void {
        $replaceOrphans = $mode === AccompanimentTemplateApplyMode::REPLACE;

        if ($cohort) {
            $cohort->syncPhasesFromProgram($replaceOrphans);

            return;
        }

        if (! $syncCohorts) {
            return;
        }

        $program->cohorts()->get()->each(function (Cohort $existingCohort) use ($replaceOrphans): void {
            $existingCohort->syncPhasesFromProgram($replaceOrphans);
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
