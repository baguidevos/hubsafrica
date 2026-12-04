<?php

namespace App\Filament\Sae\Resources\CohortPhases\Pages;

use App\Filament\Sae\Resources\CohortPhases\CohortPhaseResource;
use App\Models\Cohort;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListCohortPhases extends ListRecords
{
    protected static string $resource = CohortPhaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncCohorts')
                ->label('Synchroniser depuis les programmes')
                ->icon('heroicon-o-arrow-path')
                ->color('info')
                ->slideOver()
                ->modalHeading('Synchroniser les jalons des cohortes')
                ->modalDescription('Recalcule et aligne les jalons de la cohorte sélectionnée (ou de toutes les cohortes) sur les phases de leur programme parent.')
                ->form([
                    Select::make('cohort_id')
                        ->label('Cohorte à synchroniser')
                        ->options(fn (): array => Cohort::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Toutes les cohortes de la SAE')
                        ->searchable(),

                    Toggle::make('replace_orphans')
                        ->label('Supprimer les anciens jalons qui ne sont plus dans le programme')
                        ->default(false)
                        ->inline(false),
                ])
                ->action(function (array $data): void {
                    $cohorts = filled($data['cohort_id'] ?? null)
                        ? Cohort::query()->whereKey($data['cohort_id'])->get()
                        : Cohort::query()->get();

                    $replaceOrphans = (bool) ($data['replace_orphans'] ?? false);

                    foreach ($cohorts as $cohort) {
                        $cohort->syncPhasesFromProgram($replaceOrphans);
                    }

                    Notification::make()
                        ->title('Jalons synchronisés')
                        ->body("{$cohorts->count()} cohorte(s) synchronisée(s) avec les phases de leur programme.")
                        ->success()
                        ->send();
                }),
            CreateAction::make()
                ->label('Nouveau jalon'),
        ];
    }
}
