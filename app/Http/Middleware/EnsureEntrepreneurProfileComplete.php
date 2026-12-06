<?php

namespace App\Http\Middleware;

use App\Models\Sae;
use App\Support\EntrepreneurCompletionChecker;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEntrepreneurProfileComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if (! $user || $user->isSuperAdmin()) {
            return $next($request);
        }

        $entrepreneur = $user->entrepreneurProfile;

        if (! $entrepreneur) {
            return $next($request);
        }

        $tenant = Filament::getTenant() ?? $entrepreneur->sae;

        if (! $tenant instanceof Sae) {
            return $next($request);
        }

        $completionStatus = EntrepreneurCompletionChecker::forUserInSae($user, $tenant);

        if ($completionStatus === null || $completionStatus['profile_complete']) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($this->isRouteAllowedWhileProfileIncomplete($routeName)) {
            return $next($request);
        }

        Notification::make()
            ->title('Complétez votre profil entrepreneur')
            ->body($this->buildMissingFieldsMessage($completionStatus['missing_profile_fields']))
            ->warning()
            ->send();

        return redirect()->route('filament.entrepreneur.pages.profile-page', [
            'tenant' => $tenant,
        ]);
    }

    private function isRouteAllowedWhileProfileIncomplete(string $routeName): bool
    {
        return $routeName === 'filament.entrepreneur.pages.profile-page'
            || str_starts_with($routeName, 'filament.entrepreneur.auth.')
            || str_starts_with($routeName, 'livewire.');
    }

    /**
     * @param  array<int, string>  $missingProfileFields
     */
    private function buildMissingFieldsMessage(array $missingProfileFields): string
    {
        $previewFields = array_slice($missingProfileFields, 0, 4);
        $remainingCount = count($missingProfileFields) - count($previewFields);
        $fieldsSummary = implode(', ', $previewFields);

        if ($remainingCount > 0) {
            $fieldsSummary .= " et {$remainingCount} autre(s)";
        }

        return "Veuillez d'abord compléter votre profil avant d'accéder aux autres rubriques de votre portail. Champs manquants : {$fieldsSummary}.";
    }
}
