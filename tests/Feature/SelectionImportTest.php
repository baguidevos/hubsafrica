<?php

use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\EntrepreneurStatus;
use App\Enums\ProgramStatus;
use App\Enums\ProjectStatus;
use App\Filament\Sae\Pages\SelectionImportPage;
use App\Filament\Sae\Resources\Applications\Pages\ListApplications;
use App\Jobs\SendSelectionAdmissionEmailsJob;
use App\Jobs\SendSelectionRejectionEmailsJob;
use App\Mail\ApplicationAdmittedMail;
use App\Mail\ApplicationDecisionMail;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\Entrepreneur;
use App\Models\Level;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\SelectionImportBatch;
use App\Models\SelectionImportItem;
use App\Models\User;
use App\Services\SelectionImportService;
use App\Services\SelectionSpreadsheetService;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * Crée une structure SAE complète (SAE, niveau, programme, cohorte et acteur).
 *
 * @return array{sae: Sae, level: Level, program: Program, cohort: Cohort, actor: User}
 */
function createSelectionContext(string $suffix = 'a'): array
{
    $actor = User::factory()->create([
        'name' => "Responsable SAE {$suffix}",
        'email' => "responsable.{$suffix}@sae.test",
    ]);

    $sae = Sae::create([
        'owner_id' => $actor->id,
        'name' => "SAE Incubateur {$suffix}",
        'slug' => "sae-incubateur-{$suffix}-".uniqid(),
    ]);
    $actor->saes()->attach($sae->id, ['role' => 'RESPONSABLE', 'status' => 'ACTIVE']);

    $level = Level::create([
        'sae_id' => $sae->id,
        'name' => "Incubation {$suffix}",
        'order' => 1,
    ]);

    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => "Programme Innovation {$suffix}",
        'status' => ProgramStatus::ACTIF,
        'level_id' => $level->id,
        'capacity' => 30,
        'start_date' => now()->addMonth(),
        'end_date' => now()->addMonths(6),
    ]);

    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => "Cohorte 2026 {$suffix}",
        'status' => CohortStatus::OUVERTE,
        'capacity' => 20,
        'start_date' => now()->addMonth(),
        'end_date' => now()->addMonths(6),
    ]);

    return [
        'sae' => $sae,
        'level' => $level,
        'program' => $program,
        'cohort' => $cohort,
        'actor' => $actor,
    ];
}

/**
 * Crée un candidat (User, Entrepreneur, Project, Application) dans la cohorte donnée.
 */
function createCandidateApplication(
    Sae $sae,
    Program $program,
    Cohort $cohort,
    string $email,
    ApplicationStatus $status = ApplicationStatus::SOUMISE,
    string $firstName = 'Amina',
    string $lastName = 'Kone',
    string $projectName = 'Projet Horizon',
): Application {
    $user = User::factory()->create([
        'name' => "{$firstName} {$lastName}",
        'email' => $email,
    ]);

    $entrepreneur = Entrepreneur::create([
        'sae_id' => $sae->id,
        'user_id' => $user->id,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'gender' => 'F',
        'city' => 'Dakar',
        'status' => EntrepreneurStatus::CANDIDAT,
    ]);

    $project = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $entrepreneur->id,
        'name' => $projectName,
        'sector' => 'Tech',
        'territory' => 'Sénégal',
        'status' => ProjectStatus::CANDIDAT,
    ]);

    return Application::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'cohort_id' => $cohort->id,
        'project_id' => $project->id,
        'entrepreneur_id' => $entrepreneur->id,
        'status' => $status,
        'submitted_at' => now(),
    ]);
}

/**
 * Construit un véritable fichier .xlsx via ZipArchive (sharedStrings + inlineStr + valeurs numériques).
 */
function createTempXlsxFile(): string
{
    $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_import_'.uniqid().'.xlsx';

    $sharedStringsXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="7" uniqueCount="7">
    <si><t>ID Candidature</t></si>
    <si><t>Adresse E-mail</t></si>
    <si><t>Note Jury</t></si>
    <si><t>Commentaire</t></si>
    <si><t>AIDA.DIALLO@EXAMPLE.COM</t></si>
    <si><t>Très bon dossier</t></si>
    <si><t>moussa@example.com</t></si>
</sst>
XML;

    $sheetXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <sheetData>
        <row r="1">
            <c r="A1" t="s"><v>0</v></c>
            <c r="B1" t="s"><v>1</v></c>
            <c r="C1" t="s"><v>2</v></c>
            <c r="D1" t="s"><v>3</v></c>
        </row>
        <row r="2">
            <c r="A2"><v>101</v></c>
            <c r="B2" t="s"><v>4</v></c>
            <c r="C2"><v>88.4</v></c>
            <c r="D2" t="s"><v>5</v></c>
        </row>
        <row r="3">
            <c r="A3"><v>102</v></c>
            <c r="B3" t="s"><v>6</v></c>
            <c r="C3"><v>91</v></c>
            <c r="D3" t="inlineStr"><is><t>Inline comment validé</t></is></c>
        </row>
    </sheetData>
</worksheet>
XML;

    $zip = new ZipArchive;
    $opened = $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    expect($opened)->toBeTrue();

    $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();

    return $tempPath;
}

