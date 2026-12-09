<?php

namespace App\Filament\Entrepreneur\Resources\CoachingSessions;

use App\Enums\CoachingSessionStatus;
use App\Enums\CoachingSessionType;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Pages\CreateCoachingSession;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Pages\EditCoachingSession;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Pages\ListCoachingSessions;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Schemas\CoachingSessionForm;
use App\Filament\Entrepreneur\Resources\CoachingSessions\Tables\CoachingSessionsTable;
use App\Models\CoachingSession;
use App\Models\Enrollment;
use App\Models\Project;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CoachingSessionResource extends Resource
{
    protected static ?string $model = CoachingSession::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Mon espace';

    protected static ?string $navigationLabel = 'Mon coaching';

    protected static ?string $modelLabel = 'Séance de coaching';

    protected static ?string $pluralModelLabel = 'Mon coaching';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return CoachingSessionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoachingSessionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user?->isSuperAdmin()) {
            return $query;
        }

        $entrepreneur = $user?->entrepreneurProfile;

        if (! $entrepreneur) {
            return $query->whereRaw('1 = 0');
        }

        $projectIds = Project::withoutGlobalScopes()
            ->where('entrepreneur_id', $entrepreneur->id)
            ->pluck('id');

        $cohortIds = Enrollment::where('entrepreneur_id', $entrepreneur->id)
            ->whereIn('status', ['ACCEPTE', 'EN_COURS', 'VALIDE', 'ACTIF', 'ACTIVE'])
            ->pluck('cohort_id');

        return $query
            ->with([
                'attendees' => fn ($attendeeQuery) => $attendeeQuery->whereIn('project_id', $projectIds),
            ])
            ->where(function (Builder $q) use ($entrepreneur, $projectIds, $cohortIds): void {
                $q->where('entrepreneur_id', $entrepreneur->id)
                    ->when(
                        $projectIds->isNotEmpty(),
                        fn (Builder $subQuery): Builder => $subQuery->orWhereHas(
                            'attendees',
                            fn (Builder $attendeeQuery): Builder => $attendeeQuery->whereIn('project_id', $projectIds),
                        ),
                    )
                    ->orWhereIn('cohort_id', $cohortIds);
            });
    }

    public static function canEdit(Model $record): bool
    {
        return $record->type === CoachingSessionType::INDIVIDUEL
            && $record->status === CoachingSessionStatus::PLANIFIEE
            && $record->entrepreneur_id === auth()->user()?->entrepreneurProfile?->id;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoachingSessions::route('/'),
            'create' => CreateCoachingSession::route('/create'),
            'edit' => EditCoachingSession::route('/{record}/edit'),
        ];
    }
}
