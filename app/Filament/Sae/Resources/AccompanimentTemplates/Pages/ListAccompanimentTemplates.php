<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates\Pages;

use App\Filament\Sae\Resources\AccompanimentTemplates\AccompanimentTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAccompanimentTemplates extends ListRecords
{
    protected static string $resource = AccompanimentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
