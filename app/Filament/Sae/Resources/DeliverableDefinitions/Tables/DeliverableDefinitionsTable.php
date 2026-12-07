<?php

namespace App\Filament\Sae\Resources\DeliverableDefinitions\Tables;

use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use App\Models\DeliverableDefinition;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class DeliverableDefinitionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['accompanimentTemplate', 'program', 'level']))
            ->columns([
                TextColumn::make('sequence_order')
                    ->label('N°')
                    ->sortable()
                    ->alignCenter()
                    ->width('60px')
                    ->placeholder('-'),

                TextColumn::make('name')
                    ->label('Intitulé du livrable')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('target_type')
                    ->label('Cible')
                    ->badge()
                    ->sortable(),

                TextColumn::make('responsible_role')
                    ->label('Responsable')
                    ->badge()
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('program.name')
                    ->label('Programme')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable()
                    ->default('Tous programmes'),

                TextColumn::make('accompaniment_template_name')
                    ->label('Modèle de parcours')
                    ->badge()
                    ->color(fn (?string $state): string => filled($state) ? 'purple' : 'gray')
                    ->getStateUsing(fn (DeliverableDefinition $record): ?string => $record->accompaniment_template_label)
                    ->placeholder('Personnalisé')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('level.name')
                    ->label('Niveau')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable()
                    ->default('Transversal'),

                IconColumn::make('is_required')
                    ->label('Obligatoire')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('passing_score')
                    ->label('Seuil validation')
                    ->suffix(' / 100')
                    ->alignRight()
                    ->sortable(),

                TextColumn::make('deadline')
                    ->label('Échéance')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Aucune')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('target_type')
                    ->label('Cible')
                    ->options(DeliverableTarget::class),

                SelectFilter::make('responsible_role')
                    ->label('Responsable')
                    ->options(DeliverableResponsibleRole::class),

                SelectFilter::make('program_id')
                    ->label('Programme')
                    ->relationship('program', 'name'),

                SelectFilter::make('accompaniment_template_name')
                    ->label('Modèle de parcours')
                    ->options(fn (): array => DeliverableDefinition::query()
                        ->whereNotNull('accompaniment_template_name')
                        ->where('accompaniment_template_name', '!=', '')
                        ->distinct()
                        ->orderBy('accompaniment_template_name')
                        ->pluck('accompaniment_template_name', 'accompaniment_template_name')
                        ->all()),

                SelectFilter::make('level_id')
                    ->label('Niveau')
                    ->relationship('level', 'name'),

                TernaryFilter::make('is_required')
                    ->label('Obligatoire'),
            ])
            ->recordActions([
                ViewAction::make()->slideOver(),
                EditAction::make()->slideOver(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }
}
