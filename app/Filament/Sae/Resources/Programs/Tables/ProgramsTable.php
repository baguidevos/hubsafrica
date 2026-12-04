<?php

namespace App\Filament\Sae\Resources\Programs\Tables;

use App\Enums\AccompanimentTemplateApplyMode;
use App\Enums\ProgramStatus;
use App\Models\Level;
use App\Models\Program;
use App\Services\AccompanimentTemplateService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ProgramsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image')
                    ->label('Visuel')
                    ->disk('public')
                    ->circular()
                    ->defaultImageUrl(fn ($record) => $record->sae?->logo_url)
                    ->toggleable(),

                TextColumn::make('name')
                    ->label('Programme')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('level.name')
                    ->label('Niveau')
                    ->badge()
                    ->color('primary')
                    ->sortable()
                    ->default('Transversal'),

                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->sortable(),

                ToggleColumn::make('is_active')
                    ->label('Actif (Front)')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('cohorts_count')
                    ->counts('cohorts')
                    ->label('Cohortes')
                    ->badge()
                    ->color('info')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('applications_count')
                    ->counts('applications')
                    ->label('Candidatures')
                    ->badge()
                    ->color('primary')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('capacity')
                    ->label('Capacité')
                    ->suffix(' startups')
                    ->alignRight()
                    ->sortable(),

                TextColumn::make('registration_end')
                    ->label('Clôture dépôts')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('start_date')
                    ->label('Démarrage')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Visibilité portail public')
                    ->placeholder('Tous les programmes')
                    ->trueLabel('Actifs (visibles sur le front)')
                    ->falseLabel('Désactivés (masqués)'),

                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(ProgramStatus::class),

                SelectFilter::make('level_id')
                    ->label('Niveau')
                    ->relationship('level', 'name'),
            ])
            ->recordActions([
                Action::make('toggleActive')
                    ->label(fn (Program $record): string => $record->is_active ? 'Désactiver' : 'Activer')
                    ->icon(fn (Program $record): string => $record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                    ->color(fn (Program $record): string => $record->is_active ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Program $record): string => $record->is_active ? "Désactiver « {$record->name} »" : "Activer « {$record->name} »")
                    ->modalDescription(fn (Program $record): string => $record->is_active
                        ? 'Ce programme sera masqué sur le portail public, mais restera intégralement accessible dans votre espace de gestion SAE.'
                        : 'Ce programme sera de nouveau visible pour les entrepreneurs sur le portail public.')
                    ->action(function (Program $record): void {
                        $newState = ! $record->is_active;
                        $record->update(['is_active' => $newState]);

                        Notification::make()
                            ->title($newState ? 'Programme activé' : 'Programme désactivé')
                            ->body($newState
                                ? "Le programme « {$record->name} » est désormais visible sur le portail public."
                                : "Le programme « {$record->name} » a été masqué du portail public.")
                            ->success()
                            ->send();
                    }),
                ActionGroup::make([
                    Action::make('applyTemplate')
                        ->label('Appliquer un modèle')
                        ->icon('heroicon-o-sparkles')
                        ->color('emerald')
                        ->tooltip('Appliquer un modèle de parcours complet (phases, livrables, critères)')
                        ->slideOver()
                        ->modalHeading(fn (Program $record): string => "Appliquer un modèle à : {$record->name}")
                        ->form(fn (Program $record, AccompanimentTemplateService $service): array => [
                            Select::make('template_key')
                                ->label("Modèle d'accompagnement")
                                ->options(fn (): array => $service->asSelectOptions(filament()->getTenant(), $record->level_id))
                                ->searchable()
                                ->required(),

                            Radio::make('apply_mode')
                                ->label("Mode d'application sur le parcours existant")
                                ->options(AccompanimentTemplateApplyMode::class)
                                ->default(AccompanimentTemplateApplyMode::MERGE->value)
                                ->required(),
                        ])
                        ->action(function (Program $record, array $data, AccompanimentTemplateService $service): void {
                            $sae = filament()->getTenant();
                            $mode = AccompanimentTemplateApplyMode::resolve($data['apply_mode'] ?? null);
                            $summary = $service->apply($data['template_key'], $sae, $record, null, $mode);

                            Notification::make()
                                ->title('Modèle appliqué !')
                                ->success()
                                ->body("Généré pour {$record->name} : {$summary['phases']} phase(s), {$summary['startup_deliverables']} livrable(s) startup, {$summary['programme_deliverables']} livrable(s) SAEI, {$summary['criteria']} critère(s).")
                                ->send();
                        }),
                    Action::make('copyPathway')
                        ->label('Copier un parcours')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('info')
                        ->tooltip('Copier les phases, livrables et critères depuis un autre programme')
                        ->slideOver()
                        ->modalHeading(fn (Program $record): string => "Copier un parcours vers : {$record->name}")
                        ->form(fn (Program $record): array => [
                            Select::make('source_program_id')
                                ->label('Programme source')
                                ->options(fn (): array => Program::query()
                                    ->whereKeyNot($record->id)
                                    ->withCount('phases')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Program $program): array => [
                                        $program->id => "{$program->name} ({$program->phases_count} phase(s))",
                                    ])
                                    ->all())
                                ->searchable()
                                ->required(),

                            Radio::make('apply_mode')
                                ->label("Mode d'application sur le parcours existant")
                                ->options(AccompanimentTemplateApplyMode::class)
                                ->default(AccompanimentTemplateApplyMode::MERGE->value)
                                ->required(),
                        ])
                        ->action(function (Program $record, array $data, AccompanimentTemplateService $service): void {
                            $sourceProgram = Program::query()->findOrFail($data['source_program_id']);
                            $mode = AccompanimentTemplateApplyMode::resolve($data['apply_mode'] ?? null);
                            $summary = $service->copyPathwayBetweenPrograms($sourceProgram, $record, $mode);

                            Notification::make()
                                ->title('Parcours copié avec succès !')
                                ->success()
                                ->body("Copié depuis « {$sourceProgram->name} » vers « {$record->name} » : {$summary['phases']} phase(s), {$summary['startup_deliverables']} livrable(s) startup, {$summary['programme_deliverables']} livrable(s) SAEI, {$summary['criteria']} critère(s).")
                                ->send();
                        }),
                    Action::make('saveAsTemplate')
                        ->label('Enregistrer comme modèle')
                        ->icon('heroicon-o-bookmark-square')
                        ->color('primary')
                        ->tooltip('Créer un modèle réutilisable à partir des phases, livrables et critères de ce programme')
                        ->slideOver()
                        ->modalHeading(fn (Program $record): string => "Enregistrer « {$record->name} » comme modèle")
                        ->form(fn (Program $record): array => [
                            TextInput::make('name')
                                ->label('Nom du modèle')
                                ->default("Modèle — {$record->name}")
                                ->required()
                                ->minLength(3)
                                ->maxLength(255),

                            Select::make('level_id')
                                ->label('Niveau ciblé')
                                ->options(fn (): array => Level::query()->orderBy('order')->pluck('name', 'id')->all())
                                ->default($record->level_id)
                                ->placeholder('Transversal (tous les niveaux)')
                                ->searchable(),

                            Toggle::make('is_public')
                                ->label('Rendre ce modèle public (partagé avec les autres SAE)')
                                ->helperText('Désactivé par défaut : le modèle reste privé à votre SAE.')
                                ->default(false)
                                ->inline(false),
                        ])
                        ->action(function (Program $record, array $data, AccompanimentTemplateService $service): void {
                            $template = $service->createTemplateFromProgram($record, [
                                'name' => $data['name'],
                                'level_id' => $data['level_id'] ?? null,
                                'is_public' => (bool) ($data['is_public'] ?? false),
                            ]);

                            Notification::make()
                                ->title('Modèle créé avec succès !')
                                ->success()
                                ->body("Le modèle « {$template->name} » a été enregistré ({$template->phases->count()} phase(s), {$template->deliverables->count()} livrable(s), {$template->criteria->count()} critère(s)).")
                                ->send();
                        }),
                    ViewAction::make(),
                    EditAction::make()->slideOver(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('applyTemplateBulk')
                        ->label('Appliquer un modèle')
                        ->icon('heroicon-o-sparkles')
                        ->color('emerald')
                        ->slideOver()
                        ->modalHeading("Appliquer un modèle d'accompagnement aux programmes sélectionnés")
                        ->form(fn (AccompanimentTemplateService $service): array => [
                            Select::make('template_key')
                                ->label("Modèle d'accompagnement")
                                ->options(fn (): array => $service->asSelectOptions(filament()->getTenant()))
                                ->searchable()
                                ->required(),

                            Radio::make('apply_mode')
                                ->label("Mode d'application sur les parcours existants")
                                ->options(AccompanimentTemplateApplyMode::class)
                                ->default(AccompanimentTemplateApplyMode::MERGE->value)
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data, AccompanimentTemplateService $service): void {
                            $sae = filament()->getTenant();
                            $mode = AccompanimentTemplateApplyMode::resolve($data['apply_mode'] ?? null);
                            $totals = $service->applyToPrograms($data['template_key'], $sae, $records, $mode);

                            Notification::make()
                                ->title('Modèle appliqué en masse !')
                                ->success()
                                ->body("Déployé sur {$totals['programs']} programme(s) : {$totals['phases']} phase(s), {$totals['startup_deliverables']} livrable(s) startup, {$totals['programme_deliverables']} livrable(s) SAEI, {$totals['criteria']} critère(s).")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
