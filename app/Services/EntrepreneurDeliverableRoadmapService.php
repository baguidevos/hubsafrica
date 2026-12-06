<?php

namespace App\Services;

use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableSubmissionStatus;
use App\Exceptions\DeliverableSubmissionException;
use App\Models\CohortPhase;
use App\Models\DeliverableDefinition;
use App\Models\DeliverableSubmission;
use App\Models\Enrollment;
use App\Models\Entrepreneur;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EntrepreneurDeliverableRoadmapService
{
    public const string VIRTUAL_STATUS_PENDING = 'A_DEPOSER';

    /**
     * Récupère les inscriptions actives de l'entrepreneur (filtrées par SAE si précisé).
     *
     * @return Collection<int, Enrollment>
     */
    public function getActiveEnrollments(Entrepreneur $entrepreneur, ?int $saeId = null): Collection
    {
        return Enrollment::query()
            ->where('entrepreneur_id', $entrepreneur->id)
            ->whereIn('status', ['ACTIF', 'ACTIVE'])
            ->when($saeId !== null, fn (Builder $query): Builder => $query->where('sae_id', $saeId))
            ->whereHas('cohort')
            ->with([
                'cohort.program',
                'cohort.phases' => fn ($query) => $query->orderBy('position'),
                'project',
            ])
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Construit le parcours complet des livrables par phase pour une inscription donnée.
     *
     * @return array{
     *     enrollment: Enrollment,
     *     phases: array<int, array{
     *         key: string,
     *         cohortPhase: ?CohortPhase,
     *         name: string,
     *         startsOn: ?CarbonInterface,
     *         endsOn: ?CarbonInterface,
     *         status: mixed,
     *         deliverables: array<int, array<string, mixed>>,
     *         progress: array{total: int, validated: int, completionPercent: int}
     *     }>,
     *     summary: array{
     *         total: int,
     *         validated: int,
     *         submitted: int,
     *         needsRevision: int,
     *         pending: int,
     *         completionPercent: int
     *     }
     * }
     */
    public function buildRoadmapForEnrollment(Enrollment $enrollment, ?CarbonInterface $now = null): array
    {
        $enrollment->loadMissing([
            'cohort.program',
            'cohort.phases',
            'project',
        ]);

        $programId = $enrollment->cohort?->program_id;

        if (! $programId) {
            return [
                'enrollment' => $enrollment,
                'phases' => [],
                'summary' => $this->computeSummary(collect()),
            ];
        }

        $definitions = $this->getEntrepreneurDefinitionsForProgram($programId);

        if ($definitions->isEmpty()) {
            return [
                'enrollment' => $enrollment,
                'phases' => [],
                'summary' => $this->computeSummary(collect()),
            ];
        }

        $submissionsByDefinition = $this->getSubmissionsGroupedByDefinition(
            $enrollment,
            $definitions->pluck('id')->all(),
        );

        $referenceTime = $now ?? now();

        $deliverableStates = $definitions->map(
            fn (DeliverableDefinition $definition): array => $this->computeDeliverableState(
                $definition,
                $submissionsByDefinition->get($definition->id, collect()),
                $referenceTime,
            ),
        );

        $cohortPhases = $enrollment->cohort->phases->sortBy('position')->values();
        $phases = $this->groupDeliverablesByPhase($cohortPhases, $deliverableStates);

        return [
            'enrollment' => $enrollment,
            'phases' => $phases,
            'summary' => $this->computeSummary($deliverableStates),
        ];
    }

    /**
     * Calcule l'état métier d'un livrable à partir de sa définition et de son historique de dépôts.
     * Fonction pure (sans accès base de données ni effet de bord).
     *
     * @param  Collection<int, DeliverableSubmission>  $submissions
     * @return array{
     *     definition: DeliverableDefinition,
     *     submissions: Collection<int, DeliverableSubmission>,
     *     latestSubmission: ?DeliverableSubmission,
     *     latestEvaluation: mixed,
     *     currentStatus: DeliverableSubmissionStatus|string,
     *     nextVersion: int,
     *     attemptsUsed: int,
     *     maxAttempts: ?int,
     *     isValidated: bool,
     *     isMaxAttemptsReached: bool,
     *     canSubmit: bool,
     *     isDeadlinePassed: bool,
     *     isLate: bool
     * }
     */
    public function computeDeliverableState(
        DeliverableDefinition $definition,
        Collection $submissions,
        ?CarbonInterface $now = null,
    ): array {
        $orderedSubmissions = $submissions
            ->sortByDesc(fn (DeliverableSubmission $submission): array => [
                (int) $submission->version,
                (int) $submission->id,
            ])
            ->values();

        /** @var DeliverableSubmission|null $latestSubmission */
        $latestSubmission = $orderedSubmissions->first();
        $currentStatus = $latestSubmission?->status ?? self::VIRTUAL_STATUS_PENDING;

        $highestVersion = (int) ($orderedSubmissions->max('version') ?? 0);
        $nextVersion = $highestVersion + 1;
        $attemptsUsed = $orderedSubmissions->count();
        $maxAttempts = $definition->max_attempts;

        $isValidated = $latestSubmission?->status === DeliverableSubmissionStatus::VALIDE;
        $isMaxAttemptsReached = $maxAttempts !== null && $attemptsUsed >= $maxAttempts;
        $canSubmit = ! $isValidated && ! $isMaxAttemptsReached;

        $referenceTime = $now ?? now();
        $isDeadlinePassed = $definition->deadline !== null && $definition->deadline->isBefore($referenceTime);
        $isLate = ($latestSubmission?->is_late ?? false) || ($isDeadlinePassed && ! $isValidated);

        return [
            'definition' => $definition,
            'submissions' => $orderedSubmissions,
            'latestSubmission' => $latestSubmission,
            'latestEvaluation' => $latestSubmission?->latestEvaluation,
            'currentStatus' => $currentStatus,
            'nextVersion' => $nextVersion,
            'attemptsUsed' => $attemptsUsed,
            'maxAttempts' => $maxAttempts,
            'isValidated' => $isValidated,
            'isMaxAttemptsReached' => $isMaxAttemptsReached,
            'canSubmit' => $canSubmit,
            'isDeadlinePassed' => $isDeadlinePassed,
            'isLate' => $isLate,
        ];
    }

    /**
     * Calcule les compteurs globaux de progression à partir des états de livrables.
     * Fonction pure.
     *
     * @param  Collection<int, array<string, mixed>>  $deliverableStates
     * @return array{
     *     total: int,
     *     validated: int,
     *     submitted: int,
     *     needsRevision: int,
     *     pending: int,
     *     completionPercent: int
     * }
     */
    public function computeSummary(Collection $deliverableStates): array
    {
        $total = $deliverableStates->count();
        $validated = 0;
        $submitted = 0;
        $needsRevision = 0;
        $pending = 0;

        foreach ($deliverableStates as $state) {
            $status = $state['currentStatus'];

            if ($status === DeliverableSubmissionStatus::VALIDE) {
                $validated++;

                continue;
            }

            if ($status === DeliverableSubmissionStatus::SOUMIS || $status === DeliverableSubmissionStatus::EN_EVALUATION) {
                $submitted++;

                continue;
            }

            if ($status === DeliverableSubmissionStatus::CORRECTION_DEMANDEE || $status === DeliverableSubmissionStatus::REJETEE) {
                $needsRevision++;

                continue;
            }

            $pending++;
        }

        return [
            'total' => $total,
            'validated' => $validated,
            'submitted' => $submitted,
            'needsRevision' => $needsRevision,
            'pending' => $pending,
            'completionPercent' => $total > 0 ? (int) round(($validated / $total) * 100) : 0,
        ];
    }

    /**
     * Enregistre un nouveau dépôt versionné pour un livrable attendu après validation métier côté serveur.
     *
     * @throws DeliverableSubmissionException
     */
    public function submitDeliverable(
        Enrollment $enrollment,
        DeliverableDefinition $definition,
        User $submittedBy,
        string $filePath,
        string $fileName,
        ?string $comment = null,
    ): DeliverableSubmission {
        $enrollment->loadMissing(['cohort.phases']);

        if (! $this->isDefinitionAllowedForEnrollment($enrollment, $definition)) {
            throw DeliverableSubmissionException::definitionNotAllowed($definition->name);
        }

        $existingSubmissions = $this->getSubmissionsForDefinition($enrollment, $definition->id);
        $deliverableState = $this->computeDeliverableState($definition, $existingSubmissions);

        if ($deliverableState['isValidated']) {
            throw DeliverableSubmissionException::alreadyValidated($definition->name);
        }

        if ($deliverableState['isMaxAttemptsReached']) {
            throw DeliverableSubmissionException::maxAttemptsReached(
                $definition->name,
                (int) $deliverableState['maxAttempts'],
            );
        }

        $cohortPhase = $this->resolveCohortPhaseForDefinition($enrollment, $definition);
        $resolvedFileName = filled($fileName) ? trim($fileName) : basename($filePath);
        $resolvedComment = filled($comment) ? trim($comment) : null;

        return DeliverableSubmission::create([
            'sae_id' => $enrollment->sae_id,
            'definition_id' => $definition->id,
            'cohort_id' => $enrollment->cohort_id,
            'cohort_phase_id' => $cohortPhase?->id,
            'project_id' => $enrollment->project_id,
            'entrepreneur_id' => $enrollment->entrepreneur_id,
            'submitted_by_id' => $submittedBy->id,
            'version' => $deliverableState['nextVersion'],
            'file_path' => $filePath,
            'file_name' => $resolvedFileName,
            'comment' => $resolvedComment,
            'status' => DeliverableSubmissionStatus::SOUMIS,
            'submitted_at' => now(),
        ]);
    }

    /**
     * Récupère l'historique complet d'un livrable pour une inscription (trié par version décroissante).
     *
     * @return Collection<int, DeliverableSubmission>
     */
    public function getSubmissionsForDefinition(Enrollment $enrollment, int $definitionId): Collection
    {
        return DeliverableSubmission::query()
            ->where('definition_id', $definitionId)
            ->where('entrepreneur_id', $enrollment->entrepreneur_id)
            ->when(
                $enrollment->project_id !== null,
                fn (Builder $query): Builder => $query->where('project_id', $enrollment->project_id),
            )
            ->where(function (Builder $query) use ($enrollment): void {
                $query->whereNull('cohort_id')
                    ->orWhere('cohort_id', $enrollment->cohort_id);
            })
            ->with(['latestEvaluation.evaluator'])
            ->orderByDesc('version')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();
    }

    public function resolveCohortPhaseForDefinition(Enrollment $enrollment, DeliverableDefinition $definition): ?CohortPhase
    {
        if (! $definition->program_phase_id) {
            return null;
        }

        $enrollment->loadMissing('cohort.phases');

        return $enrollment->cohort?->phases
            ->first(fn (CohortPhase $phase): bool => (int) $phase->program_phase_id === (int) $definition->program_phase_id);
    }

    public function isDefinitionAllowedForEnrollment(Enrollment $enrollment, DeliverableDefinition $definition): bool
    {
        $programId = $enrollment->cohort?->program_id;

        if (! $programId || (int) $definition->program_id !== (int) $programId) {
            return false;
        }

        return $definition->responsible_role === null
            || $definition->responsible_role === DeliverableResponsibleRole::FONDATEUR;
    }

    /**
     * @return Collection<int, DeliverableDefinition>
     */
    private function getEntrepreneurDefinitionsForProgram(int $programId): Collection
    {
        return DeliverableDefinition::query()
            ->where('program_id', $programId)
            ->where(function (Builder $query): void {
                $query->whereNull('responsible_role')
                    ->orWhere('responsible_role', DeliverableResponsibleRole::FONDATEUR->value);
            })
            ->orderByRaw('CASE WHEN sequence_order IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sequence_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Charge en une seule requête toutes les soumissions (et leur dernière évaluation) pour les définitions ciblées.
     *
     * @param  array<int, int>  $definitionIds
     * @return Collection<int, Collection<int, DeliverableSubmission>>
     */
    private function getSubmissionsGroupedByDefinition(Enrollment $enrollment, array $definitionIds): Collection
    {
        return DeliverableSubmission::query()
            ->whereIn('definition_id', $definitionIds)
            ->where('entrepreneur_id', $enrollment->entrepreneur_id)
            ->when(
                $enrollment->project_id !== null,
                fn (Builder $query): Builder => $query->where('project_id', $enrollment->project_id),
            )
            ->where(function (Builder $query) use ($enrollment): void {
                $query->whereNull('cohort_id')
                    ->orWhere('cohort_id', $enrollment->cohort_id);
            })
            ->with(['latestEvaluation.evaluator'])
            ->orderByDesc('version')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('definition_id');
    }

    /**
     * Regroupe les livrables par CohortPhase (ordonnée par position), puis place les livrables sans phase dans « Livrables généraux ».
     *
     * @param  Collection<int, CohortPhase>  $cohortPhases
     * @param  Collection<int, array<string, mixed>>  $deliverableStates
     * @return array<int, array<string, mixed>>
     */
    private function groupDeliverablesByPhase(Collection $cohortPhases, Collection $deliverableStates): array
    {
        $matchedProgramPhaseIds = $cohortPhases
            ->pluck('program_phase_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all();

        $groupedPhases = [];

        foreach ($cohortPhases as $cohortPhase) {
            $phaseDeliverables = $deliverableStates
                ->filter(fn (array $state): bool => (int) $state['definition']->program_phase_id === (int) $cohortPhase->program_phase_id)
                ->values();

            if ($phaseDeliverables->isEmpty()) {
                continue;
            }

            $groupedPhases[] = [
                'key' => 'phase-'.$cohortPhase->id,
                'cohortPhase' => $cohortPhase,
                'name' => $cohortPhase->name,
                'startsOn' => $cohortPhase->starts_on,
                'endsOn' => $cohortPhase->ends_on,
                'status' => $cohortPhase->status,
                'deliverables' => $phaseDeliverables->all(),
                'progress' => $this->computePhaseProgress($phaseDeliverables),
            ];
        }

        $generalDeliverables = $deliverableStates
            ->filter(function (array $state) use ($matchedProgramPhaseIds): bool {
                $programPhaseId = $state['definition']->program_phase_id;

                return $programPhaseId === null || ! in_array((int) $programPhaseId, $matchedProgramPhaseIds, true);
            })
            ->values();

        if ($generalDeliverables->isNotEmpty()) {
            $groupedPhases[] = [
                'key' => 'general',
                'cohortPhase' => null,
                'name' => 'Livrables généraux',
                'startsOn' => null,
                'endsOn' => null,
                'status' => null,
                'deliverables' => $generalDeliverables->all(),
                'progress' => $this->computePhaseProgress($generalDeliverables),
            ];
        }

        return $groupedPhases;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $phaseDeliverables
     * @return array{total: int, validated: int, completionPercent: int}
     */
    private function computePhaseProgress(Collection $phaseDeliverables): array
    {
        $total = $phaseDeliverables->count();
        $validated = $phaseDeliverables->where('isValidated', true)->count();

        return [
            'total' => $total,
            'validated' => $validated,
            'completionPercent' => $total > 0 ? (int) round(($validated / $total) * 100) : 0,
        ];
    }
}
