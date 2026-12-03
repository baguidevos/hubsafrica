<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DatabaseDumpService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DatabaseBackupController extends Controller
{
    public function __construct(private readonly DatabaseDumpService $dumpService) {}

    /**
     * Télécharge une sauvegarde existante depuis le stockage privé via son jeton opaque (Super Admin uniquement).
     */
    public function download(Request $request, string $token): BinaryFileResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Accès réservé aux Super Administrateurs Hubs Africa.');
        }

        try {
            $backup = $this->dumpService->resolveBackupByToken($token);
        } catch (InvalidArgumentException) {
            abort(400, 'Jeton de sauvegarde invalide.');
        } catch (RuntimeException) {
            abort(404, 'Sauvegarde introuvable.');
        }

        return response()->download($backup['path'], $backup['filename'], [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
