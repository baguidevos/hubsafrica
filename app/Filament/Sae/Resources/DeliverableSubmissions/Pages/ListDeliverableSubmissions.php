<?php

namespace App\Filament\Sae\Resources\DeliverableSubmissions\Pages;

use App\Filament\Sae\Resources\DeliverableSubmissions\DeliverableSubmissionResource;
use App\Models\DeliverableDefinition;
use App\Services\DeliverableSubmissionsExportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListDeliverableSubmissions extends ListRecords
{
    protected static string $resource = DeliverableSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Exporter en Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(function (): StreamedResponse {
                    $query = $this->getFilteredSortedTableQuery() ?? static::getResource()::getEloquentQuery();

                    return app(DeliverableSubmissionsExportService::class)->streamXlsx(
                        submissions: $query,
                        saeSlug: Filament::getTenant()?->slug ?? Filament::getTenant()?->name,
                        deliverableName: $this->resolveSelectedDeliverableName(),
                    );
                }),
            Action::make('kanban')
                ->label('Vue Kanban')
                ->icon('heroicon-o-view-columns')
                ->color('gray')
                ->url(static::getResource()::getUrl('kanban')),
            CreateAction::make()->slideOver(),
        ];
    }

    private function resolveSelectedDeliverableName(): ?string
    {
        $filterState = $this->getTableFilterState('definition_id');
        $selectedIds = array_values(array_filter((array) ($filterState['values'] ?? [])));

        if (count($selectedIds) !== 1) {
            return null;
        }

        return DeliverableDefinition::query()
            ->whereKey($selectedIds[0])
            ->value('name');
    }
}
