<?php

namespace App\Listeners;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentCategory;
use App\Enums\EntrepreneurStatus;
use App\Enums\FormType;
use App\Enums\ProjectStatus;
use App\Mail\ApplicationReceivedMail;
use App\Mail\FounderWelcomeMail;
use App\Mail\NewApplicationAlertMail;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Document;
use App\Models\Entrepreneur;
use App\Models\Form;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\TimelineEvent;
use App\Models\User;
use App\Services\SaeGenderBreakdownService;
use App\Support\CountryCatalog;
use App\Support\EntrepreneurCompletionChecker;
use App\Support\FormSubmissionRedirectResolver;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\Events\SubmissionReceived;

class HandleCandidatureSubmission
{
    /**
     * Traite les soumissions de formulaires de type CANDIDATURE générées
     * par le moteur natif Packstub FormBuilder.
     */
    public function handle(SubmissionReceived $event): void
    {
        $form = $event->form;

        // Ne traiter que les formulaires de candidature
        if ($form->type !== FormType::CANDIDATURE) {
            return;
        }

        $submission = $event->submission;
        $data = (array) ($submission->data ?? []);

        // 1. Résolution du programme et de la cohorte
        $programId = $data['program_id'] ?? $form->program_id;
        $cohortId = $data['cohort_id'] ?? null;

        if (! $programId && ! empty($submission->source_url)) {
            if (preg_match('#/programmes/(\d+)#', $submission->source_url, $matches)) {
                $programId = (int) $matches[1];
            }
        }

        if (! $cohortId && ! empty($submission->source_url)) {
            $parsedQuery = [];
            parse_str(parse_url($submission->source_url, PHP_URL_QUERY) ?? '', $parsedQuery);
            if (! empty($parsedQuery['cohort'])) {
                $cohortId = (int) $parsedQuery['cohort'];
            }
        }

        $program = $programId ? Program::find($programId) : null;
        $cohort = $cohortId
            ? Cohort::find($cohortId)
            : $program?->cohorts()->whereIn('status', ['OUVERTE', 'EN_COURS'])->latest()->first();

        $saeId = $program?->sae_id ?? $form->sae_id;

        DB::beginTransaction();

        try {
            // 2. Résolution obligatoire du compte utilisateur connecté (on ne se repose plus sur le champ email du formulaire)
            $userId = $event->context->userId ?? $submission->user_id ?? Auth::id();
            $user = $userId ? User::find($userId) : null;

            if (! $user) {
                DB::rollBack();

                return;
            }

            // Empêcher la création de comptes/fiches entrepreneur parasites pour les comptes staff (Admin, Responsable SAE, Coach)
            if ($user->isSuperAdmin() || $user->isSaeManager() || $user->isCoach()) {
                DB::rollBack();

                $portalUrl = $user->resolvePrimaryPortal()['url'];
                session()->flash(FormSubmissionRedirectResolver::SESSION_PROJECT_URL_KEY, $portalUrl);
                $form->setAttribute('redirect_url', $portalUrl);

                Notification::make()
                    ->title('Candidature réservée aux comptes entrepreneurs')
                    ->body('Les comptes administrateur, responsable SAE et coach ne peuvent pas déposer de candidature entrepreneur.')
                    ->warning()
                    ->send();

                return;
            }

            // 3. Création ou mise à jour du profil Entrepreneur
            $entrepreneur = Entrepreneur::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->first();

            if (! $entrepreneur && filled($user->email)) {
                $entrepreneur = Entrepreneur::withoutGlobalScopes()
                    ->where('email', $user->email)
                    ->whereNull('user_id')
                    ->first();
            }

            $detectedGender = SaeGenderBreakdownService::extractGenderFromAnswers($data);
            $detectedCountry = CountryCatalog::extractCountryFromAnswers($data);

            if (! $entrepreneur) {
                $fullNameSource = trim((string) ($data['full_name'] ?? $user->name));
                $names = explode(' ', $fullNameSource, 2);
                $entrepreneur = Entrepreneur::create([
                    'user_id' => $user->id,
                    'sae_id' => $saeId,
                    'first_name' => $data['first_name'] ?? ($names[0] ?? 'Candidat'),
                    'last_name' => $data['last_name'] ?? ($names[1] ?? ''),
                    'email' => $user->email,
                    'phone' => $data['phone'] ?? '',
                    'gender' => $detectedGender,
                    'country' => $detectedCountry,
                    'territory' => $data['city'] ?? $data['territory'] ?? 'Dakar',
                    'status' => EntrepreneurStatus::CANDIDAT,
                ]);
            } else {
                $updates = [];
                if (empty($entrepreneur->phone) && ! empty($data['phone'])) {
                    $updates['phone'] = $data['phone'];
                }
                if (empty($entrepreneur->gender) && $detectedGender !== null) {
                    $updates['gender'] = $detectedGender;
                }
                if (empty($entrepreneur->country) && $detectedCountry !== null) {
                    $updates['country'] = $detectedCountry;
                }
                if (empty($entrepreneur->territory) && (! empty($data['city']) || ! empty($data['territory']))) {
                    $updates['territory'] = $data['city'] ?? $data['territory'];
                }
                if (empty($entrepreneur->user_id)) {
                    $updates['user_id'] = $user->id;
                }
                if ($saeId && empty($entrepreneur->sae_id)) {
                    $updates['sae_id'] = $saeId;
                }
                if (! empty($updates)) {
                    $entrepreneur->update($updates);
                }
            }

            if ($saeId && ! $user->saes()->where('saes.id', $saeId)->exists()) {
                $user->saes()->attach($saeId, [
                    'role' => 'ENTREPRENEUR',
                    'status' => 'ACTIVE',
                ]);
            }

            // 4. Création ou association du Projet (Startup) dans la SAE cible
            $projectName = $data['project_name'] ?? ('Projet '.$entrepreneur->first_name);

            $projectQuery = Project::withoutGlobalScopes()
                ->where('entrepreneur_id', $entrepreneur->id)
                ->where('name', $projectName);

            if ($saeId) {
                $projectQuery->where('sae_id', $saeId);
            }

            $project = $projectQuery->first();

            if (! $project) {
                $project = Project::create([
                    'sae_id' => $saeId,
                    'entrepreneur_id' => $entrepreneur->id,
                    'name' => $projectName,
                    'sector' => $data['sector'] ?? 'Général',
                    'pitch' => $data['pitch'] ?? '',
                    'team_size' => (int) ($data['team_size'] ?? 1) ?: 1,
                    'status' => ProjectStatus::CANDIDAT,
                    'current_level_id' => $program?->level_id,
                    'current_level_entered_at' => now(),
                ]);
            }

            // 5. Traitement des pièces jointes (Pitch Deck)
            $pitchDeck = $data['pitch_deck'] ?? null;
            if (is_array($pitchDeck)) {
                $pitchDeck = reset($pitchDeck);
            }

            // 6. Extraction des réponses spécifiques (hors champs standards)
            $standardKeys = [
                'full_name', 'first_name', 'last_name', 'email', 'phone', 'gender', 'city',
                'project_name', 'sector', 'pitch', 'team_size', 'website',
                'motivation', 'needs', 'pitch_deck', 'program_id', 'cohort_id',
                '_fb_website', '_fb_token',
            ];

            $customAnswers = array_diff_key($data, array_flip($standardKeys));

            $commentBody = "Motivation du candidat :\n".($data['motivation'] ?? 'Non renseignée');
            if (! empty($data['needs'])) {
                $needs = is_array($data['needs']) ? implode(', ', $data['needs']) : $data['needs'];
                $commentBody .= "\n\nBesoins identifiés : ".$needs;
            }
            if ($pitchDeck) {
                $deckUrl = str_starts_with((string) $pitchDeck, 'http') ? $pitchDeck : asset("storage/{$pitchDeck}");
                $commentBody .= "\nPitch deck déposé : ".$deckUrl;
            }
            if (! empty($customAnswers)) {
                $commentBody .= "\n\n--- Questions spécifiques de la structure ---\n";
                foreach ($customAnswers as $key => $val) {
                    $valStr = is_array($val) ? implode(', ', $val) : (string) $val;
                    $commentBody .= "• {$key} : {$valStr}\n";
                }
            }

            // 7. Enregistrement officiel de la candidature (idempotent)
            $existingApplication = Application::where('entrepreneur_id', $entrepreneur->id)
                ->where('program_id', $program?->id)
                ->where('cohort_id', $cohort?->id)
                ->where('project_id', $project->id)
                ->first();

            $application = $existingApplication;
            $isNewApplication = false;

            if (! $existingApplication) {
                $application = Application::create([
                    'sae_id' => $saeId,
                    'program_id' => $program?->id,
                    'cohort_id' => $cohort?->id,
                    'form_id' => $form->id,
                    'answers' => $customAnswers,
                    'entrepreneur_id' => $entrepreneur->id,
                    'project_id' => $project->id,
                    'status' => ApplicationStatus::SOUMISE,
                    'submitted_at' => now(),
                    'comment' => $commentBody,
                ]);
                $isNewApplication = true;

                // 7.1 Enregistrement du Pitch Deck dans la GED de la candidature
                if (! empty($pitchDeck) && is_string($pitchDeck)) {
                    $diskName = config('packstub-form-builder.uploads.disk', 'local');
                    $fileSize = Storage::disk($diskName)->exists($pitchDeck) ? Storage::disk($diskName)->size($pitchDeck) : null;
                    $originalName = pathinfo($pitchDeck, PATHINFO_BASENAME);
                    if (str_contains($originalName, '_')) {
                        $originalName = substr($originalName, strpos($originalName, '_') + 1);
                    }

                    Document::create([
                        'sae_id' => $saeId,
                        'documentable_type' => Application::class,
                        'documentable_id' => $application->id,
                        'category' => DocumentCategory::CANDIDATURE,
                        'title' => 'Pitch Deck — '.($project->name ?? 'Projet'),
                        'disk' => $diskName,
                        'path' => $pitchDeck,
                        'original_name' => $originalName ?: 'pitch_deck.pdf',
                        'size' => $fileSize,
                        'version' => 1,
                        'uploaded_by_id' => $user->id,
                    ]);
                }

                // 8. Traçabilité dans la timeline du projet
                TimelineEvent::create([
                    'sae_id' => $saeId,
                    'project_id' => $project->id,
                    'entrepreneur_id' => $entrepreneur->id,
                    'title' => 'Candidature officielle déposée : '.($program?->name ?? 'Programme'),
                    'description' => 'Le dossier de candidature a été validé et transmis au comité de sélection via le formulaire standardisé/personnalisé.',
                    'type' => 'MILESTONE',
                    'icon' => 'heroicon-m-document-text',
                ]);
            }

            // 9. Association de l'utilisateur à la soumission
            if (! $submission->user_id) {
                $submission->update(['user_id' => $user->id]);
            }

            DB::commit();

            // 10. Connexion automatique de l'utilisateur si non connecté
            if (! Auth::check()) {
                Auth::login($user);
            }

            $sae = $saeId ? Sae::find($saeId) : null;

            // 10b. Vérification de la complétion (projet puis profil) et décision de redirection
            $freshEntrepreneur = $entrepreneur->fresh() ?? $entrepreneur;
            $freshProject = $project->fresh() ?? $project;

            $completion = EntrepreneurCompletionChecker::evaluate(
                profileValues: $freshEntrepreneur->only(array_keys(EntrepreneurCompletionChecker::PROFILE_FIELDS)),
                projectValues: $freshProject->only(array_keys(EntrepreneurCompletionChecker::PROJECT_FIELDS)),
            );

            $projectEditUrl = $sae
                ? route('filament.entrepreneur.resources.projects.edit', [
                    'tenant' => $sae->slug,
                    'record' => $freshProject->id,
                ])
                : null;

            $profileUrl = $sae
                ? route('filament.entrepreneur.pages.profile-page', [
                    'tenant' => $sae->slug,
                ])
                : null;

            $defaultPortalUrl = filled($form->redirect_url)
                ? (string) $form->redirect_url
                : ($sae
                    ? route('filament.entrepreneur.pages.dashboard', ['tenant' => $sae->slug])
                    : Form::DEFAULT_REDIRECT_URL);

            $redirectDecision = FormSubmissionRedirectResolver::resolveForCandidature(
                isProjectComplete: $completion['project_complete'],
                isProfileComplete: $completion['profile_complete'],
                projectEditUrl: $projectEditUrl,
                profileUrl: $profileUrl,
                portalUrl: $defaultPortalUrl,
            );

            session()->flash(
                FormSubmissionRedirectResolver::SESSION_PROJECT_URL_KEY,
                $redirectDecision['url'],
            );

            // Applique en mémoire la cible de redirection pour que Packstub redirige immédiatement
            $form->setAttribute('redirect_url', $redirectDecision['url']);

            if ($redirectDecision['forced']) {
                $noticeBody = ! $completion['project_complete']
                    ? 'Votre candidature est enregistrée. Veuillez compléter tous les champs de votre fiche projet.'
                    : 'Votre candidature est enregistrée. Veuillez compléter tous les champs de votre profil entrepreneur.';

                Notification::make()
                    ->title('Action requise pour finaliser votre dossier')
                    ->body($noticeBody)
                    ->warning()
                    ->send();
            }

            if (! $isNewApplication || ! $application) {
                return;
            }

            // 11. Notification in-app & Email pour l'entrepreneur
            Notification::make()
                ->title('Candidature enregistrée avec succès')
                ->body("Votre dossier de candidature pour le programme {$program?->name} a été officiellement transmis.")
                ->success()
                ->sendToDatabase($user);

            if ($user->wasRecentlyCreated) {
                Mail::to($user->email)
                    ->queue(new FounderWelcomeMail($user, $entrepreneur));
            }

            Mail::to($user->email)
                ->queue(new ApplicationReceivedMail($application));

            // 12. Notification in-app & Email aux seuls responsables de la SAE
            if ($sae) {
                $saeResponsibles = $sae->getResponsibles();

                foreach ($saeResponsibles as $responsible) {
                    if ($responsible->id === $user->id) {
                        continue;
                    }

                    Notification::make()
                        ->title('Nouvelle candidature reçue')
                        ->body("{$entrepreneur->full_name} a déposé une candidature pour le programme '{$program?->name}'.")
                        ->icon('heroicon-o-clipboard-document-check')
                        ->info()
                        ->sendToDatabase($responsible);

                    if ($responsible->email) {
                        Mail::to($responsible->email)
                            ->queue(new NewApplicationAlertMail($application));
                    }
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
        }
    }
}
