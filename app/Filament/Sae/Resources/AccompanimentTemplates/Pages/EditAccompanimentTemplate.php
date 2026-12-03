<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates\Pages;

use App\Filament\Sae\Resources\AccompanimentTemplates\AccompanimentTemplateResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAccompanimentTemplate extends EditRecord
{
    protected static string $resource = AccompanimentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