/**
 * Construit une Application en mémoire sans accès base de données pour tester reconcile().
 */
function makeInMemoryApplication(int $id, ?string $email, ApplicationStatus $status): Application
{
    $application = new Application;
    $application->forceFill([
        'id' => $id,
        'status' => $status,
    ]);

    if ($email !== null) {
        $entrepreneur = new Entrepreneur;
        $entrepreneur->forceFill(['email' => $email]);
        $application->setRelation('entrepreneur', $entrepreneur);
    } else {
        $application->setRelation('entrepreneur', null);
    }

    return $application;
}

// =========================================================================
// 1. PARSING CSV & XLSX
// =========================================================================

test('parseFile lit un CSV UTF-8 BOM avec point-virgule et normalise les en-tetes accentues', function () {
    $service = new SelectionSpreadsheetService;
    $tempCsv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_bom_'.uniqid().'.csv';

    $content = "\xEF\xBB\xBF".implode("\n", [
        'Référence;Adresse E-Mail;Note Finale;Avis Jury',
        '#42;  KOFFI.YAO@EXAMPLE.COM ;84,6;Projet très solide',
        ';;;',
        '77;nadia@example.com;79;Bon potentiel',
    ]);

    file_put_contents($tempCsv, $content);

    try {
        $rows = $service->parseFile($tempCsv);
    } finally {
        @unlink($tempCsv);
    }

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['row_number'])->toBe(2)
        ->and($rows[0]['application_id'])->toBe(42)
        ->and($rows[0]['email'])->toBe('koffi.yao@example.com')
        ->and($rows[0]['score'])->toBe(85)
        ->and($rows[0]['comment'])->toBe('Projet très solide')
        ->and($rows[1]['row_number'])->toBe(4)
        ->and($rows[1]['application_id'])->toBe(77)
        ->and($rows[1]['email'])->toBe('nadia@example.com')
        ->and($rows[1]['score'])->toBe(79);
});

test('parseFile lit un CSV separe par virgules', function () {
    $service = new SelectionSpreadsheetService;
    $tempCsv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_comma_'.uniqid().'.csv';

    $content = implode("\n", [
        'email,score,commentaire',
        'fatou@example.com,92,Excellente traction',
    ]);

    file_put_contents($tempCsv, $content);

    try {
        $rows = $service->parseFile($tempCsv);
    } finally {
        @unlink($tempCsv);
    }

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['email'])->toBe('fatou@example.com')
        ->and($rows[0]['application_id'])->toBeNull()
        ->and($rows[0]['score'])->toBe(92)
        ->and($rows[0]['comment'])->toBe('Excellente traction');
});

test('parseFile lit un fichier xlsx reel genere via ZipArchive avec sharedStrings et inlineStr', function () {
    $service = new SelectionSpreadsheetService;
    $tempXlsx = createTempXlsxFile();

    try {
        $rows = $service->parseFile($tempXlsx);
    } finally {
        @unlink($tempXlsx);
    }

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['row_number'])->toBe(2)
        ->and($rows[0]['application_id'])->toBe(101)
        ->and($rows[0]['email'])->toBe('aida.diallo@example.com')
        ->and($rows[0]['score'])->toBe(88)
        ->and($rows[0]['comment'])->toBe('Très bon dossier')
        ->and($rows[1]['row_number'])->toBe(3)
        ->and($rows[1]['application_id'])->toBe(102)
        ->and($rows[1]['email'])->toBe('moussa@example.com')
        ->and($rows[1]['score'])->toBe(91)
        ->and($rows[1]['comment'])->toBe('Inline comment validé');
});

