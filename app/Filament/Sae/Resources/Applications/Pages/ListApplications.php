<?php

namespace App\Filament\Sae\Resources\Applications\Pages;

use App\Filament\Sae\Pages\SelectionImportPage;
use App\Filament\Sae\Resources\Applications\ApplicationResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListApplications extends ListRecords
{
    protected static string $resource = ApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importSelection')
                ->label('Importer une sélection Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->url(fn (): string => SelectionImportPage::getUrl()),
            Action::make('kanban')
                ->label('Vue Kanban')
                ->icon('heroicon-o-view-columns')
                ->color('gray')
                ->url(static::getResource()::getUrl('kanban')),
            CreateAction::make(),
        ];
    }
}
