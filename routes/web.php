<?php

use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Api\McpOAuthController;
use App\Http\Controllers\CoachInvitationController;
use App\Http\Controllers\DevLoginController;
use App\Http\Controllers\EntrepreneurInvitationController;
use App\Http\Controllers\Public\AccompanimentToolPublicController;
use App\Http\Controllers\Public\CoachJoinRequestPublicController;
use App\Http\Controllers\Public\CohortPublicController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\OpportunityPublicController;
use App\Http\Controllers\Public\OrientationController;
use App\Http\Controllers\Public\ProgramPublicController;
use App\Http\Controllers\Public\StructurePublicController;
use App\Http\Controllers\Sae\ReportPrintController;
use App\Http\Controllers\UnifiedInvitationController;
use App\Http\Controllers\UserGuidePdfController;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Routes Publiques Institutionnelles — Hubs Africa
|--------------------------------------------------------------------------
*/

// Accueil Institutionnelle avec métriques d'impact
Route::get('/', [HomeController::class, 'index'])->name('home');

// Programmes d'Accompagnement & Candidatures
Route::get('/programmes', [ProgramPublicController::class, 'index'])->name('public.programmes');
Route::get('/programmes/{id}', [ProgramPublicController::class, 'show'])->name('public.programme.detail');
Route::get('/programmes/{id}/candidater', [ProgramPublicController::class, 'candidater'])
    ->middleware('auth')
    ->name('public.programme.candidater');

// Accès Direct & Candidature à une Cohorte / Promotion spécifique
Route::get('/join/cohort/{id}', [CohortPublicController::class, 'join'])->name('public.cohort.join.clean');
Route::get('/cohortes/{id}/rejoindre', [CohortPublicController::class, 'join'])->name('public.cohort.join');
Route::post('/cohortes/{id}/login', [CohortPublicController::class, 'login'])->name('public.cohort.login');
Route::post('/cohortes/{id}/register', [CohortPublicController::class, 'register'])->name('public.cohort.register');

// Annuaire & Fiches des Structures d'Accompagnement (SAEs)
Route::get('/structures', [StructurePublicController::class, 'index'])->name('public.structures');
Route::get('/structures/{id}', [StructurePublicController::class, 'show'])->name('public.structure.detail');

// Opportunités & Appels à Projets (Publiés par les SAEs)
Route::get('/opportunites', [OpportunityPublicController::class, 'index'])->name('public.opportunities');
Route::get('/opportunites/{slug}', [OpportunityPublicController::class, 'show'])->name('public.opportunities.detail');

// Outils d'Accompagnement (Documents & Liens Drive partagés par les SAEs)
Route::get('/outils', [AccompanimentToolPublicController::class, 'index'])->name('public.outils');
Route::get('/outils/{slug}/acces', [AccompanimentToolPublicController::class, 'access'])->name('public.outils.access');
Route::post('/outils/{slug}/demander', [AccompanimentToolPublicController::class, 'requestAccess'])->middleware('auth')->name('public.outils.request');
Route::post('/outils/{slug}/payer', [AccompanimentToolPublicController::class, 'initiatePayment'])->middleware('auth')->name('public.outils.pay');
Route::match(['get', 'post'], '/outils/paiement/callback/{reference}', [AccompanimentToolPublicController::class, 'paymentCallback'])->name('public.outils.payment.callback');

// Portail d'Orientation & Choix de Profil
Route::get('/rejoindre', [OrientationController::class, 'index'])->name('public.rejoindre');
Route::redirect('/account-type-selection', '/rejoindre');

// Candidature Coach / Demande d'adhésion à une structure SAE
Route::get('/coach/postuler', [CoachJoinRequestPublicController::class, 'create'])->name('public.coach.join');
Route::post('/coach/postuler', [CoachJoinRequestPublicController::class, 'store'])->name('public.coach.join.store');

// Parcours d'embarquement unifié et neutre (Coach & Entrepreneur)
Route::get('/join/{token}', [UnifiedInvitationController::class, 'show'])->name('invitation.join');
Route::post('/join/{token}', [UnifiedInvitationController::class, 'register'])->name('invitation.register');

