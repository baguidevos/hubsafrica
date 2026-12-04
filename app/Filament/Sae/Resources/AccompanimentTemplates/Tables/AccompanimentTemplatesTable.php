<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates\Tables;

use App\Enums\AccompanimentTemplateApplyMode;
use App\Models\AccompanimentTemplate;
use App\Models\Program;
use App\Services\AccompanimentTemplateService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccompanimentTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Modèle')
                    ->weight('bold')
                    ->searchable()
                    ->sortable()
                    ->description(fn (AccompanimentTemplate $record): ?string => $record->subtitle),

                TextColumn::make('level.name')
                    ->label('Niveau ciblé')
                    ->badge()
                    ->color('primary')
                    ->default('Transversal')
                    ->sortable(),

                TextColumn::make('phases_count')
                    ->counts('phases')
                    ->label('Phases')
                    ->badge()
                    ->color('info')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('deliverables_count')
                    ->counts('deliverables')
                    ->label('Livrables')
                    ->badge()
                    ->color('success')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('criteria_count')
                    ->counts('criteria')
                    ->label('Critères')
                    ->badge()
                    ->color('warning')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('is_public')
                    ->label('Visibilité')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Public' : 'Privé SAE')
                    ->sortable(),

                ToggleColumn::make('is_active')
                    ->label('Actif')
                    ->alignCenter()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('level_id')
                    ->label('Niveau ciblé')
                    ->relationship('level', 'name'),

                TernaryFilter::make('is_public')
                    ->label('Visibilité')
                    ->placeholder('Tous')
                    ->trueLabel('Publics (partagés)')
                    ->falseLabel('Privés (SAE uniquement)'),

                TernaryFilter::make('is_active')
                    ->label('Statut')
                    ->placeholder('Tous')
                    ->trueLabel('Actifs')
                    ->falseLabel('Inactifs'),
            ])
            ->recordActions([
                Action::make('deploy')
                    ->label('Déployer')
                    ->icon('heroicon-o-rocket-launch')
                    ->color('emerald')
                    ->slideOver()
                    ->modalHeading(fn (AccompanimentTemplate $record): string => "Déployer le modèle « {$record->name} »")
                    ->modalDescription('Appliquez ce modèle sur un ou plusieurs programmes (ou sur tous les programmes correspondant à son niveau).')
                    ->form(fn (AccompanimentTemplate $record): array => [
                        Radio::make('target_scope')
                            ->label('Programmes cibles')
                            ->options(array_filter([
                                'level' => $record->level_id
                                    ? "Tous les programmes du niveau « {$record->level?->name} »"
                                    : null,
                                'all' => 'Tous les programmes de la SAE',
                                'selected' => 'Sélectionner des programmes précis',
                            ]))
                            ->default($record->level_id ? 'level' : 'selected')
                            ->required()
                            ->live(),

                        Select::make('program_ids')
                            ->label('Programmes à mettre à jour')
                            ->options(fn (): array => Program::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => $get('target_scope') === 'selected')
                            ->required(fn (Get $get): bool => $get('target_scope') === 'selected'),

                        Radio::make('apply_mode')
                            ->label('Mode d\'application sur les parcours existants')
                            ->options(AccompanimentTemplateApplyMode::class)
                            ->default(AccompanimentTemplateApplyMode::MERGE->value)
                            ->required(),
                    ])
                    ->action(function (AccompanimentTemplate $record, array $data, AccompanimentTemplateService $service): void {
                        $sae = filament()->getTenant();

                        $programs = match ($data['target_scope']) {
                            'level' => Program::query()->where('level_id', $record->level_id)->get(),
                            'all' => Program::query()->get(),
                            default => Program::query()->whereIn('id', $data['program_ids'] ?? [])->get(),
                        };

                        if ($programs->isEmpty()) {
                            Notification::make()
                                ->title('Aucun programme cible trouvé')
                                ->body('Aucun programme ne correspond à la sélection choisie.')
                                ->warning()
                                ->send();

                            return;
                        }

                        $mode = AccompanimentTemplateApplyMode::resolve($data['apply_mode'] ?? null);
                        $totals = $service->applyToPrograms($record->template_key, $sae, $programs, $mode);

                        Notification::make()
                            ->title('Modèle déployé avec succès')
                            ->success()
                            ->body("Déployé sur {$totals['programs']} programme(s) : {$totals['phases']} phase(s), {$totals['startup_deliverables']} livrable(s) startup, {$totals['programme_deliverables']} livrable(s) SAEI, {$totals['criteria']} critère(s).")
                            ->send();
                    }),
                Action::make('exportJson')
                    ->label('Exporter JSON')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->action(function (AccompanimentTemplate $record, AccompanimentTemplateService $service): StreamedResponse {
                        $json = $service->exportToJson($record);
                        $filename = ($record->slug ?: 'modele-accompagnement').'.json';

                        return response()->streamDownload(
                            static function () use ($json): void {
                                echo $json;
                            },
                            $filename,
                            ['Content-Type' => 'application/json; charset=UTF-8']
                        );
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