test('parseFile rejette un format non supporte et un fichier sans colonne identifiante', function () {
    $service = new SelectionSpreadsheetService;

    $unsupportedPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_bad_'.uniqid().'.txt';
    file_put_contents($unsupportedPath, 'email;score');

    $missingIdentifierCsv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_noid_'.uniqid().'.csv';
    file_put_contents($missingIdentifierCsv, "nom;projet;note\nAida;Agro;85");

    try {
        expect(fn () => $service->parseFile($unsupportedPath))
            ->toThrow(InvalidArgumentException::class, 'SELECTION_UNSUPPORTED_FORMAT');

        expect(fn () => $service->parseFile($missingIdentifierCsv))
            ->toThrow(InvalidArgumentException::class, 'SELECTION_MISSING_IDENTIFIER_COLUMN');
    } finally {
        @unlink($unsupportedPath);
        @unlink($missingIdentifierCsv);
    }
});

// =========================================================================
// 2. DÉCISION PURE (SelectionImportService::reconcile)
// =========================================================================

test('reconcile priorise email, fait un fallback par id, dedoublonne, preserve ACCEPTEE/RETIREE et rejette les statuts en cours', function () {
    $service = new SelectionImportService;

    $cohortApplications = new Collection([
        makeInMemoryApplication(10, 'email.winner@example.com', ApplicationStatus::SOUMISE),
        makeInMemoryApplication(11, 'id.fallback@example.com', ApplicationStatus::EN_EXAMEN),
        makeInMemoryApplication(12, 'reject.soumise@example.com', ApplicationStatus::SOUMISE),
        makeInMemoryApplication(13, 'reject.examen@example.com', ApplicationStatus::EN_EXAMEN),
        makeInMemoryApplication(14, 'reject.attente@example.com', ApplicationStatus::EN_ATTENTE),
        makeInMemoryApplication(15, 'already.accepted@example.com', ApplicationStatus::ACCEPTEE),
        makeInMemoryApplication(16, 'already.withdrawn@example.com', ApplicationStatus::RETIREE),
        makeInMemoryApplication(17, 'already.refused@example.com', ApplicationStatus::REFUSEE),
    ]);

    $parsedRows = [
        // Correspondance prioritaire par email (même si application_id pointe vers #11)
        ['row_number' => 2, 'email' => 'EMAIL.WINNER@example.com', 'application_id' => 11, 'score' => 90, 'comment' => 'Top 1'],
        // Doublon de #10 -> doit être ignoré
        ['row_number' => 3, 'email' => 'email.winner@example.com', 'application_id' => 10, 'score' => 70, 'comment' => 'Doublon'],
        // Fallback par ID car email inconnu
        ['row_number' => 4, 'email' => 'autre@example.com', 'application_id' => 11, 'score' => 84, 'comment' => 'Via ID'],
        // Ligne non reconnue
        ['row_number' => 5, 'email' => 'inconnu@example.com', 'application_id' => 999, 'score' => 80, 'comment' => null],
    ];

    $decision = $service->reconcile($cohortApplications, $parsedRows, rejectRemaining: true);

    expect($decision['matched'])->toHaveCount(2)
        ->and($decision['matched'][0]['application_id'])->toBe(10)
        ->and($decision['matched'][0]['matched_by'])->toBe(SelectionImportItem::MATCHED_BY_EMAIL)
        ->and($decision['matched'][0]['score'])->toBe(90)
        ->and($decision['matched'][1]['application_id'])->toBe(11)
        ->and($decision['matched'][1]['matched_by'])->toBe(SelectionImportItem::MATCHED_BY_ID);

    $toRejectIds = array_column($decision['to_reject'], 'application_id');
    expect($toRejectIds)->toBe([12, 13, 14]);

    $skippedIds = array_column($decision['skipped_already_decided'], 'application_id');
    expect($skippedIds)->toBe([15, 16]);

    expect($decision['unmatched'])->toHaveCount(1)
        ->and($decision['unmatched'][0]['row_number'])->toBe(5)
        ->and($decision['unmatched'][0]['email'])->toBe('inconnu@example.com')
        ->and($decision['summary'])->toBe([
            'total_file_rows' => 4,
            'matched_count' => 2,
            'to_reject_count' => 3,
            'skipped_count' => 2,
            'unmatched_count' => 1,
        ]);

    // Quand rejectRemaining = false, aucun dossier n'est placé dans to_reject
    $decisionWithoutReject = $service->reconcile($cohortApplications, $parsedRows, rejectRemaining: false);
    expect($decisionWithoutReject['to_reject'])->toBeEmpty()
        ->and($decisionWithoutReject['summary']['to_reject_count'])->toBe(0);
});

