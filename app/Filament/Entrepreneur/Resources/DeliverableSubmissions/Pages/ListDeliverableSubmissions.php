<?php

namespace App\Filament\Entrepreneur\Resources\DeliverableSubmissions\Pages;

use App\Exceptions\DeliverableSubmissionException;
use App\Filament\Entrepreneur\Resources\DeliverableSubmissions\DeliverableSubmissionResource;
use App\Models\DeliverableDefinition;
use App\Models\Enrollment;
use App\Models\Entrepreneur;
use App\Services\EntrepreneurDeliverableRoadmapService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

class ListDeliverableSubmissions extends ListRecords
{
    protected static string $resource = DeliverableSubmissionResource::class;

    protected string $view = 'filament.entrepreneur.resources.deliverable-submissions.pages.list-deliverable-submissions';

    #[Url(as: 'view')]
    public string $viewMode = 'roadmap';

    public ?int $selectedEnrollmentId = null;

    public function mount(): void
    {
        parent::mount();

        $enrollments = $this->getActiveEnrollmentsProperty();

        if ($this->selectedEnrollmentId === null && $enrollments->isNotEmpty()) {
            $this->selectedEnrollmentId = (int) $enrollments->first()->id;
        }
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function setViewMode(string $mode): void
    {
        if (! in_array($mode, ['roadmap', 'history'], true)) {
            return;
        }

        $this->viewMode = $mode;
    }

    /**
     * @return Collection<int, Enrollment>
     */
    public function getActiveEnrollmentsProperty(): Collection
    {
        $entrepreneur = $this->resolveEntrepreneur();

        if (! $entrepreneur) {
            return collect();
        }

        $saeId = Filament::hasTenancy() ? Filament::getTenant()?->getKey() : null;

        return app(EntrepreneurDeliverableRoadmapService::class)
            ->getActiveEnrollments($entrepreneur, $saeId !== null ? (int) $saeId : null);
    }

    public function getSelectedEnrollmentProperty(): ?Enrollment
    {
        $enrollments = $this->activeEnrollments;

        if ($enrollments->isEmpty()) {
            return null;
        }

        if ($this->selectedEnrollmentId !== null) {
            $matched = $enrollments->firstWhere('id', $this->selectedEnrollmentId);

            if ($matched instanceof Enrollment) {
                return $matched;
            }
        }

        return $enrollments->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRoadmapProperty(): ?array
    {
        $enrollment = $this->selectedEnrollment;

        if (! $enrollment) {
            return null;
        }

        return app(EntrepreneurDeliverableRoadmapService::class)
            ->buildRoadmapForEnrollment($enrollment);
    }

    public function submitDeliverableAction(): Action
    {
        return Action::make('submitDeliverable')
            ->label('Déposer un livrable')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('primary')
            ->modalWidth('xl')
            ->modalHeading(function (array $arguments): string {
                $context = $this->resolveDeliverableContext($arguments);

                if (! $context) {
                    return 'Déposer un livrable';
                }

                $versionLabel = $context['state']['nextVersion'] > 1
                    ? "v{$context['state']['nextVersion']}"
                    : 'v1';

                return "Déposer ({$versionLabel}) : {$context['definition']->name}";
            })
            ->modalDescription(function (array $arguments): ?string {
                $context = $this->resolveDeliverableContext($arguments);

                if (! $context) {
                    return null;
                }

                $parts = [];
                $definition = $context['definition'];
                $state = $context['state'];

                if ($state['maxAttempts'] !== null) {
                    $parts[] = "Tentative {$state['nextVersion']} / {$state['maxAttempts']}.";
                }

                if ($definition->deadline) {
                    $formattedDeadline = $definition->deadline->format('d/m/Y H:i');
                    $parts[] = $state['isDeadlinePassed']
                        ? "Échéance dépassée ({$formattedDeadline}) : ce dépôt sera marqué en retard."
                        : "Échéance prévue : {$formattedDeadline}.";
                }

                return $parts !== [] ? implode(' ', $parts) : null;
            })
            ->modalSubmitActionLabel(function (array $arguments): string {
                $context = $this->resolveDeliverableContext($arguments);
                $nextVersion = $context['state']['nextVersion'] ?? 1;

                return $nextVersion > 1 ? "Déposer la v{$nextVersion}" : 'Déposer le livrable';
            })
            ->fillForm(function (array $arguments): array {
                $context = $this->resolveDeliverableContext($arguments);

                if (! $context) {
                    return [];
                }

                $definition = $context['definition'];
                $nextVersion = $context['state']['nextVersion'];

                return [
                    'file_name' => "{$definition->name} - v{$nextVersion}",
                ];
            })
            ->schema(function (array $arguments): array {
                $context = $this->resolveDeliverableContext($arguments);
                $definition = $context['definition'] ?? null;
                $state = $context['state'] ?? null;

                $components = [];

                if ($state !== null && $state['isDeadlinePassed']) {
                    $components[] = Text::make('Attention : la date limite est dépassée. Votre dépôt reste autorisé mais sera signalé comme remis en retard.')
                        ->color('warning');
                }

                if ($definition && filled($definition->instructions)) {
                    $components[] = Text::make('Consignes : '.$definition->instructions)
                        ->color('gray');
                }

                $components[] = FileUpload::make('file_path')
                    ->label('Fichier du livrable (PDF, Word, Excel, Présentation...)')
                    ->disk('public')
                    ->directory('deliverables')
                    ->visibility('public')
                    ->openable()
                    ->downloadable()
                    ->required();

                $components[] = TextInput::make('file_name')
                    ->label('Titre du document (optionnel)')
                    ->placeholder('Ex : Business_Model_Canvas_v2.pdf')
                    ->maxLength(255);

                $components[] = Textarea::make('comment')
                    ->label('Commentaire pour votre coach (optionnel)')
                    ->rows(3)
                    ->placeholder('Précisez les améliorations apportées ou vos questions sur ce dépôt...');

                return $components;
            })
            ->action(function (array $data, array $arguments, EntrepreneurDeliverableRoadmapService $service): void {
                $enrollment = $this->selectedEnrollment;
                $definition = $this->resolveDefinitionFromArguments($arguments);
                $user = auth()->user();

                if (! $enrollment || ! $definition || ! $user) {
                    Notification::make()
                        ->danger()
                        ->title('Dépôt impossible')
                        ->body('Impossible d\'identifier votre inscription ou le livrable sélectionné.')
                        ->send();

                    return;
                }

                try {
                    $submission = $service->submitDeliverable(
                        enrollment: $enrollment,
                        definition: $definition,
                        submittedBy: $user,
                        filePath: (string) $data['file_path'],
                        fileName: (string) ($data['file_name'] ?? ''),
                        comment: isset($data['comment']) ? (string) $data['comment'] : null,
                    );
                } catch (DeliverableSubmissionException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Dépôt refusé')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("Livrable déposé (v{$submission->version})")
                    ->body($submission->is_late
                        ? 'Votre document a bien été enregistré (signalé en retard par rapport à l\'échéance).'
                        : 'Votre document a bien été transmis pour évaluation.')
                    ->send();
            });
    }

    public function viewHistoryAction(): Action
    {
        return Action::make('viewHistory')
            ->label('Historique')
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->modalWidth('2xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fermer')
            ->modalHeading(function (array $arguments): string {
                $definition = $this->resolveDefinitionFromArguments($arguments);

                return $definition
                    ? "Historique des dépôts : {$definition->name}"
                    : 'Historique des dépôts';
            })
            ->modalContent(function (array $arguments, EntrepreneurDeliverableRoadmapService $service): View {
                $enrollment = $this->selectedEnrollment;
                $definition = $this->resolveDefinitionFromArguments($arguments);

                $submissions = ($enrollment && $definition)
                    ? $service->getSubmissionsForDefinition($enrollment, $definition->id)
                    : collect();

                return view('filament.entrepreneur.resources.deliverable-submissions.modals.submission-history', [
                    'definition' => $definition,
                    'submissions' => $submissions,
                ]);
            });
    }

    private function resolveEntrepreneur(): ?Entrepreneur
    {
        return auth()->user()?->entrepreneurProfile;
    }

    private function resolveDefinitionFromArguments(array $arguments): ?DeliverableDefinition
    {
        $definitionId = $arguments['definition'] ?? null;

        if (! $definitionId) {
            return null;
        }

        return DeliverableDefinition::query()->find((int) $definitionId);
    }

    /**
     * @return array{enrollment: Enrollment, definition: DeliverableDefinition, state: array<string, mixed>}|null
     */
    private function resolveDeliverableContext(array $arguments): ?array
    {
        $enrollment = $this->selectedEnrollment;
        $definition = $this->resolveDefinitionFromArguments($arguments);

        if (! $enrollment || ! $definition) {
            return null;
        }

        $service = app(EntrepreneurDeliverableRoadmapService::class);
        $submissions = $service->getSubmissionsForDefinition($enrollment, $definition->id);
        $state = $service->computeDeliverableState($definition, $submissions);

        return [
            'enrollment' => $enrollment,
            'definition' => $definition,
            'state' => $state,
        ];
    }
}
