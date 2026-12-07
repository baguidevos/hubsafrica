<?php

namespace App\Filament\Sae\Pages;

use App\Enums\ApplicationStatus;
use App\Filament\Sae\Clusters\ProgrammesCluster;
use App\Models\Cohort;
use App\Models\Sae;
use App\Models\SelectionImportBatch;
use App\Models\SelectionImportItem;
use App\Models\User;
use App\Services\SelectionImportService;
use App\Services\SelectionSpreadsheetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SelectionImportPage extends Page
{
    use WithFileUploads;

    protected string $view = 'filament.sae.pages.selection-import-page';

    protected static ?string $cluster = ProgrammesCluster::class;

    protected static ?string $slug = 'selection-import';

    protected static ?string $navigationLabel = 'Import de sélection';

    protected static ?string $title = 'Import de sélection (Excel / CSV)';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?int $navigationSort = 5;

    public string $activeTab = 'import';

    public int $step = 1;

    public ?int $selectedCohortId = null;

    /**
     * @var TemporaryUploadedFile|null
     */
    public mixed $importFile = null;

    public ?string $uploadedFileName = null;

    /**
     * @var array<int, array{
     *     row_number: int,
     *     email: ?string,
     *     application_id: ?int,
     *     score: ?int,
     *     comment: ?string,
     *     cohort_name?: ?string,
     *     program_name?: ?string,
     *     raw: array<string, string>
     * }>
     */
    public array $parsedRows = [];

    public bool $sendAdmissionEmails = false;

    public bool $rejectRemaining = true;

    public string $defaultRejectionReason = SelectionImportService::DEFAULT_REJECTION_REASON;

    public string $previewSubTab = 'matched';

    public ?int $createdBatchId = null;

    public ?int $selectedBatchId = null;

    public string $batchDetailTab = 'rejected';

    public function mount(): void
    {
        $requestedTab = request()->query('tab');
        if (in_array($requestedTab, ['import', 'history'], true)) {
            $this->activeTab = $requestedTab;
        }

        $requestedCohortId = request()->query('cohort_id');
        if (is_numeric($requestedCohortId)) {
            $this->selectedCohortId = (int) $requestedCohortId;
        }
    }

    public function switchTab(string $tab): void
    {
        if (! in_array($tab, ['import', 'history'], true)) {
            return;
        }

        $this->activeTab = $tab;

        if ($tab === 'history' && $this->selectedBatchId === null) {
            $firstBatch = $this->batches->first();
            $this->selectedBatchId = $firstBatch?->id;
        }
    }

    public function getActiveTenant(): ?Sae
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Sae ? $tenant : null;
    }

    /**
     * Cohortes de la SAE courante avec leur programme et le nombre de candidatures en cours.
     *
     * @return EloquentCollection<int, Cohort>
     */
    public function getCohortsProperty(): EloquentCollection
    {
        $tenant = $this->getActiveTenant();
        if (! $tenant) {
            return new EloquentCollection;
        }

        return Cohort::query()
            ->where('sae_id', $tenant->id)
            ->with('program:id,name')
            ->withCount([
                'applications as pending_applications_count' => fn ($query) => $query->whereIn('status', [
                    ApplicationStatus::SOUMISE,
                    ApplicationStatus::EN_EXAMEN,
                    ApplicationStatus::EN_ATTENTE,
                ]),
                'applications as total_applications_count',
            ])
            ->orderByDesc('created_at')
            ->get();
    }

    public function getSelectedCohortProperty(): ?Cohort
    {
        if ($this->selectedCohortId === null) {
            return null;
        }

        return $this->cohorts->firstWhere('id', $this->selectedCohortId);
    }

    /**
     * Aperçu temps réel de la réconciliation (recalculé automatiquement si rejectRemaining change).
     *
     * @return array{
     *     matched: array<int, array<string, mixed>>,
     *     to_reject: array<int, array<string, mixed>>,
     *     skipped_already_decided: array<int, array<string, mixed>>,
     *     unmatched: array<int, array<string, mixed>>,
     *     summary: array{
     *         total_file_rows: int,
     *         matched_count: int,
     *         to_reject_count: int,
     *         skipped_count: int,
     *         unmatched_count: int
     *     }
     * }|null
     */
    public function getPreviewDataProperty(): ?array
    {
        if ($this->step < 2 || $this->selectedCohortId === null || $this->parsedRows === []) {
            return null;
        }

        $tenant = $this->getActiveTenant();
        if (! $tenant) {
            return null;
        }

        return app(SelectionImportService::class)->preview(
            $tenant,
            $this->selectedCohortId,
            $this->parsedRows,
            $this->rejectRemaining,
        );
    }

    public function getCreatedBatchProperty(): ?SelectionImportBatch
    {
        if ($this->createdBatchId === null) {
            return null;
        }

        $tenant = $this->getActiveTenant();
        if (! $tenant) {
            return null;
        }

        return SelectionImportBatch::query()
            ->where('sae_id', $tenant->id)
            ->with(['program:id,name', 'cohort:id,name', 'importer:id,name'])
            ->withCount([
                'pendingRejectionEmailItems as pending_rejection_emails_count',
                'pendingAdmissionEmailItems as pending_admission_emails_count',
            ])
            ->find($this->createdBatchId);
    }

    /**
     * Historique des lots d'import de la SAE courante.
     *
     * @return EloquentCollection<int, SelectionImportBatch>
     */
    public function getBatchesProperty(): EloquentCollection
    {
        $tenant = $this->getActiveTenant();
        if (! $tenant) {
            return new EloquentCollection;
        }

        return SelectionImportBatch::query()
            ->where('sae_id', $tenant->id)
            ->with(['program:id,name', 'cohort:id,name', 'importer:id,name'])
            ->withCount([
                'pendingRejectionEmailItems as pending_rejection_emails_count',
                'pendingAdmissionEmailItems as pending_admission_emails_count',
            ])
            ->latest()
            ->get();
    }

    public function getBatchesWithPendingRejectionsCountProperty(): int
    {
        return $this->batches
            ->filter(fn (SelectionImportBatch $batch): bool => (int) ($batch->pending_rejection_emails_count ?? 0) > 0)
            ->count();
    }

    public function getSelectedBatchProperty(): ?SelectionImportBatch
    {
        if ($this->selectedBatchId === null) {
            return null;
        }

        $tenant = $this->getActiveTenant();
        if (! $tenant) {
            return null;
        }

        return SelectionImportBatch::query()
            ->where('sae_id', $tenant->id)
            ->with([
                'program:id,name',
                'cohort:id,name',
                'importer:id,name',
                'rejectedItems.application.entrepreneur',
                'rejectedItems.application.project',
                'admittedItems.application.entrepreneur',
                'admittedItems.application.project',
            ])
            ->withCount([
                'pendingRejectionEmailItems as pending_rejection_emails_count',
                'pendingAdmissionEmailItems as pending_admission_emails_count',
            ])
            ->find($this->selectedBatchId);
    }

    public function clearUploadedFile(): void
    {
        $this->importFile = null;
        $this->uploadedFileName = null;
        $this->resetValidation('importFile');
    }

    public function downloadTemplate(): ?StreamedResponse
    {
        $cohort = $this->resolveTenantCohort($this->selectedCohortId);
        if (! $cohort) {
            Notification::make()
                ->title('Veuillez sélectionner une cohorte')
                ->body('Choisissez d\'abord une cohorte pour générer son modèle CSV pré-rempli.')
                ->warning()
                ->send();

            return null;
        }

        $csvContent = app(SelectionSpreadsheetService::class)->generateTemplateCsv($cohort);
        $fileName = 'modele-selection-'.Str::slug($cohort->name).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(
            static function () use ($csvContent): void {
                echo $csvContent;
            },
            $fileName,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ],
        );
    }

    public function analyzeFile(): void
    {
        $cohort = $this->resolveTenantCohort($this->selectedCohortId);
        if (! $cohort) {
            Notification::make()
                ->title('Cohorte requise')
                ->body('Veuillez sélectionner une cohorte appartenant à votre structure avant d\'analyser le fichier.')
                ->danger()
                ->send();

            return;
        }

        if (! $this->importFile instanceof TemporaryUploadedFile) {
            Notification::make()
                ->title('Fichier manquant')
                ->body('Veuillez déposer un fichier Excel (.xlsx) ou CSV (.csv) contenant la liste des candidats retenus.')
                ->danger()
                ->send();

            return;
        }

        $originalName = $this->importFile->getClientOriginalName();
        $extension = Str::lower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            Notification::make()
                ->title('Format de fichier non supporté')
                ->body("Le fichier « {$originalName} » n'est pas au format .xlsx ou .csv.")
                ->danger()
                ->send();

            return;
        }

        $temporaryCopyPath = null;

        try {
            $sourcePath = $this->importFile->getRealPath();
            if ($sourcePath === false || ! is_readable($sourcePath)) {
                throw new InvalidArgumentException('Impossible de lire le fichier temporaire téléversé.');
            }

            $parsePath = $sourcePath;
            if (Str::lower(pathinfo($sourcePath, PATHINFO_EXTENSION)) !== $extension) {
                $temporaryCopyPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_import_'.Str::uuid().'.'.$extension;
                if (! copy($sourcePath, $temporaryCopyPath)) {
                    throw new InvalidArgumentException('Impossible de préparer le fichier pour analyse.');
                }
                $parsePath = $temporaryCopyPath;
            }

            $rows = app(SelectionSpreadsheetService::class)->parseFile($parsePath);
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title('Erreur lors de la lecture du fichier')
                ->body($this->humanizeServiceError($exception->getMessage()))
                ->danger()
                ->send();

            return;
        } finally {
            if ($temporaryCopyPath !== null && file_exists($temporaryCopyPath)) {
                @unlink($temporaryCopyPath);
            }
        }

        if ($rows === []) {
            Notification::make()
                ->title('Fichier vide')
                ->body('Aucune ligne exploitable n\'a été détectée sous les en-têtes du fichier.')
                ->warning()
                ->send();

            return;
        }

        $this->parsedRows = $rows;
        $this->uploadedFileName = $originalName;
        $this->step = 2;

        $preview = $this->previewData;
        $matchedCount = (int) ($preview['summary']['matched_count'] ?? 0);
        $this->previewSubTab = $matchedCount > 0 ? 'matched' : 'unmatched';

        Notification::make()
            ->title('Analyse terminée')
            ->body("{$matchedCount} candidature(s) retenue(s) reconnue(s) sur ".count($rows).' ligne(s) lue(s).')
            ->success()
            ->send();
    }

    public function backToStepOne(): void
    {
        $this->step = 1;
    }

    public function executeImportAction(): Action
    {
        return Action::make('executeImport')
            ->label('Valider et exécuter la sélection')
            ->icon('heroicon-m-check-circle')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading('Confirmer l\'exécution de la sélection')
            ->modalDescription(function (): string {
                $summary = $this->previewData['summary'] ?? [];
                $matched = (int) ($summary['matched_count'] ?? 0);
                $toReject = (int) ($summary['to_reject_count'] ?? 0);

                $parts = [
                    "{$matched} candidat(s) seront admis et enrôlés dans la cohorte.",
                ];

                if ($this->sendAdmissionEmails) {
                    $parts[] = "Les e-mails d'admission seront mis en file d'attente immédiatement.";
                } else {
                    $parts[] = "Aucun e-mail d'admission ne sera envoyé pour le moment.";
                }

                if ($this->rejectRemaining && $toReject > 0) {
                    $parts[] = "{$toReject} candidature(s) restante(s) seront marquées comme refusées et conservées dans le lot sans envoi d'e-mail immédiat.";
                }

                return implode(' ', $parts);
            })
            ->modalSubmitActionLabel('Confirmer et exécuter')
            ->action(fn () => $this->executeImport());
    }

    public function executeImport(): void
    {
        $tenant = $this->getActiveTenant();
        $actor = auth()->user();
        $cohort = $this->resolveTenantCohort($this->selectedCohortId);

        if (! $tenant || ! $actor instanceof User || ! $cohort || $this->parsedRows === []) {
            Notification::make()
                ->title('Exécution impossible')
                ->body('Veuillez reprendre depuis l\'étape 1 avec une cohorte et un fichier valides.')
                ->danger()
                ->send();

            return;
        }

        try {
            $batch = app(SelectionImportService::class)->execute(
                sae: $tenant,
                cohort: $cohort,
                actor: $actor,
                fileName: $this->uploadedFileName ?? 'selection.csv',
                parsedRows: $this->parsedRows,
                rejectRemaining: $this->rejectRemaining,
                sendAdmissionEmails: $this->sendAdmissionEmails,
                defaultRejectionReason: $this->rejectRemaining ? $this->defaultRejectionReason : null,
            );
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title('Erreur lors de l\'exécution')
                ->body($this->humanizeServiceError($exception->getMessage()))
                ->danger()
                ->send();

            return;
        }

        $this->createdBatchId = $batch->id;
        $this->selectedBatchId = $batch->id;
        $this->step = 3;
        $this->importFile = null;

        Notification::make()
            ->title('Sélection exécutée avec succès')
            ->body("{$batch->matched_count} retenu(s) admis et {$batch->rejected_count} candidature(s) conservée(s) comme refusées.")
            ->success()
            ->send();
    }

    public function openCreatedBatchInHistory(): void
    {
        if ($this->createdBatchId !== null) {
            $this->selectedBatchId = $this->createdBatchId;
        }

        $this->batchDetailTab = 'rejected';
        $this->activeTab = 'history';
    }

    public function resetWizard(): void
    {
        $this->step = 1;
        $this->importFile = null;
        $this->uploadedFileName = null;
        $this->parsedRows = [];
        $this->sendAdmissionEmails = false;
        $this->rejectRemaining = true;
        $this->defaultRejectionReason = SelectionImportService::DEFAULT_REJECTION_REASON;
        $this->previewSubTab = 'matched';
        $this->createdBatchId = null;
        $this->activeTab = 'import';
    }

    public function selectBatch(int $batchId): void
    {
        $this->selectedBatchId = $batchId;
        $this->batchDetailTab = 'rejected';
    }

    public function exportBatchRejectedCsv(int $batchId): ?StreamedResponse
    {
        $batch = $this->resolveTenantBatch($batchId);
        if (! $batch) {
            Notification::make()
                ->title('Lot introuvable')
                ->danger()
                ->send();

            return null;
        }

        $csvContent = app(SelectionSpreadsheetService::class)->exportRejectedCsv($batch);
        $cohortSlug = Str::slug($batch->cohort?->name ?? 'cohorte');
        $fileName = "rejetes-lot-{$batch->id}-{$cohortSlug}-".now()->format('Y-m-d').'.csv';

        return response()->streamDownload(
            static function () use ($csvContent): void {
                echo $csvContent;
            },
            $fileName,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ],
        );
    }

    public function sendRejectionEmailsAction(): Action
    {
        return Action::make('sendRejectionEmails')
            ->label('Envoyer les e-mails aux rejetés')
            ->icon('heroicon-m-envelope')
            ->color('danger')
            ->modalHeading('Envoyer les e-mails de refus en arrière-plan')
            ->modalDescription(function (array $arguments): string {
                $batch = $this->resolveTenantBatch(isset($arguments['batch_id']) ? (int) $arguments['batch_id'] : null);
                $pendingCount = $batch?->pendingRejectionEmailItems()->count() ?? 0;

                return "Vous êtes sur le point de mettre en file d'attente {$pendingCount} e-mail(s) de refus. Seuls les candidats non encore notifiés recevront ce message.";
            })
            ->fillForm(function (array $arguments): array {
                $batch = $this->resolveTenantBatch(isset($arguments['batch_id']) ? (int) $arguments['batch_id'] : null);

                return [
                    'rejection_reason' => $batch?->rejection_reason ?: SelectionImportService::DEFAULT_REJECTION_REASON,
                ];
            })
            ->schema([
                Textarea::make('rejection_reason')
                    ->label('Motif de refus communiqué aux candidats')
                    ->rows(4)
                    ->required()
                    ->helperText('Ce motif sera enregistré sur le lot et sur chaque candidature refusée non encore notifiée avant l\'envoi.'),
            ])
            ->modalSubmitActionLabel('Mettre les e-mails en file d\'attente')
            ->action(function (array $data, array $arguments): void {
                $batchId = isset($arguments['batch_id']) ? (int) $arguments['batch_id'] : $this->selectedBatchId;
                if ($batchId === null) {
                    return;
                }

                $this->dispatchBatchRejectionEmails($batchId, (string) ($data['rejection_reason'] ?? ''));
            });
    }

    public function dispatchBatchRejectionEmails(int $batchId, ?string $customReason = null): int
    {
        $batch = $this->resolveTenantBatch($batchId);
        if (! $batch) {
            Notification::make()
                ->title('Lot introuvable')
                ->danger()
                ->send();

            return 0;
        }

        $queuedCount = app(SelectionImportService::class)->dispatchRejectionEmails($batch, $customReason);

        if ($queuedCount === 0) {
            Notification::make()
                ->title('Aucun e-mail en attente')
                ->body('Tous les candidats refusés de ce lot ont déjà été notifiés.')
                ->info()
                ->send();

            return 0;
        }

        Notification::make()
            ->title('Envoi des e-mails de refus programmé')
            ->body("{$queuedCount} e-mail(s) de refus ont été mis en file d'attente pour envoi en arrière-plan.")
            ->success()
            ->send();

        return $queuedCount;
    }

    public function formatStatusLabel(?string $statusValue): string
    {
        if ($statusValue === null || $statusValue === '') {
            return '—';
        }

        return ApplicationStatus::tryFrom($statusValue)?->getLabel() ?? $statusValue;
    }

    public function formatStatusColor(?string $statusValue): string
    {
        if ($statusValue === null || $statusValue === '') {
            return 'gray';
        }

        $color = ApplicationStatus::tryFrom($statusValue)?->getColor();

        return is_string($color) ? $color : 'gray';
    }

    public function formatMatchedByLabel(string $matchedBy): string
    {
        return match ($matchedBy) {
            SelectionImportItem::MATCHED_BY_EMAIL => 'Email',
            SelectionImportItem::MATCHED_BY_ID => 'ID candidature',
            SelectionImportItem::MATCHED_BY_REMAINING => 'Restant cohorte',
            default => $matchedBy,
        };
    }

    private function resolveTenantCohort(?int $cohortId): ?Cohort
    {
        $tenant = $this->getActiveTenant();
        if (! $tenant || $cohortId === null) {
            return null;
        }

        return Cohort::query()
            ->where('sae_id', $tenant->id)
            ->with('program:id,name')
            ->find($cohortId);
    }

    private function resolveTenantBatch(?int $batchId): ?SelectionImportBatch
    {
        $tenant = $this->getActiveTenant();
        if (! $tenant || $batchId === null) {
            return null;
        }

        return SelectionImportBatch::query()
            ->where('sae_id', $tenant->id)
            ->with('cohort:id,name')
            ->find($batchId);
    }

    private function humanizeServiceError(string $message): string
    {
        if (str_contains($message, ': ')) {
            return trim((string) Str::after($message, ': '));
        }

        return $message;
    }
}