// =========================================================================
// 3. EXÉCUTION COMPLÈTE & JOBS D'ADMISSION
// =========================================================================

test('execute valide les retenus avec enrollment, rejette les restants en differe et respecte sendAdmissionEmails', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('exec');
    $admittedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'admis@example.com', ApplicationStatus::SOUMISE, 'Mariam', 'Traore', 'SolarTech');
    $rejectedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'nonretenu@example.com', ApplicationStatus::EN_EXAMEN, 'Jean', 'Boko', 'BioPack');
    $preservedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'deja.admis@example.com', ApplicationStatus::ACCEPTEE, 'Salif', 'Ndiaye', 'FinPay');

    $service = new SelectionImportService;

    // Cas 1 : sendAdmissionEmails = false -> aucun job dispatché et aucun email mis en file (rejet différé)
    $batch = $service->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'selection_jury.xlsx',
        parsedRows: [
            ['row_number' => 2, 'email' => 'admis@example.com', 'application_id' => null, 'score' => 89, 'comment' => 'Très convaincant'],
        ],
        rejectRemaining: true,
        sendAdmissionEmails: false,
        defaultRejectionReason: 'Places limitées sur cette cohorte.',
    );

    Queue::assertNotPushed(SendSelectionAdmissionEmailsJob::class);
    Queue::assertNotPushed(SendSelectionRejectionEmailsJob::class);
    Mail::assertNothingQueued();

    $admittedApp->refresh();
    $rejectedApp->refresh();
    $preservedApp->refresh();

    expect($batch->status)->toBe(SelectionImportBatch::STATUS_COMPLETED)
        ->and($batch->matched_count)->toBe(1)
        ->and($batch->rejected_count)->toBe(1)
        ->and($batch->unmatched_count)->toBe(0)
        ->and($batch->admission_emails_dispatched_at)->toBeNull();

    expect($admittedApp->status)->toBe(ApplicationStatus::ACCEPTEE)
        ->and($admittedApp->score)->toBe(89)
        ->and($admittedApp->comment)->toBe('Très convaincant')
        ->and($admittedApp->reviewed_by)->toBe($ctx['actor']->id);

    $enrollment = Enrollment::withoutGlobalScopes()
        ->where('cohort_id', $ctx['cohort']->id)
        ->where('project_id', $admittedApp->project_id)
        ->first();

    expect($enrollment)->not->toBeNull()
        ->and($enrollment->status)->toBe('ACTIF');

    expect($rejectedApp->status)->toBe(ApplicationStatus::REFUSEE)
        ->and($rejectedApp->rejection_reason)->toBe('Places limitées sur cette cohorte.');

    expect($preservedApp->status)->toBe(ApplicationStatus::ACCEPTEE);

    $rejectedItem = $batch->rejectedItems()->first();
    expect($rejectedItem)->not->toBeNull()
        ->and($rejectedItem->application_id)->toBe($rejectedApp->id)
        ->and($rejectedItem->outcome)->toBe(SelectionImportItem::OUTCOME_REJECTED)
        ->and($rejectedItem->email_notified_at)->toBeNull();

    // Cas 2 : sendAdmissionEmails = true -> job dispatché
    $admittedApp2 = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'admis2@example.com', ApplicationStatus::EN_ATTENTE, 'Kady', 'Diop', 'EduFlow');

    $batchWithMail = $service->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'selection_jury_2.xlsx',
        parsedRows: [
            ['row_number' => 2, 'email' => 'admis2@example.com', 'application_id' => null, 'score' => 93, 'comment' => null],
        ],
        rejectRemaining: false,
        sendAdmissionEmails: true,
    );

    Queue::assertPushed(SendSelectionAdmissionEmailsJob::class, fn (SendSelectionAdmissionEmailsJob $job): bool => $job->batchId === $batchWithMail->id);
    expect($batchWithMail->admission_emails_dispatched_at)->not->toBeNull();
});

test('SendSelectionAdmissionEmailsJob envoie ApplicationAdmittedMail sans doublon lors d une relance', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('adm-job');
    $admittedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'admis.mail@example.com', ApplicationStatus::SOUMISE);

    $service = new SelectionImportService;
    $batch = $service->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'admis.csv',
        parsedRows: [
            ['row_number' => 2, 'email' => 'admis.mail@example.com', 'application_id' => null, 'score' => 86, 'comment' => null],
        ],
        rejectRemaining: false,
        sendAdmissionEmails: true,
    );

    (new SendSelectionAdmissionEmailsJob($batch->id))->handle();

    Mail::assertQueued(ApplicationAdmittedMail::class, 1);
    Mail::assertQueued(ApplicationAdmittedMail::class, fn (ApplicationAdmittedMail $mail): bool => $mail->hasTo('admis.mail@example.com'));

    $item = $batch->admittedItems()->first();
    expect($item->email_notified_at)->not->toBeNull();

    // Relance du job : aucun nouvel email ne doit être envoyé
    (new SendSelectionAdmissionEmailsJob($batch->id))->handle();
    Mail::assertQueued(ApplicationAdmittedMail::class, 1);
});

