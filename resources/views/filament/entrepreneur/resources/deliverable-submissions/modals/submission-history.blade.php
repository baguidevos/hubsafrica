<div class="space-y-4">
    @if ($submissions->isEmpty())
        <div class="rounded-xl border border-dashed border-gray-300 dark:border-white/15 p-6 text-center">
            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">
                Aucun dépôt enregistré pour ce livrable pour le moment.
            </p>
        </div>
    @else
        <div class="space-y-3">
            @foreach ($submissions as $submission)
                @php
                    $statusEnum = $submission->status;
                    $statusLabel = $statusEnum?->getLabel() ?? 'Soumis';
                    $statusColor = $statusEnum?->getColor() ?? 'gray';
                    $evaluation = $submission->latestEvaluation;
                    $evaluationDecision = match ($evaluation?->status) {
                        'VALIDE' => 'Validé',
                        'CORRECTION_DEMANDEE', 'A_REVOIR' => 'Correction demandée',
                        'REJETEE', 'REJETE', 'NON_VALIDE' => 'Rejeté / Non conforme',
                        default => $evaluation?->status,
                    };
                @endphp

                <div class="rounded-xl border border-gray-200 dark:border-white/10 bg-gray-50/70 dark:bg-white/5 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::badge color="gray">
                                v{{ $submission->version }}
                            </x-filament::badge>

                            <x-filament::badge :color="$statusColor">
                                {{ $statusLabel }}
                            </x-filament::badge>

                            @if ($submission->is_late)
                                <x-filament::badge color="danger" icon="heroicon-m-clock">
                                    En retard
                                </x-filament::badge>
                            @endif
                        </div>

                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            Déposé le {{ $submission->submitted_at?->format('d/m/Y à H:i') ?? '—' }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">
                                {{ $submission->file_name ?: basename((string) $submission->file_path) ?: 'Document déposé' }}
                            </p>
                            @if (filled($submission->comment))
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                                    « {{ $submission->comment }} »
                                </p>
                            @endif
                        </div>

                        @if (filled($submission->file_path))
                            <a
                                href="{{ asset('storage/'.$submission->file_path) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-white/15 bg-white dark:bg-gray-900 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-white/10 transition shrink-0"
                            >
                                <x-heroicon-m-arrow-down-tray class="w-3.5 h-3.5" />
                                <span>Télécharger</span>
                            </a>
                        @endif
                    </div>

                    @if ($evaluation)
                        <div class="rounded-lg border border-amber-200/80 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 p-3 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-amber-900 dark:text-amber-200">
                                    Retour du coach
                                    @if ($evaluation->evaluator?->name)
                                        ({{ $evaluation->evaluator->name }})
                                    @endif
                                </span>
                                <div class="flex items-center gap-2">
                                    @if ($evaluation->score !== null)
                                        <span class="font-bold text-amber-900 dark:text-amber-100">
                                            Note : {{ rtrim(rtrim(number_format((float) $evaluation->score, 2, '.', ''), '0'), '.') }} / {{ $definition?->max_score ?? 100 }}
                                        </span>
                                    @endif
                                    @if ($evaluationDecision)
                                        <span class="text-amber-800 dark:text-amber-300">• {{ $evaluationDecision }}</span>
                                    @endif
                                </div>
                            </div>

                            @if (filled($evaluation->feedback))
                                <p class="text-xs text-amber-950/90 dark:text-amber-100/90 leading-relaxed">
                                    {{ $evaluation->feedback }}
                                </p>
                            @endif

                            @if ($evaluation->evaluated_at)
                                <p class="text-[11px] text-amber-800/80 dark:text-amber-300/80">
                                    Évalué le {{ $evaluation->evaluated_at->format('d/m/Y à H:i') }}
                                </p>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