// Rétrocompatibilité avec les liens et tests existants
Route::get('/coach/invite/{token}', [CoachInvitationController::class, 'show'])->name('coach.invite');
Route::post('/coach/invite/{token}', [CoachInvitationController::class, 'register'])->name('coach.invite.register');

Route::get('/entrepreneur/invite/{token}', [EntrepreneurInvitationController::class, 'show'])->name('entrepreneur.invite');
Route::post('/entrepreneur/invite/{token}', [EntrepreneurInvitationController::class, 'register'])->name('entrepreneur.invite.register');

Route::get('/register/coach', function (Request $request) {
    $token = $request->query('token');

    return $token
        ? redirect()->route('invitation.join', ['token' => $token])
        : redirect()->route('public.coach.join');
});

// Accès direct et sécurisé au portail entrepreneur pour le Super Admin (Impersonation)
Route::middleware(['auth'])->prefix('auth/impersonate')->name('admin.impersonate.')->group(function () {
    Route::get('/entrepreneur/{entrepreneur}', [ImpersonationController::class, 'impersonateEntrepreneur'])->name('entrepreneur');
    Route::get('/stop', [ImpersonationController::class, 'stopImpersonating'])->name('stop');
});

// Téléchargement sécurisé des sauvegardes BDD (Super Admin uniquement)
// URL opaque sans extension (.sql/.gz) ni mot-clé sensible pour éviter les faux positifs WAF (LWS Protect / ModSecurity)
Route::middleware(['auth'])->prefix('hubs-hq/exports')->name('admin.database-backups.')->group(function () {
    Route::get('/{token}', [DatabaseBackupController::class, 'download'])
        ->where('token', '[a-f0-9]{64}')
        ->name('download');
});

// Redirection conviviale pour l'espace Coach/Mentor
Route::redirect('/mentor', '/coach');

// Redirection conviviale pour l'espace Hubs-HQ (Super Admin)
Route::redirect('/admin', '/hubs-hq');
Route::redirect('/admin/{any}', '/hubs-hq/{any}')->where('any', '.*');

// Comptes de Démonstration & Connexion Instantanée 1-Clic
Route::get('/comptes-test', [DevLoginController::class, 'index'])->name('dev.comptes');
Route::get('/demo', [DevLoginController::class, 'index'])->name('dev.demo');
Route::get('/demo/login', [DevLoginController::class, 'login'])->name('dev.login');
Route::get('/demo/logout', [DevLoginController::class, 'logout'])->name('dev.logout');

// Guides Utilisateur PDF (lecture intégrée et téléchargement)
Route::middleware(['auth'])->prefix('guides-utilisateur')->name('user-guides.')->group(function () {
    Route::get('/{panel}/apercu', [UserGuidePdfController::class, 'preview'])
        ->where('panel', '[a-z0-9-]+')
        ->name('preview');
    Route::get('/{panel}/telecharger', [UserGuidePdfController::class, 'download'])
        ->where('panel', '[a-z0-9-]+')
        ->name('download');
});

// Édition & Exportation des Rapports Institutionnels SAE (Impression haute fidélité, HTML autonome & CSV)
Route::middleware(['auth'])->prefix('sae/{tenant:slug}/rapports')->name('sae.reports.')->group(function () {
    Route::get('/impact/print', [ReportPrintController::class, 'impactPrint'])->name('impact.print');
    Route::get('/impact/download', [ReportPrintController::class, 'impactDownload'])->name('impact.download');
    Route::get('/impact/csv', [ReportPrintController::class, 'impactCsv'])->name('impact.csv');

    Route::get('/analytics/print', [ReportPrintController::class, 'analyticsPrint'])->name('analytics.print');
    Route::get('/analytics/download', [ReportPrintController::class, 'analyticsDownload'])->name('analytics.download');
    Route::get('/analytics/csv', [ReportPrintController::class, 'analyticsCsv'])->name('analytics.csv');
});