// =========================================================================
// 4. ENVOI DIFFÉRÉ AUX REJETÉS (ANTI-DOUBLON)
// =========================================================================

test('dispatchRejectionEmails met a jour le motif, envoie ApplicationDecisionMail une seule fois et empeche les doublons', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('rej-job');
    createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'retenu@example.com', ApplicationStatus::SOUMISE);
    $rejectedOne = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'rejete1@example.com', ApplicationStatus::SOUMISE);
    $rejectedTwo = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'rejete2@example.com', ApplicationStatus::EN_ATTENTE);

    $service = new SelectionImportService;
    $batch = $service->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'selection.xlsx',
        parsedRows: [
            ['row_number' => 2, 'email' => 'retenu@example.com', 'application_id' => null, 'score' => 88, 'comment' => null],
        ],
        rejectRemaining: true,
        sendAdmissionEmails: false,
    );

    $customReason = 'Votre projet nécessite une phase de maturation supplémentaire avant la prochaine cohorte.';
    $dispatchedCount = $service->dispatchRejectionEmails($batch, $customReason);

    expect($dispatchedCount)->toBe(2);
    Queue::assertPushed(SendSelectionRejectionEmailsJob::class, fn (SendSelectionRejectionEmailsJob $job): bool => $job->batchId === $batch->id);

    $batch->refresh();
    $rejectedOne->refresh();
    $rejectedTwo->refresh();

    expect($batch->rejection_reason)->toBe($customReason)
        ->and($batch->rejection_emails_dispatched_at)->not->toBeNull()
        ->and($rejectedOne->rejection_reason)->toBe($customReason)
        ->and($rejectedTwo->rejection_reason)->toBe($customReason);

    // Exécution réelle du job
    (new SendSelectionRejectionEmailsJob($batch->id))->handle();

    Mail::assertQueued(ApplicationDecisionMail::class, 2);
    Mail::assertQueued(ApplicationDecisionMail::class, fn (ApplicationDecisionMail $mail): bool => $mail->hasTo('rejete1@example.com'));
    Mail::assertQueued(ApplicationDecisionMail::class, fn (ApplicationDecisionMail $mail): bool => $mail->hasTo('rejete2@example.com'));
    Mail::assertNotQueued(ApplicationDecisionMail::class, fn (ApplicationDecisionMail $mail): bool => $mail->hasTo('retenu@example.com'));

    expect($batch->pendingRejectionEmailItems()->count())->toBe(0);

    // Second appel : doit retourner 0 et ne rien re-dispatcher ni renvoyer
    $secondDispatchCount = $service->dispatchRejectionEmails($batch, 'Autre motif ignoré');
    expect($secondDispatchCount)->toBe(0);

    Queue::assertPushed(SendSelectionRejectionEmailsJob::class, 1);

    (new SendSelectionRejectionEmailsJob($batch->id))->handle();
    Mail::assertQueued(ApplicationDecisionMail::class, 2);
});

// =========================================================================
// 5. GÉNÉRATION MODÈLE CSV & EXPORT REJETÉS
// =========================================================================

