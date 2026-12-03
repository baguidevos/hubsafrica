<?php

namespace App\Filament\Concerns;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

trait RestrictsToSaeManagers
{
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if (! static::currentUserCanManageSae()) {
            return Response::deny('SAE_MANAGER_REQUIRED: Action réservée aux Responsables de la structure SAE.');
        }

        return parent::getAuthorizationResponse($action, $record);
    }

    public static function currentUserCanManageSae(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return (bool) $user?->canManageSae($tenant);
    }
}