// Déploiement temporaire : exécution forcée des migrations en production
Route::get('/maintenance/migrate-force', function (Request $request) {
    $expectedSecret = env('MIGRATION_SECRET', 'hubsafrica-migrate-force-2026');
    $providedKey = $request->query('key');

    $isAuthorized = ($providedKey && hash_equals($expectedSecret, (string) $providedKey))
        || (auth()->check() && method_exists(auth()->user(), 'isSuperAdmin') && auth()->user()->isSuperAdmin());

    if (! $isAuthorized) {
        abort(403, 'Accès interdit. Clé de migration requise (?key=...) ou session Super Admin requise.');
    }

    try {
        Artisan::call('migrate', [
            '--force' => true,
        ]);
        $output = Artisan::output();

        return response("<pre style='background:#0f172a;color:#38bdf8;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== MIGRATIONS EXÉCUTÉES AVEC SUCCÈS ===\n\n".e($output).'</pre>');
    } catch (Throwable $e) {
        return response("<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ERREUR MIGRATION ===\n\n".e($e->getMessage())."\n\n".e($e->getTraceAsString()).'</pre>', 500);
    }
})->name('maintenance.migrate.force');

// Déploiement / Maintenance : exécution de php artisan serve (en arrière-plan) ou optimisation serveur
Route::get('/maintenance/serve', function (Request $request) {
    $expectedSecret = env('MIGRATION_SECRET', 'hubsafrica-migrate-force-2026');
    $providedKey = $request->query('key');

    $isAuthorized = ($providedKey && hash_equals($expectedSecret, (string) $providedKey))
        || (auth()->check() && method_exists(auth()->user(), 'isSuperAdmin') && auth()->user()->isSuperAdmin());

    if (! $isAuthorized) {
        abort(403, 'Accès interdit. Clé de maintenance requise (?key=...) ou session Super Admin requise.');
    }

    try {
        $host = $request->query('host', '127.0.0.1');
        $port = (int) $request->query('port', 8000);
        $basePath = base_path();
        $phpBinary = PHP_BINARY ?: 'php';

        if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen("start /B \"\" \"{$phpBinary}\" \"{$basePath}\\artisan\" serve --host={$host} --port={$port}", 'r'));
        } else {
            exec(escapeshellcmd($phpBinary).' '.escapeshellarg($basePath.'/artisan').' serve --host='.escapeshellarg((string) $host).' --port='.$port.' > /dev/null 2>&1 &');
        }

        return response("<pre style='background:#0f172a;color:#34d399;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== SERVEUR ARTISAN LANCÉ EN ARRIÈRE-PLAN ===\n\nCommande : php artisan serve --host=".e((string) $host)." --port={$port}\nRépertoire : ".e($basePath).'</pre>');
    } catch (Throwable $e) {
        return response("<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ERREUR SERVE ===\n\n".e($e->getMessage())."\n\n".e($e->getTraceAsString()).'</pre>', 500);
    }
})->name('maintenance.serve');

// Déploiement / Maintenance : création du lien symbolique public/storage (php artisan storage:link)
$storageLinkHandler = function (Request $request) {
    $expectedSecret = env('MIGRATION_SECRET', 'hubsafrica-migrate-force-2026');
    $providedKey = $request->query('key');

    $isAuthorized = ($providedKey && hash_equals($expectedSecret, (string) $providedKey))
        || auth()->check();

    if (! $isAuthorized) {
        abort(403, 'Accès interdit. Clé de maintenance requise (?key=...) ou session utilisateur active requise.');
    }

    try {
        Artisan::call('storage:link', [
            '--force' => true,
        ]);
        $output = Artisan::output();

        Artisan::call('config:clear');

        return response("<pre style='background:#0f172a;color:#34d399;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== STORAGE:LINK EXÉCUTÉ AVEC SUCCÈS ===\n\n".e($output)."\nCache de configuration nettoyé (config:clear).</pre>");
    } catch (Throwable $e) {
        return response("<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ERREUR STORAGE:LINK ===\n\n".e($e->getMessage())."\n\n".e($e->getTraceAsString()).'</pre>', 500);
    }
};

Route::get('/maintenance/storage-link', $storageLinkHandler)->name('maintenance.storage.link');
Route::get('/storage-link', $storageLinkHandler)->name('storage.link');