test('generateTemplateCsv inclut uniquement les candidatures en cours et exportRejectedCsv exporte les rejetes du lot', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('csv-exp');
    $pendingApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'pending@example.com', ApplicationStatus::SOUMISE, 'Oumar', 'Sy', 'AgriCloud');
    $rejectedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'reject.csv@example.com', ApplicationStatus::EN_EXAMEN, 'Awa', 'Fall', 'MediLink');
    $acceptedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'accepted@example.com', ApplicationStatus::ACCEPTEE, 'Moussa', 'Ba', 'DoneProj');

    $spreadsheetService = new SelectionSpreadsheetService;
    $templateCsv = $spreadsheetService->generateTemplateCsv($ctx['cohort']);

    expect(str_starts_with($templateCsv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($templateCsv)->toContain('id_candidature;email;entrepreneur;projet;statut_actuel;note;commentaire')
        ->and($templateCsv)->toContain('pending@example.com')
        ->and($templateCsv)->toContain('reject.csv@example.com')
        ->and($templateCsv)->not->toContain('accepted@example.com');

    $importService = new SelectionImportService;
    $batch = $importService->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'template.csv',
        parsedRows: [
            ['row_number' => 2, 'email' => 'pending@example.com', 'application_id' => $pendingApp->id, 'score' => 81, 'comment' => 'OK'],
        ],
        rejectRemaining: true,
        sendAdmissionEmails: false,
        defaultRejectionReason: 'Capacité atteinte.',
    );

    $exportBeforeMail = $spreadsheetService->exportRejectedCsv($batch);
    expect(str_starts_with($exportBeforeMail, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($exportBeforeMail)->toContain('id_candidature;email;entrepreneur;projet;statut_precedent;motif_rejet;email_envoye_le')
        ->and($exportBeforeMail)->toContain('reject.csv@example.com')
        ->and($exportBeforeMail)->toContain('Capacité atteinte.')
        ->and($exportBeforeMail)->toContain('Non envoyé')
        ->and($exportBeforeMail)->not->toContain('pending@example.com')
        ->and($exportBeforeMail)->not->toContain('accepted@example.com');

    // Après envoi des emails de rejet, le CSV affiche la date d'envoi au lieu de "Non envoyé"
    (new SendSelectionRejectionEmailsJob($batch->id))->handle();
    $exportAfterMail = $spreadsheetService->exportRejectedCsv($batch);
    expect($exportAfterMail)->not->toContain('Non envoyé')
        ->and($exportAfterMail)->toContain((string) $rejectedApp->id);
});

// =========================================================================
// 6. ISOLATION MULTI-TENANT
// =========================================================================

test('un import sur une SAE ne peut ni matcher ni modifier les candidatures d une autre SAE', function () {
    Queue::fake();

    $saeA = createSelectionContext('tenant-a');
    $saeB = createSelectionContext('tenant-b');

    $appA = createCandidateApplication($saeA['sae'], $saeA['program'], $saeA['cohort'], 'cand.a@example.com', ApplicationStatus::SOUMISE);
    $appB = createCandidateApplication($saeB['sae'], $saeB['program'], $saeB['cohort'], 'cand.b@example.com', ApplicationStatus::SOUMISE);

    $service = new SelectionImportService;

    // Tenter d'importer l'email et l'ID d'une candidature de SAE B dans la cohorte de SAE A
    $batch = $service->execute(
        sae: $saeA['sae'],
        cohort: $saeA['cohort'],
        actor: $saeA['actor'],
        fileName: 'cross_tenant.csv',
        parsedRows: [
            ['row_number' => 2, 'email' => 'cand.a@example.com', 'application_id' => $appA->id, 'score' => 85, 'comment' => null],
            ['row_number' => 3, 'email' => 'cand.b@example.com', 'application_id' => $appB->id, 'score' => 95, 'comment' => 'Cross-tenant'],
        ],
        rejectRemaining: true,
        sendAdmissionEmails: false,
    );

    $appA->refresh();
    $appB->refresh();

    expect($batch->status)->toBe(SelectionImportBatch::STATUS_PARTIAL)
        ->and($batch->matched_count)->toBe(1)
        ->and($batch->unmatched_count)->toBe(1)
        ->and($appA->status)->toBe(ApplicationStatus::ACCEPTEE)
        ->and($appB->status)->toBe(ApplicationStatus::SOUMISE);

    // Tenter d'exécuter un import sur une cohorte de SAE B en passant SAE A lève une exception
    expect(fn () => $service->execute(
        sae: $saeA['sae'],
        cohort: $saeB['cohort'],
        actor: $saeA['actor'],
        fileName: 'mismatch.csv',
        parsedRows: [],
    ))->toThrow(InvalidArgumentException::class, 'SELECTION_COHORT_TENANT_MISMATCH');
});

// =========================================================================
// 7. INTERFACE FILAMENT / LIVEWIRE (SelectionImportPage & ListApplications)
// =========================================================================

test('SelectionImportPage est accessible a un membre SAE et refusee aux utilisateurs hors SAE', function () {
    $ctx = createSelectionContext('ui-auth');
    $outsider = User::factory()->create();

    $url = "/sae/{$ctx['sae']->slug}/programmes/selection-import";

    // Invité redirigé vers la connexion
    $this->get($url)->assertRedirect();

    // Utilisateur hors SAE refusé (403 ou 404 selon le garde-fou tenant)
    $outsiderResponse = $this->actingAs($outsider)->get($url);
    expect($outsiderResponse->status())->toBeIn([403, 404]);

    // Responsable de la SAE autorisé
    $this->actingAs($ctx['actor'])
        ->get($url)
        ->assertOk()
        ->assertSee('Import de sélection');
});

test('SelectionImportPage permet de telecharger le modele CSV, analyser un fichier, executer la selection et gerer les rejetes via Livewire', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('ui-flow');
    $admittedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'ui.admis@example.com', ApplicationStatus::SOUMISE, 'Nadia', 'Sarr', 'CleanGrid');
    $rejectedApp = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'ui.rejete@example.com', ApplicationStatus::EN_EXAMEN, 'Benoit', 'Toure', 'AgroLog');

    $this->actingAs($ctx['actor']);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($ctx['sae']);

    $csvContent = implode("\n", [
        'email;note;commentaire',
        'ui.admis@example.com;91;Excellent pitch',
    ]);
    $uploadedCsv = UploadedFile::fake()->createWithContent('jury_selection.csv', $csvContent);

    $component = Livewire::test(SelectionImportPage::class)
        ->assertSuccessful()
        ->set('selectedCohortId', $ctx['cohort']->id)
        ->call('downloadTemplate')
        ->assertFileDownloaded()
        ->set('importFile', $uploadedCsv)
        ->call('analyzeFile')
        ->assertSet('step', 2)
        ->assertSee('ui.admis@example.com')
        ->call('executeImport')
        ->assertSet('step', 3);

    $batchId = $component->get('createdBatchId');
    expect($batchId)->not->toBeNull();

    $admittedApp->refresh();
    $rejectedApp->refresh();

    expect($admittedApp->status)->toBe(ApplicationStatus::ACCEPTEE)
        ->and($admittedApp->score)->toBe(91)
        ->and($rejectedApp->status)->toBe(ApplicationStatus::REFUSEE);

    // Aucun email envoyé automatiquement (rejet différé + sendAdmissionEmails=false par défaut)
    Mail::assertNothingQueued();
    Queue::assertNotPushed(SendSelectionAdmissionEmailsJob::class);
    Queue::assertNotPushed(SendSelectionRejectionEmailsJob::class);

    // Bascule vers l'historique, export CSV des rejetés, puis déclenchement différé des emails de refus
    $component
        ->call('openCreatedBatchInHistory')
        ->assertSet('activeTab', 'history')
        ->assertSet('selectedBatchId', $batchId)
        ->call('exportBatchRejectedCsv', $batchId)
        ->assertFileDownloaded()
        ->call('dispatchBatchRejectionEmails', $batchId, 'Motif saisi depuis l interface SAE');

    Queue::assertPushed(SendSelectionRejectionEmailsJob::class, fn (SendSelectionRejectionEmailsJob $job): bool => $job->batchId === $batchId);

    $rejectedApp->refresh();
    expect($rejectedApp->rejection_reason)->toBe('Motif saisi depuis l interface SAE');
});

