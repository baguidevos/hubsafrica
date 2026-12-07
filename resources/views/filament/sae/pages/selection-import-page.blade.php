<x-filament-panels::page>
    @php
        $cohorts = $this->cohorts;
        $selectedCohort = $this->selectedCohort;
        $previewData = $this->previewData;
        $createdBatch = $this->createdBatch;
        $batches = $this->batches;
        $selectedBatch = $this->selectedBatch;
        $pendingBatchesCount = $this->batchesWithPendingRejectionsCount;
    @endphp

    <div class="space-y-6">
        {{-- Barre d'onglets principale --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-gray-200 dark:border-white/10 pb-3">
            <nav class="flex flex-wrap items-center gap-2" aria-label="Navigation import de sélection">
                <button
                    type="button"
                    wire:click="switchTab('import')"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition cursor-pointer',
                        'bg-primary-600 text-white shadow-sm' => $activeTab === 'import',
                        'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/5' => $activeTab !== 'import',
                    ])
                >
                    <x-heroicon-m-arrow-up-tray class="size-4 shrink-0" />
                    <span>Nouvel import de sélection</span>
                </button>

                <button
                    type="button"
                    wire:click="switchTab('history')"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition cursor-pointer',
                        'bg-primary-600 text-white shadow-sm' => $activeTab === 'history',
                        'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/5' => $activeTab !== 'history',
                    ])
                >
                    <x-heroicon-m-clock class="size-4 shrink-0" />
                    <span>Historique des lots &amp; Rejetés</span>
                    @if($pendingBatchesCount > 0)
                        <span @class([
                            'inline-flex items-center justify-center rounded-full px-2 py-0.5 text-xs font-bold',
                            'bg-white/20 text-white' => $activeTab === 'history',
                            'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300' => $activeTab !== 'history',
                        ])>
                            {{ $pendingBatchesCount }}
                        </span>
                    @endif
                </button>
            </nav>

            <a
                href="{{ \App\Filament\Sae\Resources\Applications\ApplicationResource::getUrl('index') }}"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500 hover:text-primary-600 dark:text-gray-400 dark:hover:text-primary-400 transition"
            >
                <x-heroicon-m-arrow-left class="size-3.5 shrink-0" />
                <span>Retour aux candidatures</span>
            </a>
        </div>

        {{-- ===================================================================== --}}
        {{-- ONGLET 1 : ASSISTANT D'IMPORT EN 3 ÉTAPES                             --}}
        {{-- ===================================================================== --}}
        @if($activeTab === 'import')
            {{-- Stepper visuel 3 étapes --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                <ol class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @php
                        $steps = [
                            1 => ['label' => 'Fichier & Cohorte', 'desc' => 'Choisissez la cohorte et importez la liste des retenus'],
                            2 => ['label' => 'Prévisualisation & Options', 'desc' => 'Vérifiez les correspondances avant exécution'],
                            3 => ['label' => 'Confirmation & Lot créé', 'desc' => 'Récapitulatif et accès aux rejetés'],
                        ];
                    @endphp
                    @foreach($steps as $stepNumber => $stepMeta)
                        @php
                            $isCompleted = $step > $stepNumber;
                            $isCurrent = $step === $stepNumber;
                        @endphp
                        <li @class([
                            'flex items-start gap-3 rounded-lg p-3 border transition',
                            'border-primary-500/50 bg-primary-50/60 dark:border-primary-500/40 dark:bg-primary-950/30' => $isCurrent,
                            'border-emerald-200 bg-emerald-50/40 dark:border-emerald-800/50 dark:bg-emerald-950/20' => $isCompleted,
                            'border-gray-200/80 bg-gray-50/50 dark:border-white/10 dark:bg-white/5' => ! $isCurrent && ! $isCompleted,
                        ])>
                            <div @class([
                                'flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                'bg-primary-600 text-white' => $isCurrent,
                                'bg-emerald-600 text-white' => $isCompleted,
                                'bg-gray-200 text-gray-600 dark:bg-gray-800 dark:text-gray-400' => ! $isCurrent && ! $isCompleted,
                            ])>
                                @if($isCompleted)
                                    <x-heroicon-m-check class="size-4" />
                                @else
                                    {{ $stepNumber }}
                                @endif
                            </div>
                            <div class="min-w-0">
                                <p @class([
                                    'text-sm font-semibold leading-tight',
                                    'text-primary-700 dark:text-primary-300' => $isCurrent,
                                    'text-emerald-700 dark:text-emerald-300' => $isCompleted,
                                    'text-gray-600 dark:text-gray-400' => ! $isCurrent && ! $isCompleted,
                                ])>
                                    {{ $stepNumber }}. {{ $stepMeta['label'] }}
                                </p>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $stepMeta['desc'] }}
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>

            {{-- ÉTAPE 1 : COHORTE & FICHIER --}}
            @if($step === 1)
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="lg:col-span-2 space-y-6">
                        <x-filament::section>
                            <x-slot name="heading">1. Sélectionner la cohorte cible</x-slot>
                            <x-slot name="description">
                                Les candidats présents dans votre fichier seront comparés aux candidatures de cette cohorte.
                            </x-slot>

                            <div class="space-y-4">
                                <div>
                                    <label for="selection-cohort-select" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1.5">
                                        Cohorte / Promotion <span class="text-danger-600">*</span>
                                    </label>
                                    <select
                                        id="selection-cohort-select"
                                        wire:model.live="selectedCohortId"
                                        class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 shadow-xs focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-900 dark:text-white"
                                    >
                                        <option value="">— Choisir une cohorte —</option>
                                        @foreach($cohorts->groupBy(fn ($cohort) => $cohort->program?->name ?? 'Autres programmes') as $programName => $programCohorts)
                                            <optgroup label="{{ $programName }}">
                                                @foreach($programCohorts as $cohort)
                                                    <option value="{{ $cohort->id }}">
                                                        {{ $cohort->name }} — {{ $cohort->pending_applications_count }} candidature(s) en cours ({{ $cohort->total_applications_count }} au total)
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>

                                @if($selectedCohort)
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-lg border border-primary-200/80 bg-primary-50/50 p-3.5 dark:border-primary-500/30 dark:bg-primary-950/20">
                                        <div class="space-y-0.5">
                                            <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                                {{ $selectedCohort->program?->name }} — {{ $selectedCohort->name }}
                                            </p>
                                            <p class="text-xs text-gray-600 dark:text-gray-300">
                                                <strong>{{ $selectedCohort->pending_applications_count }}</strong> candidature(s) en cours d'instruction (Soumise, En examen ou Liste d'attente).
                                            </p>
                                        </div>

                                        <x-filament::button
                                            type="button"
                                            color="gray"
                                            size="sm"
                                            icon="heroicon-m-arrow-down-tray"
                                            wire:click="downloadTemplate"
                                            wire:loading.attr="disabled"
                                            wire:target="downloadTemplate"
                                        >
                                            Télécharger le modèle pré-rempli (.csv)
                                        </x-filament::button>
                                    </div>
                                @endif
                            </div>
                        </x-filament::section>

                        <x-filament::section>
                            <x-slot name="heading">2. Déposer votre fichier de candidats retenus</x-slot>
                            <x-slot name="description">
                                Importez un classeur Excel (.xlsx) ou un fichier CSV (.csv) contenant uniquement les candidats sélectionnés.
                            </x-slot>

                            <div
                                x-data="{ isDragging: false }"
                                x-on:dragover.prevent="isDragging = true"
                                x-on:dragleave.prevent="isDragging = false"
                                x-on:drop.prevent="isDragging = false; const files = $event.dataTransfer.files; if (files.length) { $refs.fileInput.files = files; $refs.fileInput.dispatchEvent(new Event('change', { bubbles: true })); }"
                                class="space-y-4"
                            >
                                <label
                                    for="selection-file-upload"
                                    :class="isDragging ? 'border-primary-500 bg-primary-50/70 dark:bg-primary-950/40' : 'border-gray-300 dark:border-white/15 bg-gray-50/60 dark:bg-white/5 hover:border-primary-400 dark:hover:border-primary-500/60'"
                                    class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-8 text-center transition cursor-pointer"
                                >
                                    <div class="flex size-12 items-center justify-center rounded-full bg-primary-100 text-primary-600 dark:bg-primary-500/15 dark:text-primary-400 mb-3">
                                        <x-heroicon-o-document-arrow-up class="size-6" />
                                    </div>
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                        Glissez-déposez votre fichier ici, ou cliquez pour parcourir
                                    </p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Formats acceptés : <strong>.xlsx</strong> (Excel) ou <strong>.csv</strong> (UTF-8, séparateur ; ou ,)
                                    </p>

                                    <input
                                        id="selection-file-upload"
                                        x-ref="fileInput"
                                        type="file"
                                        wire:model="importFile"
                                        accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                        class="sr-only"
                                    />
                                </label>

                                {{-- Indicateur de téléversement --}}
                                <div wire:loading wire:target="importFile" class="flex items-center gap-2 text-xs font-medium text-primary-600 dark:text-primary-400">
                                    <x-filament::loading-indicator class="size-4" />
                                    <span>Chargement du fichier en cours…</span>
                                </div>

                                {{-- Fichier sélectionné --}}
                                @if($importFile)
                                    <div class="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50/60 px-4 py-3 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <x-heroicon-m-document-check class="size-5 text-emerald-600 dark:text-emerald-400 shrink-0" />
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                                    {{ $importFile->getClientOriginalName() }}
                                                </p>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                                    Prêt pour l'analyse
                                                </p>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            wire:click="clearUploadedFile"
                                            class="text-xs font-semibold text-gray-500 hover:text-danger-600 dark:text-gray-400 dark:hover:text-danger-400 transition cursor-pointer"
                                        >
                                            Retirer
                                        </button>
                                    </div>
                                @endif

                                <div class="flex items-center justify-end pt-2">
                                    <x-filament::button
                                        type="button"
                                        color="primary"
                                        icon="heroicon-m-magnifying-glass"
                                        wire:click="analyzeFile"
                                        wire:loading.attr="disabled"
                                        wire:target="analyzeFile,importFile"
                                        :disabled="! $selectedCohortId || ! $importFile"
                                    >
                                        <span wire:loading.remove wire:target="analyzeFile">Analyser le fichier</span>
                                        <span wire:loading wire:target="analyzeFile">Analyse en cours…</span>
                                    </x-filament::button>
                                </div>
                            </div>
                        </x-filament::section>
                    </div>

                    {{-- Encart pédagogique latéral --}}
                    <div class="space-y-4">
                        <x-filament::section>
                            <x-slot name="heading">Colonnes reconnues</x-slot>

                            <div class="space-y-3 text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                                <p>
                                    Votre fichier doit contenir au moins une colonne d'identification parmi les suivantes (les majuscules et accents sont ignorés) :
                                </p>

                                <ul class="space-y-2.5">
                                    <li class="flex items-start gap-2">
                                        <x-heroicon-m-check-circle class="size-4 text-emerald-500 shrink-0 mt-0.5" />
                                        <div>
                                            <strong class="text-gray-900 dark:text-white">Email</strong>
                                            <span class="block text-gray-500 dark:text-gray-400">Ex : <code class="text-[11px]">email</code>, <code class="text-[11px]">adresse_email</code>, <code class="text-[11px]">mail</code></span>
                                        </div>
                                    </li>
                                    <li class="flex items-start gap-2">
                                        <x-heroicon-m-check-circle class="size-4 text-emerald-500 shrink-0 mt-0.5" />
                                        <div>
                                            <strong class="text-gray-900 dark:text-white">ID candidature</strong>
                                            <span class="block text-gray-500 dark:text-gray-400">Ex : <code class="text-[11px]">id_candidature</code>, <code class="text-[11px]">id</code>, <code class="text-[11px]">reference</code></span>
                                        </div>
                                    </li>
                                    <li class="flex items-start gap-2">
                                        <x-heroicon-m-plus-circle class="size-4 text-primary-500 shrink-0 mt-0.5" />
                                        <div>
                                            <strong class="text-gray-900 dark:text-white">Note (optionnel)</strong>
                                            <span class="block text-gray-500 dark:text-gray-400">Ex : <code class="text-[11px]">note</code>, <code class="text-[11px]">score</code>, <code class="text-[11px]">note_jury</code></span>
                                        </div>
                                    </li>
                                    <li class="flex items-start gap-2">
                                        <x-heroicon-m-plus-circle class="size-4 text-primary-500 shrink-0 mt-0.5" />
                                        <div>
                                            <strong class="text-gray-900 dark:text-white">Commentaire (optionnel)</strong>
                                            <span class="block text-gray-500 dark:text-gray-400">Ex : <code class="text-[11px]">commentaire</code>, <code class="text-[11px]">avis</code>, <code class="text-[11px]">observation</code></span>
                                        </div>
                                    </li>
                                </ul>

                                <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/30 dark:text-amber-200">
                                    <p class="font-semibold mb-1">Rejet différé sans risque</p>
                                    <p>
                                        Aucun e-mail de refus n'est envoyé lors de l'import. Vous pourrez relire, exporter et notifier les candidats non retenus plus tard depuis l'onglet <strong>Historique</strong>.
                                    </p>
                                </div>
                            </div>
                        </x-filament::section>
                    </div>
                </div>
            @endif

            {{-- ÉTAPE 2 : PRÉVISUALISATION & OPTIONS --}}
            @if($step === 2 && $previewData)
                @php
                    $summary = $previewData['summary'];
                    $cohortMismatch = $previewData['cohort_mismatch'] ?? null;
                @endphp

                <div class="space-y-6">
                    {{-- Contexte fichier analysé --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-gray-900">
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <x-filament::badge color="primary" icon="heroicon-m-academic-cap">
                                {{ $selectedCohort?->program?->name }} — {{ $selectedCohort?->name }}
                            </x-filament::badge>
                            <span class="text-gray-500 dark:text-gray-400">
                                Fichier : <strong class="text-gray-900 dark:text-white">{{ $uploadedFileName }}</strong>
                                ({{ $summary['total_file_rows'] }} ligne(s))
                            </span>
                        </div>
                        <button
                            type="button"
                            wire:click="backToStepOne"
                            class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400 cursor-pointer"
                        >
                            Changer de fichier
                        </button>
                    </div>

                    @if($cohortMismatch && ($cohortMismatch['has_mismatch'] ?? false))
                        <div class="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-200">
                            <x-heroicon-m-exclamation-triangle class="size-5 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" />
                            <div class="space-y-1 text-xs leading-relaxed">
                                <p class="text-sm font-semibold">
                                    Incohérence de cohorte détectée dans le fichier importé
                                </p>
                                <p>
                                    <strong>{{ $cohortMismatch['mismatched_rows_count'] }}</strong> ligne(s) du fichier mentionnent une autre cohorte
                                    (<strong>{{ implode(', ', $cohortMismatch['detected_cohorts']) }}</strong>)
                                    alors que vous avez sélectionné <strong>{{ $cohortMismatch['target_cohort_name'] }}</strong>.
                                    Vérifiez que vous importez bien le bon fichier avant de valider.
                                </p>
                            </div>
                        </div>
                    @endif

                    {{-- 4 cartes KPI colorées --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Retenus reconnus</span>
                                <x-heroicon-m-check-badge class="size-5 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <p class="mt-2 text-3xl font-bold text-emerald-900 dark:text-emerald-100">
                                {{ $summary['matched_count'] }}
                            </p>
                            <p class="mt-1 text-xs text-emerald-700/80 dark:text-emerald-300/80">
                                Seront admis et enrôlés dans la cohorte
                            </p>
                        </div>

                        <div class="rounded-xl border border-rose-200 bg-rose-50/60 p-4 dark:border-rose-800/60 dark:bg-rose-950/30">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-rose-700 dark:text-rose-300">Restants à rejeter</span>
                                <x-heroicon-m-x-circle class="size-5 text-rose-600 dark:text-rose-400" />
                            </div>
                            <p class="mt-2 text-3xl font-bold text-rose-900 dark:text-rose-100">
                                {{ $summary['to_reject_count'] }}
                            </p>
                            <p class="mt-1 text-xs text-rose-700/80 dark:text-rose-300/80">
                                {{ $rejectRemaining ? 'Conservés dans le lot (sans e-mail immédiat)' : 'Option désactivée : aucun rejet automatique' }}
                            </p>
                        </div>

                        <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-4 dark:border-sky-800/60 dark:bg-sky-950/30">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-300">Déjà décidés préservés</span>
                                <x-heroicon-m-shield-check class="size-5 text-sky-600 dark:text-sky-400" />
                            </div>
                            <p class="mt-2 text-3xl font-bold text-sky-900 dark:text-sky-100">
                                {{ $summary['skipped_count'] }}
                            </p>
                            <p class="mt-1 text-xs text-sky-700/80 dark:text-sky-300/80">
                                Déjà acceptées ou retirées (non modifiées)
                            </p>
                        </div>

                        <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-800/60 dark:bg-amber-950/30">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">Lignes non reconnues</span>
                                <x-heroicon-m-exclamation-triangle class="size-5 text-amber-600 dark:text-amber-400" />
                            </div>
                            <p class="mt-2 text-3xl font-bold text-amber-900 dark:text-amber-100">
                                {{ $summary['unmatched_count'] }}
                            </p>
                            <p class="mt-1 text-xs text-amber-700/80 dark:text-amber-300/80">
                                Aucune correspondance dans cette cohorte
                            </p>
                        </div>
                    </div>

                    {{-- Tableaux d'aperçu avec sous-onglets --}}
                    <x-filament::section>
                        <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 dark:border-white/10 pb-3 mb-4">
                            <button
                                type="button"
                                wire:click="$set('previewSubTab', 'matched')"
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                    'bg-emerald-600 text-white' => $previewSubTab === 'matched',
                                    'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $previewSubTab !== 'matched',
                                ])
                            >
                                <span>Retenus ({{ $summary['matched_count'] }})</span>
                            </button>

                            <button
                                type="button"
                                wire:click="$set('previewSubTab', 'to_reject')"
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                    'bg-rose-600 text-white' => $previewSubTab === 'to_reject',
                                    'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $previewSubTab !== 'to_reject',
                                ])
                            >
                                <span>À rejeter ({{ $summary['to_reject_count'] }})</span>
                            </button>

                            <button
                                type="button"
                                wire:click="$set('previewSubTab', 'skipped')"
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                    'bg-sky-600 text-white' => $previewSubTab === 'skipped',
                                    'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $previewSubTab !== 'skipped',
                                ])
                            >
                                <span>Déjà décidés ({{ $summary['skipped_count'] }})</span>
                            </button>

                            <button
                                type="button"
                                wire:click="$set('previewSubTab', 'unmatched')"
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                    'bg-amber-600 text-white' => $previewSubTab === 'unmatched',
                                    'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $previewSubTab !== 'unmatched',
                                ])
                            >
                                <span>Non reconnus ({{ $summary['unmatched_count'] }})</span>
                            </button>
                        </div>

                        {{-- Tableau Retenus --}}
                        @if($previewSubTab === 'matched')
                            @if($previewData['matched'] === [])
                                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Aucune candidature reconnue dans le fichier pour cette cohorte.
                                </p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                            <tr>
                                                <th class="py-2.5 pr-4 font-semibold">Entrepreneur</th>
                                                <th class="py-2.5 pr-4 font-semibold">Projet</th>
                                                <th class="py-2.5 pr-4 font-semibold">Email</th>
                                                <th class="py-2.5 pr-4 font-semibold">Statut actuel</th>
                                                <th class="py-2.5 pr-4 font-semibold">Correspondance</th>
                                                <th class="py-2.5 font-semibold">Note / Avis</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                            @foreach($previewData['matched'] as $entry)
                                                @php
                                                    $app = $entry['application'];
                                                @endphp
                                                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                    <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                                                        {{ $app->entrepreneur?->full_name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-gray-700 dark:text-gray-300">
                                                        {{ $app->project?->name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-400">
                                                        {{ $app->entrepreneur?->email ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4">
                                                        <x-filament::badge :color="$this->formatStatusColor($entry['previous_status'])">
                                                            {{ $this->formatStatusLabel($entry['previous_status']) }}
                                                        </x-filament::badge>
                                                    </td>
                                                    <td class="py-2.5 pr-4">
                                                        <x-filament::badge color="info">
                                                            {{ $this->formatMatchedByLabel($entry['matched_by']) }}
                                                        </x-filament::badge>
                                                    </td>
                                                    <td class="py-2.5 text-xs text-gray-600 dark:text-gray-400">
                                                        @if($entry['score'] !== null)
                                                            <span class="font-semibold text-gray-900 dark:text-white">{{ $entry['score'] }}/100</span>
                                                        @endif
                                                        @if($entry['comment'])
                                                            <span class="block truncate max-w-xs" title="{{ $entry['comment'] }}">{{ $entry['comment'] }}</span>
                                                        @endif
                                                        @if($entry['score'] === null && ! $entry['comment'])
                                                            <span>—</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif

                        {{-- Tableau À rejeter --}}
                        @if($previewSubTab === 'to_reject')
                            @if($previewData['to_reject'] === [])
                                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    {{ $rejectRemaining ? 'Aucune autre candidature en cours à rejeter dans cette cohorte.' : 'Le rejet automatique des candidatures restantes est désactivé.' }}
                                </p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                            <tr>
                                                <th class="py-2.5 pr-4 font-semibold">Entrepreneur</th>
                                                <th class="py-2.5 pr-4 font-semibold">Projet</th>
                                                <th class="py-2.5 pr-4 font-semibold">Email</th>
                                                <th class="py-2.5 font-semibold">Statut actuel</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                            @foreach($previewData['to_reject'] as $entry)
                                                @php
                                                    $app = $entry['application'];
                                                @endphp
                                                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                    <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                                                        {{ $app->entrepreneur?->full_name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-gray-700 dark:text-gray-300">
                                                        {{ $app->project?->name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-400">
                                                        {{ $app->entrepreneur?->email ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5">
                                                        <x-filament::badge :color="$this->formatStatusColor($entry['previous_status'])">
                                                            {{ $this->formatStatusLabel($entry['previous_status']) }}
                                                        </x-filament::badge>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif

                        {{-- Tableau Déjà décidés préservés --}}
                        @if($previewSubTab === 'skipped')
                            @if($previewData['skipped_already_decided'] === [])
                                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Aucune candidature déjà acceptée ou retirée en dehors de votre sélection.
                                </p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                            <tr>
                                                <th class="py-2.5 pr-4 font-semibold">Entrepreneur</th>
                                                <th class="py-2.5 pr-4 font-semibold">Projet</th>
                                                <th class="py-2.5 pr-4 font-semibold">Email</th>
                                                <th class="py-2.5 font-semibold">Statut préservé</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                            @foreach($previewData['skipped_already_decided'] as $entry)
                                                @php
                                                    $app = $entry['application'];
                                                @endphp
                                                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                    <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                                                        {{ $app->entrepreneur?->full_name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-gray-700 dark:text-gray-300">
                                                        {{ $app->project?->name ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-400">
                                                        {{ $app->entrepreneur?->email ?: '—' }}
                                                    </td>
                                                    <td class="py-2.5">
                                                        <x-filament::badge :color="$this->formatStatusColor($entry['previous_status'])">
                                                            {{ $this->formatStatusLabel($entry['previous_status']) }}
                                                        </x-filament::badge>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif

                        {{-- Tableau Lignes non reconnues --}}
                        @if($previewSubTab === 'unmatched')
                            @if($previewData['unmatched'] === [])
                                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Toutes les lignes de votre fichier ont été reconnues.
                                </p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                            <tr>
                                                <th class="py-2.5 pr-4 font-semibold">Ligne</th>
                                                <th class="py-2.5 pr-4 font-semibold">Identifiant lu</th>
                                                <th class="py-2.5 font-semibold">Raison</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                            @foreach($previewData['unmatched'] as $unmatchedRow)
                                                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                    <td class="py-2.5 pr-4 font-mono text-xs text-gray-600 dark:text-gray-400">
                                                        #{{ $unmatchedRow['row_number'] }}
                                                    </td>
                                                    <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                                                        {{ $unmatchedRow['raw_value'] }}
                                                    </td>
                                                    <td class="py-2.5 text-xs text-amber-700 dark:text-amber-300">
                                                        {{ $unmatchedRow['reason'] }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif
                    </x-filament::section>

                    {{-- Bloc d'options de validation --}}
                    <x-filament::section>
                        <x-slot name="heading">Options de validation avant exécution</x-slot>

                        <div class="space-y-4">
                            <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-4 dark:border-white/10 hover:bg-gray-50/70 dark:hover:bg-white/5 transition cursor-pointer">
                                <input
                                    type="checkbox"
                                    wire:model.live="sendAdmissionEmails"
                                    class="mt-0.5 size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-gray-800"
                                />
                                <div class="space-y-0.5">
                                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">
                                        Envoyer les e-mails d'admission maintenant (en arrière-plan)
                                    </span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">
                                        Si coché, les notifications d'admission seront mises en file d'attente (Queue Job) dès la validation afin de ne pas bloquer l'interface.
                                    </span>
                                </div>
                            </label>

                            <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-4 dark:border-white/10 hover:bg-gray-50/70 dark:hover:bg-white/5 transition cursor-pointer">
                                <input
                                    type="checkbox"
                                    wire:model.live="rejectRemaining"
                                    class="mt-0.5 size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-gray-800"
                                />
                                <div class="space-y-0.5">
                                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">
                                        Rejeter automatiquement les candidatures restantes et conserver la liste
                                    </span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">
                                        Les candidatures en cours non présentes dans le fichier passent au statut <strong>Refusée</strong> sans envoi d'e-mail immédiat. Les candidatures déjà <strong>Acceptées</strong> ou <strong>Retirées</strong> ne sont jamais modifiées.
                                    </span>
                                </div>
                            </label>

                            @if($rejectRemaining)
                                <div class="pt-1">
                                    <label for="default-rejection-reason" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1.5">
                                        Motif de rejet par défaut (modifiable avant l'envoi des e-mails)
                                    </label>
                                    <textarea
                                        id="default-rejection-reason"
                                        wire:model.blur="defaultRejectionReason"
                                        rows="3"
                                        class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-900 dark:text-white"
                                        placeholder="Ex : Candidature non retenue lors de la sélection finale."
                                    ></textarea>
                                </div>
                            @endif

                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-gray-200 dark:border-white/10">
                                <x-filament::button
                                    type="button"
                                    color="gray"
                                    icon="heroicon-m-arrow-left"
                                    wire:click="backToStepOne"
                                >
                                    Retour
                                </x-filament::button>

                                <x-filament::button
                                    type="button"
                                    color="primary"
                                    icon="heroicon-m-check-circle"
                                    wire:click="mountAction('executeImport')"
                                    :disabled="$summary['matched_count'] === 0 && $summary['to_reject_count'] === 0"
                                >
                                    Valider et exécuter la sélection
                                </x-filament::button>
                            </div>
                        </div>
                    </x-filament::section>
                </div>
            @endif

            {{-- ÉTAPE 3 : CONFIRMATION & RÉCAPITULATIF DU LOT CRÉÉ --}}
            @if($step === 3 && $createdBatch)
                <x-filament::section>
                    <div class="space-y-6">
                        <div class="flex flex-col sm:flex-row sm:items-center gap-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-5 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white">
                                <x-heroicon-m-check class="size-6" />
                            </div>
                            <div class="space-y-1">
                                <h3 class="text-lg font-bold text-emerald-950 dark:text-emerald-100">
                                    Lot de sélection #{{ $createdBatch->id }} enregistré avec succès
                                </h3>
                                <p class="text-sm text-emerald-800 dark:text-emerald-200">
                                    {{ $createdBatch->program?->name }} — {{ $createdBatch->cohort?->name }} • Fichier : <strong>{{ $createdBatch->file_name }}</strong>
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4 dark:border-white/10 dark:bg-white/5">
                                <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Candidats admis &amp; enrôlés</p>
                                <p class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ $createdBatch->matched_count }}</p>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                                    @if($createdBatch->admission_emails_dispatched_at)
                                        E-mails d'admission mis en file d'attente.
                                    @else
                                        E-mails d'admission non envoyés.
                                    @endif
                                </p>
                            </div>

                            <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4 dark:border-white/10 dark:bg-white/5">
                                <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Rejetés conservés</p>
                                <p class="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">{{ $createdBatch->rejected_count }}</p>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                                    @if(($createdBatch->pending_rejection_emails_count ?? 0) > 0)
                                        {{ $createdBatch->pending_rejection_emails_count }} en attente d'e-mail de refus.
                                    @else
                                        Aucun e-mail de refus en attente.
                                    @endif
                                </p>
                            </div>

                            <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4 dark:border-white/10 dark:bg-white/5">
                                <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Lignes non reconnues</p>
                                <p class="mt-1 text-2xl font-bold text-amber-600 dark:text-amber-400">{{ $createdBatch->unmatched_count }}</p>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                                    Conservées dans le journal du lot pour vérification.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                            <x-filament::button
                                type="button"
                                color="gray"
                                icon="heroicon-m-plus"
                                wire:click="resetWizard"
                            >
                                Nouvel import
                            </x-filament::button>

                            <x-filament::button
                                type="button"
                                color="primary"
                                icon="heroicon-m-eye"
                                wire:click="openCreatedBatchInHistory"
                            >
                                Voir le détail &amp; les rejetés
                            </x-filament::button>
                        </div>
                    </div>
                </x-filament::section>
            @endif
        @endif

        {{-- ===================================================================== --}}
        {{-- ONGLET 2 : HISTORIQUE DES LOTS & ENVOI DIFFÉRÉ AUX REJETÉS            --}}
        {{-- ===================================================================== --}}
        @if($activeTab === 'history')
            @if($batches->isEmpty())
                <x-filament::section>
                    <div class="flex flex-col items-center justify-center py-10 text-center space-y-3">
                        <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/10 dark:text-gray-500">
                            <x-heroicon-o-inbox class="size-6" />
                        </div>
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                            Aucun lot d'import enregistré
                        </h3>
                        <p class="max-w-md text-xs text-gray-500 dark:text-gray-400">
                            Vos imports de sélection apparaîtront ici avec la liste des candidats retenus, les candidats rejetés à exporter et l'envoi différé des e-mails de refus.
                        </p>
                        <x-filament::button
                            type="button"
                            color="primary"
                            size="sm"
                            icon="heroicon-m-arrow-up-tray"
                            wire:click="switchTab('import')"
                        >
                            Démarrer un import
                        </x-filament::button>
                    </div>
                </x-filament::section>
            @else
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                    {{-- Colonne gauche : liste des lots --}}
                    <div class="xl:col-span-5 space-y-3">
                        @foreach($batches as $batch)
                            @php
                                $isSelected = $selectedBatch && $selectedBatch->id === $batch->id;
                                $pendingRejections = (int) ($batch->pending_rejection_emails_count ?? 0);
                            @endphp
                            <button
                                type="button"
                                wire:click="selectBatch({{ $batch->id }})"
                                @class([
                                    'w-full text-left rounded-xl border p-4 transition cursor-pointer space-y-3',
                                    'border-primary-500 bg-primary-50/40 ring-1 ring-primary-500/40 dark:border-primary-500 dark:bg-primary-950/25' => $isSelected,
                                    'border-gray-200 bg-white hover:border-gray-300 dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/20' => ! $isSelected,
                                ])
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-gray-950 dark:text-white truncate">
                                            {{ $batch->cohort?->name ?? 'Cohorte' }}
                                        </p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate">
                                            {{ $batch->program?->name ?? 'Programme' }} • Lot #{{ $batch->id }}
                                        </p>
                                    </div>
                                    <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400 shrink-0">
                                        {{ $batch->created_at?->format('d/m/Y H:i') }}
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-filament::badge color="success">
                                        {{ $batch->matched_count }} retenu(s)
                                    </x-filament::badge>
                                    <x-filament::badge color="danger">
                                        {{ $batch->rejected_count }} rejeté(s)
                                    </x-filament::badge>
                                    @if($batch->unmatched_count > 0)
                                        <x-filament::badge color="warning">
                                            {{ $batch->unmatched_count }} non reconnu(s)
                                        </x-filament::badge>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100 dark:border-white/10 text-[11px]">
                                    <span class="text-gray-500 dark:text-gray-400 truncate max-w-[60%]" title="{{ $batch->file_name }}">
                                        {{ $batch->file_name }} • {{ $batch->importer?->name ?? 'Système' }}
                                    </span>

                                    @if($batch->rejected_count === 0)
                                        <span class="font-medium text-gray-400 dark:text-gray-500">Aucun rejeté</span>
                                    @elseif($pendingRejections > 0)
                                        <span class="font-semibold text-amber-700 dark:text-amber-300">
                                            {{ $pendingRejections }} en attente d'envoi
                                        </span>
                                    @else
                                        <span class="font-semibold text-emerald-700 dark:text-emerald-400">
                                            Tous notifiés
                                        </span>
                                    @endif
                                </div>
                            </button>
                        @endforeach
                    </div>

                    {{-- Colonne droite : détail du lot sélectionné --}}
                    <div class="xl:col-span-7">
                        @if($selectedBatch)
                            @php
                                $selectedPendingRejections = (int) ($selectedBatch->pending_rejection_emails_count ?? 0);
                            @endphp
                            <x-filament::section>
                                <div class="space-y-5">
                                    {{-- En-tête détail lot --}}
                                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-gray-200 dark:border-white/10 pb-4">
                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h3 class="text-base font-bold text-gray-950 dark:text-white">
                                                    Lot #{{ $selectedBatch->id }} — {{ $selectedBatch->cohort?->name }}
                                                </h3>
                                                @if($selectedBatch->admission_emails_dispatched_at)
                                                    <x-filament::badge color="success" icon="heroicon-m-envelope">
                                                        Mails admission envoyés
                                                    </x-filament::badge>
                                                @else
                                                    <x-filament::badge color="gray">
                                                        Mails admission non envoyés
                                                    </x-filament::badge>
                                                @endif
                                            </div>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ $selectedBatch->program?->name }} • Importé le {{ $selectedBatch->created_at?->format('d/m/Y à H:i') }} par {{ $selectedBatch->importer?->name ?? '—' }}
                                            </p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                Fichier : <strong class="text-gray-800 dark:text-gray-200">{{ $selectedBatch->file_name }}</strong>
                                            </p>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                                            @if($selectedBatch->rejected_count > 0)
                                                <x-filament::button
                                                    type="button"
                                                    color="gray"
                                                    size="sm"
                                                    icon="heroicon-m-arrow-down-tray"
                                                    wire:click="exportBatchRejectedCsv({{ $selectedBatch->id }})"
                                                >
                                                    Exporter les rejetés (.csv)
                                                </x-filament::button>
                                            @endif

                                            @if($selectedPendingRejections > 0)
                                                <x-filament::button
                                                    type="button"
                                                    color="danger"
                                                    size="sm"
                                                    icon="heroicon-m-envelope"
                                                    wire:click="mountAction('sendRejectionEmails', { batch_id: {{ $selectedBatch->id }} })"
                                                >
                                                    Envoyer les e-mails aux rejetés ({{ $selectedPendingRejections }})
                                                </x-filament::button>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Sous-onglets du lot --}}
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            wire:click="$set('batchDetailTab', 'rejected')"
                                            @class([
                                                'rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                                'bg-rose-600 text-white' => $batchDetailTab === 'rejected',
                                                'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $batchDetailTab !== 'rejected',
                                            ])
                                        >
                                            Candidats rejetés ({{ $selectedBatch->rejectedItems->count() }})
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="$set('batchDetailTab', 'admitted')"
                                            @class([
                                                'rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                                'bg-emerald-600 text-white' => $batchDetailTab === 'admitted',
                                                'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $batchDetailTab !== 'admitted',
                                            ])
                                        >
                                            Candidats retenus ({{ $selectedBatch->admittedItems->count() }})
                                        </button>

                                        @if(! empty($selectedBatch->unmatched_rows))
                                            <button
                                                type="button"
                                                wire:click="$set('batchDetailTab', 'unmatched')"
                                                @class([
                                                    'rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer',
                                                    'bg-amber-600 text-white' => $batchDetailTab === 'unmatched',
                                                    'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/15' => $batchDetailTab !== 'unmatched',
                                                ])
                                            >
                                                Non reconnus ({{ count($selectedBatch->unmatched_rows) }})
                                            </button>
                                        @endif
                                    </div>

                                    {{-- Liste des rejetés du lot --}}
                                    @if($batchDetailTab === 'rejected')
                                        @if($selectedBatch->rejectedItems->isEmpty())
                                            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                                Aucun candidat n'a été rejeté dans ce lot.
                                            </p>
                                        @else
                                            <div class="overflow-x-auto">
                                                <table class="w-full text-left text-sm">
                                                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                                        <tr>
                                                            <th class="py-2.5 pr-4 font-semibold">Candidat &amp; Projet</th>
                                                            <th class="py-2.5 pr-4 font-semibold">Statut précédent</th>
                                                            <th class="py-2.5 pr-4 font-semibold">Motif</th>
                                                            <th class="py-2.5 font-semibold">Notification</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                                        @foreach($selectedBatch->rejectedItems as $rejectedItem)
                                                            @php
                                                                $app = $rejectedItem->application;
                                                            @endphp
                                                            <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                                <td class="py-2.5 pr-4">
                                                                    <p class="font-medium text-gray-900 dark:text-white">
                                                                        {{ $app?->entrepreneur?->full_name ?: '—' }}
                                                                    </p>
                                                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                                                        {{ $app?->project?->name ?: '—' }} • {{ $app?->entrepreneur?->email ?: 'Sans email' }}
                                                                    </p>
                                                                </td>
                                                                <td class="py-2.5 pr-4">
                                                                    <x-filament::badge :color="$this->formatStatusColor($rejectedItem->previous_status)">
                                                                        {{ $this->formatStatusLabel($rejectedItem->previous_status) }}
                                                                    </x-filament::badge>
                                                                </td>
                                                                <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-300 max-w-xs">
                                                                    <span class="line-clamp-2" title="{{ $app?->rejection_reason ?? $selectedBatch->rejection_reason }}">
                                                                        {{ $app?->rejection_reason ?? $selectedBatch->rejection_reason ?? '—' }}
                                                                    </span>
                                                                </td>
                                                                <td class="py-2.5">
                                                                    @if($rejectedItem->email_notified_at)
                                                                        <x-filament::badge color="success" icon="heroicon-m-check">
                                                                            Envoyé le {{ $rejectedItem->email_notified_at->format('d/m/Y H:i') }}
                                                                        </x-filament::badge>
                                                                    @else
                                                                        <x-filament::badge color="warning" icon="heroicon-m-clock">
                                                                            En attente d'envoi
                                                                        </x-filament::badge>
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @endif
                                    @endif

                                    {{-- Liste des retenus du lot --}}
                                    @if($batchDetailTab === 'admitted')
                                        @if($selectedBatch->admittedItems->isEmpty())
                                            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                                Aucun candidat retenu enregistré dans ce lot.
                                            </p>
                                        @else
                                            <div class="overflow-x-auto">
                                                <table class="w-full text-left text-sm">
                                                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                                        <tr>
                                                            <th class="py-2.5 pr-4 font-semibold">Candidat &amp; Projet</th>
                                                            <th class="py-2.5 pr-4 font-semibold">Correspondance</th>
                                                            <th class="py-2.5 pr-4 font-semibold">Note</th>
                                                            <th class="py-2.5 font-semibold">Mail admission</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                                        @foreach($selectedBatch->admittedItems as $admittedItem)
                                                            @php
                                                                $app = $admittedItem->application;
                                                            @endphp
                                                            <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                                <td class="py-2.5 pr-4">
                                                                    <p class="font-medium text-gray-900 dark:text-white">
                                                                        {{ $app?->entrepreneur?->full_name ?: '—' }}
                                                                    </p>
                                                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                                                        {{ $app?->project?->name ?: '—' }} • {{ $app?->entrepreneur?->email ?: 'Sans email' }}
                                                                    </p>
                                                                </td>
                                                                <td class="py-2.5 pr-4">
                                                                    <x-filament::badge color="info">
                                                                        {{ $this->formatMatchedByLabel($admittedItem->matched_by) }}
                                                                    </x-filament::badge>
                                                                </td>
                                                                <td class="py-2.5 pr-4 text-xs font-semibold text-gray-700 dark:text-gray-300">
                                                                    {{ $admittedItem->imported_score !== null ? "{$admittedItem->imported_score}/100" : '—' }}
                                                                </td>
                                                                <td class="py-2.5">
                                                                    @if($admittedItem->email_notified_at)
                                                                        <x-filament::badge color="success" icon="heroicon-m-check">
                                                                            Envoyé le {{ $admittedItem->email_notified_at->format('d/m/Y H:i') }}
                                                                        </x-filament::badge>
                                                                    @else
                                                                        <x-filament::badge color="gray">
                                                                            Non envoyé
                                                                        </x-filament::badge>
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @endif
                                    @endif

                                    {{-- Lignes non reconnues du lot --}}
                                    @if($batchDetailTab === 'unmatched' && ! empty($selectedBatch->unmatched_rows))
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-left text-sm">
                                                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                                                    <tr>
                                                        <th class="py-2.5 pr-4 font-semibold">Ligne</th>
                                                        <th class="py-2.5 pr-4 font-semibold">Valeur lue</th>
                                                        <th class="py-2.5 font-semibold">Raison</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                                    @foreach($selectedBatch->unmatched_rows as $unmatchedRow)
                                                        <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                                            <td class="py-2.5 pr-4 font-mono text-xs text-gray-600 dark:text-gray-400">
                                                                #{{ $unmatchedRow['row_number'] ?? '?' }}
                                                            </td>
                                                            <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                                                                {{ $unmatchedRow['raw_value'] ?? '—' }}
                                                            </td>
                                                            <td class="py-2.5 text-xs text-amber-700 dark:text-amber-300">
                                                                {{ $unmatchedRow['reason'] ?? 'Non reconnue' }}
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                            </x-filament::section>
                        @else
                            <x-filament::section>
                                <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Sélectionnez un lot à gauche pour afficher ses candidats rejetés et retenus.
                                </p>
                            </x-filament::section>
                        @endif
                    </div>
                </div>
            @endif
        @endif

        <x-filament-actions::modals />
    </div>
</x-filament-panels::page>