// Maintenance : correction des statuts des candidats (ACTIF/ACTIVE -> CANDIDAT) et accès portail
Route::get('/maintenance/fix-candidate-stats', function (Request $request) {
    $expectedSecret = env('MIGRATION_SECRET', 'hubsafrica-migrate-force-2026');
    $providedKey = $request->query('key');

    $isAuthorized = ($providedKey && hash_equals($expectedSecret, (string) $providedKey))
        || auth()->user()?->isSuperAdmin();

    if (! $isAuthorized) {
        abort(403, 'Accès interdit. Clé de maintenance requise (?key=...) ou session Super Admin requise.');
    }

    try {
        $isDryRun = $request->boolean('dry_run') || $request->boolean('dry-run');

        Artisan::call('sae:fix-candidate-stats', $isDryRun ? ['--dry-run' => true] : []);
        $output = Artisan::output();

        $title = $isDryRun
            ? '=== SIMULATION SAE:FIX-CANDIDATE-STATS (--dry-run) ==='
            : '=== SAE:FIX-CANDIDATE-STATS EXÉCUTÉ AVEC SUCCÈS ===';

        return response("<pre style='background:#0f172a;color:#34d399;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>{$title}\n\n".e($output).'</pre>');
    } catch (Throwable $e) {
        return response("<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ERREUR SAE:FIX-CANDIDATE-STATS ===\n\n".e($e->getMessage())."\n\n".e($e->getTraceAsString()).'</pre>', 500);
    }
})->name('maintenance.fix.candidate.stats');

// Maintenance : test d'envoi d'e-mail SMTP (synchrone par défaut ou via Queue avec &queued=1)
// Lien complet (envoi direct SMTP) :
// https://www.hubsafrica.saeicubetech.com/maintenance/test-mail?to=ton-email@domaine.com&key=hubsafrica-migrate-force-2026
// Lien complet (test via Queue Job) :
// https://www.hubsafrica.saeicubetech.com/maintenance/test-mail?to=ton-email@domaine.com&queued=1&key=VOTRE_CLE_MIGRATION_SECRET
// (Si vous êtes déjà connecté en Super Admin, le paramètre &key=... est optionnel.)
Route::get('/maintenance/test-mail', function (Request $request) {
    $expectedSecret = env('MIGRATION_SECRET', 'hubsafrica-migrate-force-2026');
    $providedKey = $request->query('key');

    $isAuthorized = ($providedKey && hash_equals($expectedSecret, (string) $providedKey))
        || auth()->user()?->isSuperAdmin();

    if (! $isAuthorized) {
        abort(403, 'Accès interdit. Clé de maintenance requise (?key=...) ou session Super Admin requise.');
    }

    $recipient = trim((string) $request->query('to', auth()->user()?->email ?? ''));

    if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        return response(
            "<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ADRESSE E-MAIL INVALIDE OU MANQUANTE ===\n\nAjoutez ?to=adresse@domaine.com dans l'URL.</pre>",
            422,
        );
    }

    $useQueue = $request->boolean('queued');
    $mailer = (string) config('mail.default');
    $fromAddress = (string) config('mail.from.address');
    $smtpHost = (string) config("mail.mailers.{$mailer}.host", '—');
    $smtpPort = (string) config("mail.mailers.{$mailer}.port", '—');
    $subject = 'Test e-mail Hubs Africa ('.($useQueue ? 'Queue' : 'Direct').' — '.now()->format('d/m/Y H:i:s').')';
    $body = "Ceci est un e-mail de test envoyé depuis Hubs Africa.\nMode : ".($useQueue ? 'File d\'attente (Queue)' : 'Envoi direct (Sync)')."\nMailer : {$mailer}\nDate : ".now()->toDateTimeString();

    try {
        if ($useQueue) {
            dispatch(static function () use ($recipient, $subject, $body): void {
                Mail::raw($body, static function ($message) use ($recipient, $subject): void {
                    $message->to($recipient)->subject($subject);
                });
            });
        } else {
            Mail::raw($body, static function ($message) use ($recipient, $subject): void {
                $message->to($recipient)->subject($subject);
            });
        }

        $statusLine = $useQueue
            ? '=== E-MAIL DE TEST MIS EN FILE D\'ATTENTE (QUEUE) ==='
            : '=== E-MAIL DE TEST ENVOYÉ AVEC SUCCÈS ===';

        $details = implode("\n", [
            $statusLine,
            '',
            "Destinataire : {$recipient}",
            'Mode         : '.($useQueue ? 'Queue ('.config('queue.default').')' : 'Direct (SMTP synchrone)'),
            "Mailer       : {$mailer}",
            "Expéditeur   : {$fromAddress}",
            "Serveur SMTP : {$smtpHost}:{$smtpPort}",
            'Date         : '.now()->toDateTimeString(),
        ]);

        return response("<pre style='background:#0f172a;color:#34d399;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>".e($details).'</pre>');
    } catch (Throwable $e) {
        return response(
            "<pre style='background:#450a0a;color:#fca5a5;padding:20px;border-radius:10px;font-family:monospace;white-space:pre-wrap;'>=== ERREUR ENVOI E-MAIL ===\n\n".e($e->getMessage())."\n\nMailer : ".e($mailer)."\nServeur : ".e($smtpHost).':'.e($smtpPort).'</pre>',
            500,
        );
    }
})->name('maintenance.test.mail');

