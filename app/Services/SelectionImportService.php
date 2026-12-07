<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Jobs\SendSelectionAdmissionEmailsJob;
use App\Jobs\SendSelectionRejectionEmailsJob;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Sae;
use App\Models\SelectionImportBatch;
use App\Models\SelectionImportItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SelectionImportService
{
    public const DEFAULT_REJECTION_REASON = 'Candidature non retenue lors de la sélection finale.';

    /**
     * Statuts éligibles au rejet automatique lorsque l'option "rejeter les autres" est activée.
     *
     * @var array<int, ApplicationStatus>
     */
    private const REJECTABLE_STATUSES = [
        ApplicationStatus::SOUMISE,
        ApplicationStatus::EN_EXAMEN,
        ApplicationStatus::EN_ATTENTE,
    ];

    /**
     * Statuts déjà tranchés à préserver et afficher séparément dans l'aperçu.
     *
     * @var array<int, ApplicationStatus>
     */
    private const PRESERVED_DECIDED_STATUSES = [
        ApplicationStatus::ACCEPTEE,
        ApplicationStatus::RETIREE,
    ];

    /**
     * Charge les candidatures d'une cohorte et calcule l'aperçu complet de la sélection sans effet de bord.
     *
     * @param  array<int, array{
     *     row_number?: int,
     *     email?: ?string,
     *     application_id?: ?int,
     *     score?: ?int,
     *     comment?: ?string,
     *     raw?: array<string, string>
     * }>  $parsedRows
     * @return array{
     *     matched: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         matched_by: string,
     *         row_number: int,
     *         score: ?int,
     *         comment: ?string,
     *         previous_status: string
     *     }>,
     *     to_reject: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         previous_status: string
     *     }>,
     *     skipped_already_decided: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         previous_status: string
     *     }>,
     *     unmatched: array<int, array{
     *         row_number: int,
     *         email: ?string,
     *         application_id: ?int,
     *         raw_value: string,
     *         reason: string
     *     }>,
     *     summary: array{
     *         total_file_rows: int,
     *         matched_count: int,
     *         to_reject_count: int,
     *         skipped_count: int,
     *         unmatched_count: int
     *     }
     * }
     */
    public function preview(Sae $sae, int $cohortId, array $parsedRows, bool $rejectRemaining = true): array
    {
        $cohortApplications = Application::withoutGlobalScopes()
            ->where('sae_id', $sae->id)
            ->where('cohort_id', $cohortId)
            ->with(['entrepreneur', 'project', 'program'])
            ->orderBy('id')
            ->get();

        return $this->reconcile($cohortApplications, $parsedRows, $rejectRemaining);
    }

    /**
     * Fonction de décision pure : réconcilie les lignes importées avec les candidatures d'une cohorte.
     *
     * @param  Collection<int, Application>  $cohortApplications
     * @param  array<int, array{
     *     row_number?: int,
     *     email?: ?string,
     *     application_id?: ?int,
     *     score?: ?int,
     *     comment?: ?string,
     *     raw?: array<string, string>
     * }>  $parsedRows
     * @return array{
     *     matched: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         matched_by: string,
     *         row_number: int,
     *         score: ?int,
     *         comment: ?string,
     *         previous_status: string
     *     }>,
     *     to_reject: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         previous_status: string
     *     }>,
     *     skipped_already_decided: array<int, array{
     *         application: Application,
     *         application_id: int,
     *         previous_status: string
     *     }>,
     *     unmatched: array<int, array{
     *         row_number: int,
     *         email: ?string,
     *         application_id: ?int,
     *         raw_value: string,
     *         reason: string
     *     }>,
     *     summary: array{
     *         total_file_rows: int,
     *         matched_count: int,
     *         to_reject_count: int,
     *         skipped_count: int,
     *         unmatched_count: int
     *     }
     * }
     */
    public function reconcile(Collection $cohortApplications, array $parsedRows, bool $rejectRemaining = true): array
    {
        $applicationsById = [];
        $applicationsByEmail = [];

        foreach ($cohortApplications as $application) {
            $applicationsById[(int) $application->id] = $application;

            $normalizedEmail = $this->normalizeEmail($application->entrepreneur?->email);
            if ($normalizedEmail === null) {
                continue;
            }

            if (! isset($applicationsByEmail[$normalizedEmail]) || $this->isRejectableStatus($application->status)) {
                $applicationsByEmail[$normalizedEmail] = $application;
            }
        }

        $matched = [];
        $matchedApplicationIds = [];
        $unmatched = [];

        foreach (array_values($parsedRows) as $index => $parsedRow) {
            $rowNumber = (int) ($parsedRow['row_number'] ?? ($index + 2));
            $normalizedEmail = $this->normalizeEmail($parsedRow['email'] ?? null);
            $applicationId = isset($parsedRow['application_id']) && is_numeric($parsedRow['application_id'])
                ? (int) $parsedRow['application_id']
                : null;

            $resolved = $this->resolveRowApplication($normalizedEmail, $applicationId, $applicationsByEmail, $applicationsById);

            if ($resolved === null) {
                $unmatched[] = [
                    'row_number' => $rowNumber,
                    'email' => $normalizedEmail,
                    'application_id' => $applicationId,
                    'raw_value' => $this->formatUnmatchedRawValue($normalizedEmail, $applicationId, $parsedRow['raw'] ?? []),
                    'reason' => 'Aucune candidature correspondante dans cette cohorte.',
                ];

                continue;
            }

            $matchedApp = $resolved['application'];
            $matchedId = (int) $matchedApp->id;

            if (isset($matchedApplicationIds[$matchedId])) {
                continue;
            }

            $matchedApplicationIds[$matchedId] = true;
            $matched[] = [
                'application' => $matchedApp,
                'application_id' => $matchedId,
                'matched_by' => $resolved['matched_by'],
                'row_number' => $rowNumber,
                'score' => isset($parsedRow['score']) && is_numeric($parsedRow['score']) ? (int) $parsedRow['score'] : null,
                'comment' => filled($parsedRow['comment'] ?? null) ? trim((string) $parsedRow['comment']) : null,
                'previous_status' => $matchedApp->status instanceof ApplicationStatus
                    ? $matchedApp->status->value
                    : (string) $matchedApp->status,
            ];
        }

        $toReject = [];
        $skippedAlreadyDecided = [];

        foreach ($cohortApplications as $application) {
            $appId = (int) $application->id;
            if (isset($matchedApplicationIds[$appId])) {
                continue;
            }

            $status = $application->status;
            $statusValue = $status instanceof ApplicationStatus ? $status->value : (string) $status;

            if ($rejectRemaining && $this->isRejectableStatus($status)) {
                $toReject[] = [
                    'application' => $application,
                    'application_id' => $appId,
                    'previous_status' => $statusValue,
                ];

                continue;
            }

            if ($this->isPreservedDecidedStatus($status)) {
                $skippedAlreadyDecided[] = [
                    'application' => $application,
                    'application_id' => $appId,
                    'previous_status' => $statusValue,
                ];
            }
        }

        return [
            'matched' => $matched,
            'to_reject' => $toReject,
            'skipped_already_decided' => $skippedAlreadyDecided,
            'unmatched' => $unmatched,
            'summary' => [
                'total_file_rows' => count($parsedRows),
                'matched_count' => count($matched),
                'to_reject_count' => count($toReject),
                'skipped_count' => count($skippedAlreadyDecided),
                'unmatched_count' => count($unmatched),
            ],
        ];
    }

    /**
     * Exécute l'import de sélection en base (validation, enrôlement, rejets différés) et crée le lot traçable.
     *
     * @param  array<int, array{
     *     row_number?: int,
     *     email?: ?string,
     *     application_id?: ?int,
     *     score?: ?int,
     *     comment?: ?string,
     *     raw?: array<string, string>
     * }>  $parsedRows
     */
    public function execute(
        Sae $sae,
        Cohort $cohort,
        User $actor,
        string $fileName,
        array $parsedRows,
        bool $rejectRemaining = true,
        bool $sendAdmissionEmails = false,
        ?string $defaultRejectionReason = null,
    ): SelectionImportBatch {
        if ((int) $cohort->sae_id !== (int) $sae->id) {
            throw new InvalidArgumentException(
                "SELECTION_COHORT_TENANT_MISMATCH: La cohorte #{$cohort->id} n'appartient pas à la structure SAE #{$sae->id}."
            );
        }

        $effectiveRejectionReason = filled($defaultRejectionReason)
            ? trim((string) $defaultRejectionReason)
            : self::DEFAULT_REJECTION_REASON;

        $batch = DB::transaction(function () use (
            $sae,
            $cohort,
            $actor,
            $fileName,
            $parsedRows,
            $rejectRemaining,
            $sendAdmissionEmails,
            $effectiveRejectionReason,
        ): SelectionImportBatch {
            $preview = $this->preview($sae, (int) $cohort->id, $parsedRows, $rejectRemaining);

            $status = ($preview['unmatched'] !== [] && $preview['matched'] !== [])
                ? SelectionImportBatch::STATUS_PARTIAL
                : SelectionImportBatch::STATUS_COMPLETED;

            $batch = SelectionImportBatch::create([
                'sae_id' => $sae->id,
                'program_id' => $cohort->program_id,
                'cohort_id' => $cohort->id,
                'imported_by' => $actor->id,
                'file_name' => $fileName,
                'status' => $status,
                'reject_remaining' => $rejectRemaining,
                'send_admission_emails' => $sendAdmissionEmails,
                'rejection_reason' => $rejectRemaining ? $effectiveRejectionReason : null,
                'matched_count' => $preview['summary']['matched_count'],
                'rejected_count' => $preview['summary']['to_reject_count'],
                'unmatched_count' => $preview['summary']['unmatched_count'],
                'unmatched_rows' => $preview['unmatched'],
            ]);

            $reviewedAt = now();

            foreach ($preview['matched'] as $matchedEntry) {
                $this->applyAdmission($batch, $matchedEntry, $actor, $reviewedAt);
            }

            foreach ($preview['to_reject'] as $rejectEntry) {
                $this->applyRejection($batch, $rejectEntry, $actor, $effectiveRejectionReason, $reviewedAt);
            }

            return $batch;
        });

        if ($sendAdmissionEmails && $batch->matched_count > 0) {
            SendSelectionAdmissionEmailsJob::dispatch($batch->id);
            $batch->update(['admission_emails_dispatched_at' => now()]);
        }

        return $batch->refresh();
    }

    /**
     * Déclenche en file d'attente l'envoi différé des emails de refus pour les candidats non encore notifiés du lot.
     */
    public function dispatchRejectionEmails(SelectionImportBatch $batch, ?string $customRejectionReason = null): int
    {
        $pendingItems = $batch->pendingRejectionEmailItems()->get(['id', 'application_id']);

        if ($pendingItems->isEmpty()) {
            return 0;
        }

        if (filled($customRejectionReason)) {
            $trimmedReason = trim((string) $customRejectionReason);
            $applicationIds = $pendingItems->pluck('application_id')->all();

            DB::transaction(function () use ($batch, $trimmedReason, $applicationIds): void {
                $batch->update(['rejection_reason' => $trimmedReason]);

                Application::withoutGlobalScopes()
                    ->whereIn('id', $applicationIds)
                    ->update(['rejection_reason' => $trimmedReason]);
            });
        }

        SendSelectionRejectionEmailsJob::dispatch($batch->id);
        $batch->update(['rejection_emails_dispatched_at' => now()]);

        return $pendingItems->count();
    }

    /**
     * @param  array{
     *     application: Application,
     *     application_id: int,
     *     matched_by: string,
     *     row_number: int,
     *     score: ?int,
     *     comment: ?string,
     *     previous_status: string
     * }  $matchedEntry
     */
    private function applyAdmission(
        SelectionImportBatch $batch,
        array $matchedEntry,
        User $actor,
        CarbonInterface $reviewedAt,
    ): void {
        $application = $matchedEntry['application'];

        $updateAttributes = [
            'status' => ApplicationStatus::ACCEPTEE,
            'reviewed_at' => $reviewedAt,
            'reviewed_by' => $actor->id,
            'decision' => $this->buildAdmissionDecisionText($matchedEntry['score'], $matchedEntry['comment']),
        ];

        if ($matchedEntry['score'] !== null) {
            $updateAttributes['score'] = $matchedEntry['score'];
        }

        if ($matchedEntry['comment'] !== null) {
            $updateAttributes['comment'] = $matchedEntry['comment'];
        }

        // updateQuietly empêche ApplicationObserver d'envoyer les emails automatiquement ;
        // l'enrôlement est déclenché explicitement ci-dessous.
        $application->updateQuietly($updateAttributes);
        $application->enrollInCohort();

        SelectionImportItem::create([
            'batch_id' => $batch->id,
            'application_id' => $application->id,
            'outcome' => SelectionImportItem::OUTCOME_ADMITTED,
            'previous_status' => $matchedEntry['previous_status'],
            'matched_by' => $matchedEntry['matched_by'],
            'imported_score' => $matchedEntry['score'],
            'imported_comment' => $matchedEntry['comment'],
            'email_notified_at' => null,
        ]);
    }

    /**
     * @param  array{
     *     application: Application,
     *     application_id: int,
     *     previous_status: string
     * }  $rejectEntry
     */
    private function applyRejection(
        SelectionImportBatch $batch,
        array $rejectEntry,
        User $actor,
        string $rejectionReason,
        CarbonInterface $reviewedAt,
    ): void {
        $application = $rejectEntry['application'];

        // updateQuietly empêche ApplicationObserver d'envoyer un email de refus immédiat
        // afin de préserver le workflow de rejet différé géré par SendSelectionRejectionEmailsJob.
        $application->updateQuietly([
            'status' => ApplicationStatus::REFUSEE,
            'reviewed_at' => $reviewedAt,
            'reviewed_by' => $actor->id,
            'rejection_reason' => $rejectionReason,
            'decision' => 'Non retenu lors de la sélection',
        ]);

        SelectionImportItem::create([
            'batch_id' => $batch->id,
            'application_id' => $application->id,
            'outcome' => SelectionImportItem::OUTCOME_REJECTED,
            'previous_status' => $rejectEntry['previous_status'],
            'matched_by' => SelectionImportItem::MATCHED_BY_REMAINING,
            'imported_score' => null,
            'imported_comment' => null,
            'email_notified_at' => null,
        ]);
    }

    /**
     * @param  array<string, Application>  $applicationsByEmail
     * @param  array<int, Application>  $applicationsById
     * @return array{application: Application, matched_by: string}|null
     */
    private function resolveRowApplication(
        ?string $normalizedEmail,
        ?int $applicationId,
        array $applicationsByEmail,
        array $applicationsById,
    ): ?array {
        if ($normalizedEmail !== null && isset($applicationsByEmail[$normalizedEmail])) {
            return [
                'application' => $applicationsByEmail[$normalizedEmail],
                'matched_by' => SelectionImportItem::MATCHED_BY_EMAIL,
            ];
        }

        if ($applicationId !== null && isset($applicationsById[$applicationId])) {
            return [
                'application' => $applicationsById[$applicationId],
                'matched_by' => SelectionImportItem::MATCHED_BY_ID,
            ];
        }

        return null;
    }

    private function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $trimmed = trim($email);

        return $trimmed !== '' ? Str::lower($trimmed) : null;
    }

    private function isRejectableStatus(?ApplicationStatus $status): bool
    {
        return $status !== null && in_array($status, self::REJECTABLE_STATUSES, true);
    }

    private function isPreservedDecidedStatus(?ApplicationStatus $status): bool
    {
        return $status !== null && in_array($status, self::PRESERVED_DECIDED_STATUSES, true);
    }

    private function buildAdmissionDecisionText(?int $score, ?string $comment): string
    {
        $parts = ['Candidature retenue lors de la sélection (import Excel)'];

        if ($score !== null) {
            $parts[] = "note : {$score}/100";
        }

        if ($comment !== null) {
            $parts[] = "avis : {$comment}";
        }

        return implode(' — ', $parts);
    }

    /**
     * @param  array<string, string>  $rawRow
     */
    private function formatUnmatchedRawValue(?string $email, ?int $applicationId, array $rawRow): string
    {
        $identifiers = [];

        if ($email !== null) {
            $identifiers[] = $email;
        }

        if ($applicationId !== null) {
            $identifiers[] = "#{$applicationId}";
        }

        if ($identifiers !== []) {
            return implode(' / ', $identifiers);
        }

        $nonEmptyValues = array_values(array_filter(array_map('trim', $rawRow), static fn (string $value): bool => $value !== ''));

        return $nonEmptyValues !== [] ? implode(' | ', array_slice($nonEmptyValues, 0, 3)) : '(ligne vide)';
    }
}
