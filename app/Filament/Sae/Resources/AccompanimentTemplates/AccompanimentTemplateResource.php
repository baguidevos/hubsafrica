<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates;

use App\Filament\Concerns\RestrictsDeletionToSaeManagers;
use App\Filament\Sae\Clusters\ProgrammesCluster;
use App\Filament\Sae\Resources\AccompanimentTemplates\Pages\CreateAccompanimentTemplate;
use App\Filament\Sae\Resources\AccompanimentTemplates\Pages\EditAccompanimentTemplate;
use App\Filament\Sae\Resources\AccompanimentTemplates\Pages\ListAccompanimentTemplates;
use App\Filament\Sae\Resources\AccompanimentTemplates\Schemas\AccompanimentTemplateForm;
use App\Filament\Sae\Resources\AccompanimentTemplates\Tables\AccompanimentTemplatesTable;
use App\Models\AccompanimentTemplate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class AccompanimentTemplateResource extends Resource
{
    use RestrictsDeletionToSaeManagers;

    protected static ?string $model = AccompanimentTemplate::class;

    protected static ?string $cluster = ProgrammesCluster::class;

    protected static ?string $navigationLabel = 'Modèles de parcours';

    protected static ?string $modelLabel = "Modèle d'accompagnement";

    protected static ?string $pluralModelLabel = "Modèles d'accompagnement";

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return AccompanimentTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AccompanimentTemplatesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccompanimentTemplates::route('/'),
            'create' => CreateAccompanimentTemplate::route('/create'),
            'edit' => EditAccompanimentTemplate::route('/{record}/edit'),
        ];
    }
}