// Fallback pour servir les fichiers du disque public (et de façon sécurisée les uploads privés form-builder/)
Route::get('/storage/{path}', function (string $path) {
    $cleanPath = ltrim(str_replace('..', '', $path), '/');

    if (Storage::disk('public')->exists($cleanPath)) {
        return Storage::disk('public')->response($cleanPath, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    if (str_starts_with($cleanPath, 'form-builder/')) {
        $formBuilderDisk = config('packstub-form-builder.uploads.disk', 'local');

        if (! Storage::disk($formBuilderDisk)->exists($cleanPath)) {
            abort(404);
        }

        $user = auth()->user();
        if (! $user) {
            abort(403, 'Authentification requise pour accéder à ce document.');
        }

        $document = Document::withoutGlobalScopes()->with('sae')->where('path', $cleanPath)->first();
        $isAuthorized = $user->isSuperAdmin()
            || ($document && (
                (int) $document->uploaded_by_id === (int) $user->id
                || ($document->sae && (
                    (int) $document->sae->owner_id === (int) $user->id
                    || $user->saes()->where('saes.id', $document->sae_id)->exists()
                ))
            ))
            || (! $document && ($user->isSaeManager() || $user->coachProfile()->exists()));

        if (! $isAuthorized) {
            abort(403, 'Accès non autorisé à ce document.');
        }

        return Storage::disk($formBuilderDisk)->response($cleanPath);
    }

    abort(404);
})->where('path', '.*')->name('storage.public.fallback');

// Découverte OAuth 2.0 (RFC 8414 & RFC 9728 pour Claude / MCP)
Route::get('/.well-known/oauth-authorization-server', [McpOAuthController::class, 'authorizationServerMetadata'])->name('oauth.metadata.server');
Route::get('/.well-known/oauth-authorization-server/{path}', [McpOAuthController::class, 'authorizationServerMetadata'])
    ->where('path', '.*')
    ->name('mcp.oauth.authorization-server.nested');
Route::get('/.well-known/oauth-protected-resource', [McpOAuthController::class, 'protectedResourceMetadata'])->name('oauth.metadata.resource');
Route::get('/.well-known/oauth-protected-resource/{path}', [McpOAuthController::class, 'protectedResourceMetadata'])
    ->where('path', '.*')
    ->name('mcp.oauth.protected-resource.nested');

// Alias racine pour les clients MCP qui utilisent /authorize, /token et /register par défaut
Route::get('/authorize', [McpOAuthController::class, 'authorize'])->name('oauth.authorize.root');
Route::post('/token', [McpOAuthController::class, 'token'])->name('oauth.token.root');
Route::post('/register', [McpOAuthController::class, 'register'])->name('oauth.register.root');

// OAuth 2.0 Connecteurs IA (Claude & ChatGPT)
Route::prefix('oauth')->group(function () {
    Route::get('/authorize', [McpOAuthController::class, 'authorize'])->name('oauth.authorize');
    Route::post('/authorize/approve', [McpOAuthController::class, 'approve'])->name('oauth.approve');
    Route::post('/authorize/deny', [McpOAuthController::class, 'deny'])->name('oauth.deny');
    Route::post('/token', [McpOAuthController::class, 'token'])->name('oauth.token');
    Route::post('/register', [McpOAuthController::class, 'register'])->name('oauth.register');
});
