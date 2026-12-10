<?php

namespace App\Filament\Sae\Resources\DeliverableSubmissions\Tables;

use App\Enums\DeliverableSubmissionStatus;
use App\Models\DeliverableDefinition;
use App\Models\DeliverableSubmission;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DeliverableSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('definition.sequence_order')
                    ->label('N°')
                    ->sortable()
                    ->alignCenter()
                    ->width('50px')
                    ->placeholder('-'),

                TextColumn::make('definition.name')
                    ->label('Livrable')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('cohort.name')
                    ->label('Cohorte')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('project.name')
                    ->label('Projet')
                    ->searchable()
                    ->sortable()
                    ->placeholder('Livrable SAEI / Programme'),

                TextColumn::make('entrepreneur.full_name')
                    ->label('Entrepreneur')
                    ->searchable(['first_name', 'last_name'])
                    ->default('—')
                    ->toggleable(),

                TextColumn::make('version')
                    ->label('Version')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn ($state) => "v{$state}")
                    ->alignCenter(),

                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->sortable(),

                IconColumn::make('is_late')
                    ->label('En retard')
                    ->boolean()
                    ->trueIcon('heroicon-s-exclamation-triangle')
                    ->falseIcon('heroicon-s-check-circle')
                    ->trueColor('danger')
                    ->falseColor('gray')
                    ->sortable(),

                TextColumn::make('submitted_at')
                    ->label('Déposé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('definition_id')
                    ->label('Livrable déposé')
                    ->relationship(
                        name: 'definition',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->whereHas('submissions')
                            ->orderBy('sequence_order')
                            ->orderBy('name'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (DeliverableDefinition $record): string => filled($record->sequence_order)
                        ? "N°{$record->sequence_order} — {$record->name}"
                        : $record->name)
                    ->multiple()
                    ->searchable()
                    ->preload(),

                SelectFilter::make('cohort_id')
                    ->label('Cohorte')
                    ->relationship('cohort', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(DeliverableSubmissionStatus::class),

                TernaryFilter::make('is_late')
                    ->label('Retard de soumission'),

                SelectFilter::make('project_id')
                    ->label('Projet')
                    ->relationship('project', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Fichier')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->url(fn ($record) => $record->file_path ? asset('storage/'.$record->file_path) : null)
                    ->openUrlInNewTab()
                    ->visible(fn ($record) => filled($record->file_path)),

                Action::make('evaluate')
                    ->label('Évaluer')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('primary')
                    ->slideOver()
                    ->form([
                        Select::make('status')
                            ->label('Décision')
                            ->options([
                                DeliverableSubmissionStatus::VALIDE->value => 'Valider le livrable',
                                DeliverableSubmissionStatus::CORRECTION_DEMANDEE->value => 'Demander des corrections',
                                DeliverableSubmissionStatus::REJETEE->value => 'Rejeter le livrable',
                                DeliverableSubmissionStatus::EN_EVALUATION->value => 'Mettre en cours d\'examen',
                            ])
                            ->required(),
                        TextInput::make('score')
                            ->label('Note attribuée')
                            ->numeric()
                            ->suffix('/ 100')
                            ->maxValue(100)
                            ->minValue(0),
                        Textarea::make('feedback')
                            ->label('Commentaires / Recommandations pour l\'entrepreneur')
                            ->rows(4)
                            ->required()
                            ->placeholder('Précisez les points forts, les axes d\'amélioration ou les corrections indispensables...'),
                    ])
                    ->action(function (DeliverableSubmission $record, array $data): void {
                        $record->update([
                            'status' => $data['status'],
                        ]);

                        $record->evaluations()->create([
                            'sae_id' => $record->sae_id,
                            'evaluator_id' => auth()->id(),
                            'score' => $data['score'] ?? null,
                            'feedback' => $data['feedback'],
                            'status' => $data['status'],
                            'evaluated_at' => now(),
                        ]);

                        Notification::make()
                            ->title('Évaluation enregistrée')
                            ->success()
                            ->body('Le livrable a été évalué et son statut mis à jour.')
                            ->send();
                    }),

                ViewAction::make()->slideOver(),
                EditAction::make()->slideOver(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('submitted_at', 'desc');
    }
}