test('ListApplications expose le bouton importSelection pointant vers SelectionImportPage', function () {
    $ctx = createSelectionContext('ui-btn');

    $this->actingAs($ctx['actor']);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($ctx['sae']);

    $expectedUrl = SelectionImportPage::getUrl();

    Livewire::test(ListApplications::class)
        ->assertSuccessful()
        ->assertActionExists('importSelection')
        ->assertActionHasUrl('importSelection', $expectedUrl);
});

// =========================================================================
// 6. ROBUSTESSE EXPORTS FORM BUILDER & PRIORITÉ COHORTE CHOISIE
// =========================================================================

test('parseFile ignore la colonne id generique des exports Form Builder et allege le champ raw', function () {
    $service = new SelectionSpreadsheetService;
    $tempCsv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'selection_form_builder_'.uniqid().'.csv';

    $longPitch = str_repeat('Présentation très détaillée du projet agricole africain. ', 40);
    $content = "\xEF\xBB\xBF".implode("\n", [
        'number;id;submitted_at;Nom et prénom(s);Adresse e-mail;Nom du projet;Présentez votre projet en quelques phrases;Programme;Cohorte;source_url;ip;user_id',
        "32;61;2026-11-13 11:25:39;Henri Tsela;henrigog@gmail.com;Distillation;\"{$longPitch}\";Programme CREON;CREON - Cohorte 1;https://hub-africa.com/f;127.0.0.1;178",
    ]);

    file_put_contents($tempCsv, $content);

    try {
        $rows = $service->parseFile($tempCsv);
    } finally {
        @unlink($tempCsv);
    }

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['email'])->toBe('henrigog@gmail.com')
        ->and($rows[0]['application_id'])->toBeNull()
        ->and($rows[0]['cohort_name'])->toBe('CREON - Cohorte 1')
        ->and($rows[0]['program_name'])->toBe('Programme CREON')
        ->and($rows[0]['raw'])->not->toHaveKey('presentez_votre_projet_en_quelques_phrases')
        ->and($rows[0]['raw'])->toHaveKey('adresse_e_mail');
});

