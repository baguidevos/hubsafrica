<?php

namespace App\Filament\Concerns;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

trait RestrictsDeletionToSaeManagers
{
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        if (! static::currentUserCanManageSae()) {
            return Response::deny('SAE_MANAGER_REQUIRED: La suppression est réservée aux Responsables de la structure SAE.');
        }

        return parent::getDeleteAuthorizationResponse($record);
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        if (! static::currentUserCanManageSae()) {
            return Response::deny('SAE_MANAGER_REQUIRED: La suppression groupée est réservée aux Responsables de la structure SAE.');
        }

        return parent::getDeleteAnyAuthorizationResponse();
    }

    public static function getForceDeleteAuthorizationResponse(Model $record): Response
    {
        if (! static::currentUserCanManageSae()) {
            return Response::deny('SAE_MANAGER_REQUIRED: La suppression définitive est réservée aux Responsables de la structure SAE.');
        }

        return parent::getForceDeleteAuthorizationResponse($record);
    }

    public static function getForceDeleteAnyAuthorizationResponse(): Response
    {
        if (! static::currentUserCanManageSae()) {
            return Response::deny('SAE_MANAGER_REQUIRED: La suppression définitive groupée est réservée aux Responsables de la structure SAE.');
        }

        return parent::getForceDeleteAnyAuthorizationResponse();
    }

    protected static function currentUserCanManageSae(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return (bool) $user?->canManageSae($tenant);
    }
}
