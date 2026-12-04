<?php

namespace App\Filament\Concerns;

use App\Services\UserGuideCatalog;
use Filament\Facades\Filament;

trait InteractsWithUserGuide
{
    /**
     * @return array{
     *     guide: array{
     *         panel: string,
     *         title: string,
     *         subtitle: string,
     *         filename: string,
     *         download_filename: string,
     *         absolute_path: string,
     *         is_available: bool,
     *         size_bytes: int|null,
     *         formatted_size: string|null,
     *         preview_url: string|null,
     *         download_url: string|null
     *     }|null,
     *     hasPdfGuide: bool,
     *     currentPanelId: string
     * }
     */
    protected function getViewData(): array
    {
        $panelId = $this->resolveGuidePanelId();
        $guide = app(UserGuideCatalog::class)->findForPanel($panelId);

        return [
            'guide' => $guide,
            'hasPdfGuide' => (bool) ($guide['is_available'] ?? false),
            'currentPanelId' => $panelId,
        ];
    }

    protected function resolveGuidePanelId(): string
    {
        return Filament::getCurrentPanel()?->getId() ?? 'sae';
    }
}
