<?php

namespace App\Http\Controllers;

use App\Services\UserGuideCatalog;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserGuidePdfController extends Controller
{
    public function __construct(
        private readonly UserGuideCatalog $guideCatalog,
    ) {}

    public function preview(string $panel): BinaryFileResponse
    {
        $guide = $this->guideCatalog->findAvailableForPanel($panel);

        if ($guide === null) {
            abort(404, 'Le guide PDF demandé n\'est pas disponible pour cet espace.');
        }

        return response()->file($guide['absolute_path'], [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$guide['download_filename'].'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function download(string $panel): BinaryFileResponse
    {
        $guide = $this->guideCatalog->findAvailableForPanel($panel);

        if ($guide === null) {
            abort(404, 'Le guide PDF demandé n\'est pas disponible pour cet espace.');
        }

        return response()->download(
            $guide['absolute_path'],
            $guide['download_filename'],
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