test('reconcile donne la priorite a la cohorte choisie quand la colonne Cohorte manque et signale les discordances sinon', function () {
    $service = new SelectionImportService;

    $cohortApps = new Collection([
        makeInMemoryApplication(1, 'alice@example.com', ApplicationStatus::SOUMISE),
    ]);

    // 1. Colonne Cohorte absente ou vide -> aucun avertissement, priorité à la cohorte choisie
    $previewWithoutCohortCol = $service->reconcile(
        $cohortApps,
        [
            ['row_number' => 2, 'email' => 'alice@example.com', 'cohort_name' => null],
        ],
        rejectRemaining: true,
        targetCohortName: 'BIORYVA Cohorte 1',
    );

    expect($previewWithoutCohortCol['cohort_mismatch']['has_mismatch'])->toBeFalse()
        ->and($previewWithoutCohortCol['cohort_mismatch']['mismatched_rows_count'])->toBe(0);

    // 2. Colonne Cohorte renseignée avec une autre cohorte -> avertissement clair
    $previewWithMismatch = $service->reconcile(
        $cohortApps,
        [
            ['row_number' => 2, 'email' => 'alice@example.com', 'cohort_name' => 'CREON - Cohorte 1'],
        ],
        rejectRemaining: true,
        targetCohortName: 'AgriPulse Cohorte 1 - Pilote',
    );

    expect($previewWithMismatch['cohort_mismatch']['has_mismatch'])->toBeTrue()
        ->and($previewWithMismatch['cohort_mismatch']['mismatched_rows_count'])->toBe(1)
        ->and($previewWithMismatch['cohort_mismatch']['detected_cohorts'])->toBe(['CREON - Cohorte 1']);
});

test('execute rattache et enrole une candidature sans cohorte (cohort_id null) sur la cohorte choisie sans rejeter les autres candidatures sans cohorte', function () {
    Mail::fake();
    Queue::fake();

    $ctx = createSelectionContext('unassigned');

    $unassignedAdmitted = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'bioryva.admis@example.com', ApplicationStatus::SOUMISE);
    $unassignedAdmitted->updateQuietly(['cohort_id' => null]);

    $unassignedOther = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'bioryva.autre@example.com', ApplicationStatus::SOUMISE);
    $unassignedOther->updateQuietly(['cohort_id' => null]);

    $cohortRemaining = createCandidateApplication($ctx['sae'], $ctx['program'], $ctx['cohort'], 'bioryva.cohorte@example.com', ApplicationStatus::SOUMISE);

    $service = new SelectionImportService;
    $batch = $service->execute(
        sae: $ctx['sae'],
        cohort: $ctx['cohort'],
        actor: $ctx['actor'],
        fileName: 'bioryva_sans_colonne_cohorte.xlsx',
        parsedRows: [
            ['row_number' => 2, 'email' => 'bioryva.admis@example.com', 'cohort_name' => null],
        ],
        rejectRemaining: true,
        sendAdmissionEmails: false,
    );

    $unassignedAdmitted->refresh();
    $unassignedOther->refresh();
    $cohortRemaining->refresh();

    expect($batch->matched_count)->toBe(1)
        ->and($batch->rejected_count)->toBe(1)
        ->and($unassignedAdmitted->status)->toBe(ApplicationStatus::ACCEPTEE)
        ->and($unassignedAdmitted->cohort_id)->toBe($ctx['cohort']->id)
        ->and(Enrollment::withoutGlobalScopes()->where('cohort_id', $ctx['cohort']->id)->where('project_id', $unassignedAdmitted->project_id)->exists())->toBeTrue()
        ->and($unassignedOther->status)->toBe(ApplicationStatus::SOUMISE)
        ->and($unassignedOther->cohort_id)->toBeNull()
        ->and($cohortRemaining->status)->toBe(ApplicationStatus::REFUSEE);
});
