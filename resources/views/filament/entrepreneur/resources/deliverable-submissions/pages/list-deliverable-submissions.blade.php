@php
    use App\Enums\DeliverableSubmissionStatus;
    use App\Filament\Entrepreneur\Resources\Applications\ApplicationResource;
    use App\Services\EntrepreneurDeliverableRoadmapService;

    $enrollments = $this->activeEnrollments;
    $selectedEnrollment = $this->selectedEnrollment;
    $roadmap = $this->roadmap;
    $summary = $roadmap['summary'] ?? null;
    $phases = $roadmap['phases'] ?? [];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Barre d'onglets : Parcours par phase / Historique complet --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-gray-200 dark:border-white/10 pb-3">
            <div class="inline-flex items-center gap-1 rounded-xl bg-gray-100 dark:bg-white/5 p-1 self-start">
                <button
                    type="button"
                    wire:click="setViewMode('roadmap')"
                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $viewMode === 'roadmap' ? 'bg-white dark:bg-gray-800 text-primary-600 dark:text-primary-400 shadow-xs ring-1 ring-gray-950/5 dark:ring-white/10' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white' }}"
                >
                    <x-heroicon-m-map class="w-4 h-4 shrink-0" />
                    <span>Parcours par phase</span>
                </button>

                <button
                    type="button"
                    wire:click="setViewMode('history')"
                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $viewMode === 'history' ? 'bg-white dark:bg-gray-800 text-primary-600 dark:text-primary-400 shadow-xs ring-1 ring-gray-950/5 dark:ring-white/10' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white' }}"
                >
                    <x-heroicon-m-table-cells class="w-4 h-4 shrink-0" />
                    <span>Historique complet</span>
                </button>
            </div>

            @if ($viewMode === 'roadmap' && $enrollments->count() > 1)
                <div class="flex items-center gap-2">
                    <label for="cohort-enrollment-selector" class="text-xs font-semibold text-gray-600 dark:text-gray-400 shrink-0">
                        Cohorte active :
                    </label>
                    <select
                        id="cohort-enrollment-selector"
                        wire:model.live="selectedEnrollmentId"
                        class="rounded-lg border border-gray-300 dark:border-white/15 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white focus:border-primary-500 focus:ring-primary-500"
                    >
                        @foreach ($enrollments as $enrollmentOption)
                            <option value="{{ $enrollmentOption->id }}">
                                {{ $enrollmentOption->cohort?->name ?? 'Cohorte' }}
                                @if ($enrollmentOption->cohort?->program?->name)
                                    — {{ $enrollmentOption->cohort->program->name }}
                                @endif
                                @if ($enrollmentOption->project?->name)
                                    ({{ $enrollmentOption->project->name }})
                                @endif
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @if ($viewMode === 'roadmap')
            @if (! $selectedEnrollment)
                {{-- État vide pédagogique : aucune inscription en cohorte --}}
                <x-filament::section>
                    <div class="flex flex-col items-center justify-center text-center py-10 px-4 max-w-xl mx-auto space-y-4">
                        <div class="flex items-center justify-center w-14 h-14 rounded-2xl bg-primary-50 dark:bg-primary-500/15 text-primary-600 dark:text-primary-400">
                            <x-heroicon-o-academic-cap class="w-8 h-8" />
                        </div>

                        <div class="space-y-1.5">
                            <h2 class="text-lg font-bold text-gray-950 dark:text-white">
                                Vous n'êtes inscrit(e) dans aucune cohorte active pour le moment
                            </h2>
                            <p class="text-sm text-gray-600 dark:text-gray-400 leading-relaxed">
                                Vos livrables apparaîtront automatiquement ici dès votre intégration dans une cohorte d'accompagnement.
                                Vous pouvez suivre l'avancement de vos candidatures ou découvrir les programmes ouverts.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                            <a
                                href="{{ ApplicationResource::getUrl() }}"
                                class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-500 transition"
                            >
                                <x-heroicon-m-clipboard-document-list class="w-4 h-4 shrink-0" />
                                <span>Voir mes candidatures</span>
                            </a>

                            <a
                                href="{{ route('public.programmes') }}"
                                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 dark:border-white/15 bg-white dark:bg-gray-900 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-white/10 transition"
                            >
                                <x-heroicon-m-globe-alt class="w-4 h-4 shrink-0" />
                                <span>Découvrir les programmes</span>
                            </a>
                        </div>
                    </div>
                </x-filament::section>
            @else
                {{-- Bandeau de progression globale --}}
                <x-filament::section>
                    <div class="space-y-5">
                        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-filament::badge color="primary" icon="heroicon-m-academic-cap">
                                        {{ $selectedEnrollment->cohort?->name ?? 'Cohorte' }}
                                    </x-filament::badge>

                                    @if ($selectedEnrollment->cohort?->program?->name)
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                            {{ $selectedEnrollment->cohort->program->name }}
                                        </span>
                                    @endif

                                    @if ($selectedEnrollment->project?->name)
                                        <span class="text-xs text-gray-400 dark:text-gray-500">•</span>
                                        <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                                            Projet : {{ $selectedEnrollment->project->name }}
                                        </span>
                                    @endif
                                </div>

                                <h2 class="text-lg font-bold text-gray-950 dark:text-white">
                                    Progression de vos livrables : {{ $summary['validated'] }} / {{ $summary['total'] }} livrables validés
                                </h2>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="text-2xl font-black text-primary-600 dark:text-primary-400">
                                    {{ $summary['completionPercent'] }}%
                                </span>
                            </div>
                        </div>

                        {{-- Barre de progression --}}
                        <div class="w-full h-2.5 rounded-full bg-gray-200 dark:bg-white/10 overflow-hidden">
                            <div
                                class="h-full rounded-full bg-primary-600 dark:bg-primary-500 transition-all duration-300"
                                style="width: {{ $summary['completionPercent'] }}%"
                            ></div>
                        </div>

                        {{-- Compteurs détaillés --}}
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                            <div class="rounded-xl border border-gray-200 dark:border-white/10 bg-gray-50/70 dark:bg-white/5 p-3">
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">À déposer</p>
                                <p class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ $summary['pending'] }}</p>
                            </div>

                            <div class="rounded-xl border border-blue-200/70 dark:border-blue-500/20 bg-blue-50/60 dark:bg-blue-500/10 p-3">
                                <p class="text-xs font-medium text-blue-700 dark:text-blue-300">Soumis / En évaluation</p>
                                <p class="mt-1 text-xl font-bold text-blue-900 dark:text-blue-100">{{ $summary['submitted'] }}</p>
                            </div>

                            <div class="rounded-xl border border-amber-200/70 dark:border-amber-500/20 bg-amber-50/60 dark:bg-amber-500/10 p-3">
                                <p class="text-xs font-medium text-amber-700 dark:text-amber-300">Correction demandée</p>
                                <p class="mt-1 text-xl font-bold text-amber-900 dark:text-amber-100">{{ $summary['needsRevision'] }}</p>
                            </div>

                            <div class="rounded-xl border border-emerald-200/70 dark:border-emerald-500/20 bg-emerald-50/60 dark:bg-emerald-500/10 p-3">
                                <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Validés</p>
                                <p class="mt-1 text-xl font-bold text-emerald-900 dark:text-emerald-100">{{ $summary['validated'] }}</p>
                            </div>
                        </div>
                    </div>
                </x-filament::section>

                @if ($phases === [])
                    <x-filament::section>
                        <div class="py-8 text-center space-y-2">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                Aucun livrable n'est encore configuré pour ce programme.
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Votre structure d'accompagnement publiera prochainement les livrables attendus pour votre cohorte.
                            </p>
                        </div>
                    </x-filament::section>
                @else
                    {{-- Sections par phase de cohorte --}}
                    <div class="space-y-6">
                        @foreach ($phases as $phaseSection)
                            <x-filament::section>
                                <div class="space-y-4">
                                    {{-- En-tête de phase --}}
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-gray-200 dark:border-white/10">
                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h3 class="text-base font-bold text-gray-950 dark:text-white">
                                                    {{ $phaseSection['name'] }}
                                                </h3>

                                                @if ($phaseSection['status'])
                                                    <x-filament::badge :color="$phaseSection['status']->getColor()">
                                                        {{ $phaseSection['status']->getLabel() }}
                                                    </x-filament::badge>
                                                @endif
                                            </div>

                                            @if ($phaseSection['startsOn'] || $phaseSection['endsOn'])
                                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                                    @if ($phaseSection['startsOn'] && $phaseSection['endsOn'])
                                                        Du {{ $phaseSection['startsOn']->format('d/m/Y') }} au {{ $phaseSection['endsOn']->format('d/m/Y') }}
                                                    @elseif ($phaseSection['startsOn'])
                                                        À partir du {{ $phaseSection['startsOn']->format('d/m/Y') }}
                                                    @else
                                                        Jusqu'au {{ $phaseSection['endsOn']->format('d/m/Y') }}
                                                    @endif
                                                </p>
                                            @endif
                                        </div>

                                        <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 dark:text-gray-300 shrink-0">
                                            <span>{{ $phaseSection['progress']['validated'] }} / {{ $phaseSection['progress']['total'] }} validés</span>
                                            <span class="text-gray-400 dark:text-gray-500">•</span>
                                            <span class="text-primary-600 dark:text-primary-400">{{ $phaseSection['progress']['completionPercent'] }}%</span>
                                        </div>
                                    </div>

                                    {{-- Liste des cartes de livrables --}}
                                    <div class="grid grid-cols-1 gap-4">
                                        @foreach ($phaseSection['deliverables'] as $deliverable)
                                            @php
                                                /** @var \App\Models\DeliverableDefinition $definition */
                                                $definition = $deliverable['definition'];
                                                /** @var \App\Models\DeliverableSubmission|null $latestSubmission */
                                                $latestSubmission = $deliverable['latestSubmission'];
                                                $latestEvaluation = $deliverable['latestEvaluation'];
                                                $currentStatus = $deliverable['currentStatus'];

                                                $isVirtualPending = $currentStatus === EntrepreneurDeliverableRoadmapService::VIRTUAL_STATUS_PENDING;
                                                $statusLabel = $isVirtualPending
                                                    ? 'À déposer'
                                                    : ($currentStatus instanceof DeliverableSubmissionStatus ? $currentStatus->getLabel() : (string) $currentStatus);
                                                $statusColor = $isVirtualPending
                                                    ? 'gray'
                                                    : ($currentStatus instanceof DeliverableSubmissionStatus ? $currentStatus->getColor() : 'gray');

                                                $hasDetails = filled($definition->description) || filled($definition->instructions);
                                                $isRevisionAlert = $currentStatus === DeliverableSubmissionStatus::CORRECTION_DEMANDEE
                                                    || $currentStatus === DeliverableSubmissionStatus::REJETEE;
                                            @endphp

                                            <div class="rounded-xl border {{ $isRevisionAlert ? 'border-amber-300 dark:border-amber-500/40 bg-amber-50/30 dark:bg-amber-500/5' : 'border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900/60' }} p-4 sm:p-5 space-y-4">
                                                {{-- En-tête de la carte --}}
                                                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
                                                    <div class="space-y-2 min-w-0">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <h4 class="text-sm sm:text-base font-bold text-gray-950 dark:text-white">
                                                                {{ $definition->name }}
                                                            </h4>

                                                            <x-filament::badge :color="$definition->is_required ? 'danger' : 'gray'" size="sm">
                                                                {{ $definition->is_required ? 'Obligatoire' : 'Optionnel' }}
                                                            </x-filament::badge>

                                                            <x-filament::badge :color="$statusColor" size="sm">
                                                                {{ $statusLabel }}
                                                            </x-filament::badge>

                                                            @if ($latestSubmission)
                                                                <x-filament::badge color="gray" size="sm">
                                                                    v{{ $latestSubmission->version }}
                                                                </x-filament::badge>
                                                            @endif

                                                            @if ($deliverable['isLate'])
                                                                <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle" size="sm">
                                                                    En retard
                                                                </x-filament::badge>
                                                            @endif
                                                        </div>

                                                        {{-- Métadonnées : échéance, tentatives, dernier dépôt --}}
                                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                                                            @if ($definition->deadline)
                                                                <span class="inline-flex items-center gap-1 {{ $deliverable['isDeadlinePassed'] && ! $deliverable['isValidated'] ? 'text-danger-600 dark:text-danger-400 font-semibold' : '' }}">
                                                                    <x-heroicon-m-calendar-days class="w-3.5 h-3.5 shrink-0" />
                                                                    <span>Échéance : {{ $definition->deadline->format('d/m/Y H:i') }}</span>
                                                                </span>
                                                            @endif

                                                            @if ($deliverable['maxAttempts'] !== null)
                                                                <span class="inline-flex items-center gap-1">
                                                                    <x-heroicon-m-arrow-path class="w-3.5 h-3.5 shrink-0" />
                                                                    <span>{{ $deliverable['attemptsUsed'] }} / {{ $deliverable['maxAttempts'] }} tentative(s)</span>
                                                                </span>
                                                            @endif

                                                            @if ($latestSubmission?->submitted_at)
                                                                <span class="inline-flex items-center gap-1">
                                                                    <x-heroicon-m-clock class="w-3.5 h-3.5 shrink-0" />
                                                                    <span>Dernier dépôt : {{ $latestSubmission->submitted_at->format('d/m/Y à H:i') }}</span>
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    {{-- Boutons d'action --}}
                                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                                        @if ($deliverable['canSubmit'])
                                                            <x-filament::button
                                                                type="button"
                                                                size="sm"
                                                                :color="$isRevisionAlert ? 'warning' : 'primary'"
                                                                icon="heroicon-m-arrow-up-tray"
                                                                wire:click="mountAction('submitDeliverable', { definition: {{ $definition->id }} })"
                                                            >
                                                                {{ $deliverable['nextVersion'] > 1 ? 'Déposer la v'.$deliverable['nextVersion'] : 'Déposer' }}
                                                            </x-filament::button>
                                                        @elseif ($deliverable['isValidated'])
                                                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                                                                <x-heroicon-m-lock-closed class="w-3.5 h-3.5 shrink-0" />
                                                                <span>Validé</span>
                                                            </span>
                                                        @elseif ($deliverable['isMaxAttemptsReached'])
                                                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-gray-100 dark:bg-white/5 px-3 py-1.5 text-xs font-semibold text-gray-600 dark:text-gray-400 border border-gray-200 dark:border-white/10">
                                                                <x-heroicon-m-no-symbol class="w-3.5 h-3.5 shrink-0" />
                                                                <span>Nombre maximal de tentatives atteint</span>
                                                            </span>
                                                        @endif

                                                        @if ($latestSubmission && filled($latestSubmission->file_path))
                                                            <a
                                                                href="{{ asset('storage/'.$latestSubmission->file_path) }}"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-white/15 bg-white dark:bg-gray-900 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-white/10 transition"
                                                            >
                                                                <x-heroicon-m-arrow-down-tray class="w-3.5 h-3.5 shrink-0" />
                                                                <span>Télécharger</span>
                                                            </a>
                                                        @endif

                                                        @if ($deliverable['attemptsUsed'] > 0)
                                                            <x-filament::button
                                                                type="button"
                                                                size="sm"
                                                                color="gray"
                                                                outlined
                                                                icon="heroicon-m-clock"
                                                                wire:click="mountAction('viewHistory', { definition: {{ $definition->id }} })"
                                                            >
                                                                Historique ({{ $deliverable['attemptsUsed'] }})
                                                            </x-filament::button>
                                                        @endif
                                                    </div>
                                                </div>

                                                {{-- Consignes / Description dépliables (Alpine.js) --}}
                                                @if ($hasDetails)
                                                    <div x-data="{ open: false }" class="pt-1">
                                                        <button
                                                            type="button"
                                                            x-on:click="open = !open"
                                                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline"
                                                        >
                                                            <x-heroicon-m-information-circle class="w-4 h-4 shrink-0" />
                                                            <span x-text="open ? 'Masquer les consignes' : 'Voir la description et les consignes'"></span>
                                                        </button>

                                                        <div
                                                            x-show="open"
                                                            x-cloak
                                                            class="mt-2 rounded-lg border border-gray-200 dark:border-white/10 bg-gray-50 dark:bg-white/5 p-3 space-y-2 text-xs text-gray-700 dark:text-gray-300 leading-relaxed"
                                                        >
                                                            @if (filled($definition->description))
                                                                <div>
                                                                    <p class="font-semibold text-gray-900 dark:text-white mb-0.5">Description</p>
                                                                    <p>{{ $definition->description }}</p>
                                                                </div>
                                                            @endif

                                                            @if (filled($definition->instructions))
                                                                <div>
                                                                    <p class="font-semibold text-gray-900 dark:text-white mb-0.5">Consignes attendues</p>
                                                                    <p class="whitespace-pre-line">{{ $definition->instructions }}</p>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endif

                                                {{-- Encart Note & retour du coach --}}
                                                @if ($latestEvaluation)
                                                    <div class="rounded-xl border {{ $isRevisionAlert ? 'border-amber-300 dark:border-amber-500/40 bg-amber-50 dark:bg-amber-500/10' : 'border-emerald-200 dark:border-emerald-500/30 bg-emerald-50/60 dark:bg-emerald-500/10' }} p-3.5 space-y-1.5">
                                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                                            <div class="flex items-center gap-1.5 text-xs font-bold {{ $isRevisionAlert ? 'text-amber-900 dark:text-amber-200' : 'text-emerald-900 dark:text-emerald-200' }}">
                                                                <x-heroicon-m-chat-bubble-left-ellipsis class="w-4 h-4 shrink-0" />
                                                                <span>
                                                                    Retour du coach
                                                                    @if ($latestEvaluation->evaluator?->name)
                                                                        ({{ $latestEvaluation->evaluator->name }})
                                                                    @endif
                                                                </span>
                                                            </div>

                                                            <div class="flex items-center gap-2 text-xs">
                                                                @if ($latestEvaluation->score !== null)
                                                                    <x-filament::badge :color="$isRevisionAlert ? 'warning' : 'success'" size="sm">
                                                                        Note : {{ rtrim(rtrim(number_format((float) $latestEvaluation->score, 2, '.', ''), '0'), '.') }} / {{ $definition->max_score ?? 100 }}
                                                                    </x-filament::badge>
                                                                @endif

                                                                @if ($latestEvaluation->evaluated_at)
                                                                    <span class="{{ $isRevisionAlert ? 'text-amber-800/80 dark:text-amber-300/80' : 'text-emerald-800/80 dark:text-emerald-300/80' }}">
                                                                        {{ $latestEvaluation->evaluated_at->format('d/m/Y') }}
                                                                    </span>
                                                                @endif
                                                            </div>
                                                        </div>

                                                        @if (filled($latestEvaluation->feedback))
                                                            <p class="text-xs {{ $isRevisionAlert ? 'text-amber-950 dark:text-amber-100' : 'text-emerald-950 dark:text-emerald-100' }} leading-relaxed">
                                                                {{ $latestEvaluation->feedback }}
                                                            </p>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </x-filament::section>
                        @endforeach
                    </div>
                @endif
            @endif

            {{-- Modales des actions Filament (submitDeliverable, viewHistory) en mode Parcours --}}
            <x-filament-actions::modals />
        @else
            {{-- Onglet 2 : Tableau Filament classique (inclut ses propres modales) --}}
            {{ $this->table }}
        @endif
    </div>
</x-filament-panels::page>
