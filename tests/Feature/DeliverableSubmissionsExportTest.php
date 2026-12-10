<?php

use App\Enums\CohortStatus;
use App\Enums\DeliverableSubmissionStatus;
use App\Enums\ProgramStatus;
use App\Enums\ProjectStatus;
use App\Filament\Sae\Resources\DeliverableSubmissions\Pages\ListDeliverableSubmissions;
use App\Models\Cohort;
use App\Models\DeliverableDefinition;
use App\Models\DeliverableSubmission;
use App\Models\Entrepreneur;
use App\Models\Evaluation;
use App\Models\Program;
use App\Models\Project;
use App\Models\Sae;
use App\Models\User;
use App\Services\DeliverableSubmissionsExportService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Helper to decode an XLSX binary payload into a list of rows.
 *
 * @return list<list<mixed>>
 */
function readXlsxRowsFromBinary(string $binaryContent): array
{
    $tempPath = tempnam(sys_get_temp_dir(), 'deliv_xlsx_').'.xlsx';
    file_put_contents($tempPath, $binaryContent);

    try {
        $reader = new Reader;
        $reader->open($tempPath);

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }

        $reader->close();

        return $rows;
    } finally {
        @unlink($tempPath);
    }
}

test('sae deliverable submissions table filters by submitted deliverables and exports filtered list to excel', function () {
    $sae = Sae::create([
        'name' => 'Cube Tech',
        'slug' => 'cube-tech',
    ]);

    $otherSae = Sae::create([
        'name' => 'Autre SAE',
        'slug' => 'autre-sae',
    ]);

    $manager = User::factory()->create();
    $manager->saes()->attach($sae->id, ['role' => 'admin']);

    $program = Program::create([
        'sae_id' => $sae->id,
        'name' => 'Programme Incubation',
        'status' => ProgramStatus::ACTIF,
        'capacity' => 50,
    ]);

    $cohort = Cohort::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'name' => 'Cohorte 2026',
        'status' => CohortStatus::OUVERTE,
        'capacity' => 50,
    ]);

    $bmcDefinition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'sequence_order' => 1,
        'name' => 'Business Model Canvas',
    ]);

    $pitchDefinition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'sequence_order' => 2,
        'name' => 'Pitch Deck',
    ]);

    $unusedDefinition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'program_id' => $program->id,
        'sequence_order' => 3,
        'name' => 'Plan Financier Sans Dépôt',
    ]);

    $otherSaeDefinition = DeliverableDefinition::create([
        'sae_id' => $otherSae->id,
        'sequence_order' => 1,
        'name' => 'Livrable Autre SAE',
    ]);

    $aminata = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Aminata',
        'last_name' => 'Diallo',
        'email' => 'aminata.diallo@example.com',
        'phone' => '+221771112233',
        'status' => 'ACTIVE',
    ]);

    $koffi = Entrepreneur::create([
        'sae_id' => $sae->id,
        'first_name' => 'Koffi',
        'last_name' => 'Mensah',
        'email' => 'koffi.mensah@example.com',
        'phone' => '+22890112233',
        'status' => 'ACTIVE',
    ]);

    $projectAminata = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $aminata->id,
        'name' => 'AgriSolar',
        'status' => ProjectStatus::ACTIF,
    ]);

    $projectKoffi = Project::create([
        'sae_id' => $sae->id,
        'entrepreneur_id' => $koffi->id,
        'name' => 'FinPay',
        'status' => ProjectStatus::ACTIF,
    ]);

    $bmcSubmission = DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $bmcDefinition->id,
        'cohort_id' => $cohort->id,
        'project_id' => $projectAminata->id,
        'entrepreneur_id' => $aminata->id,
        'version' => 2,
        'file_name' => 'bmc-agrisolar-v2.pdf',
        'comment' => 'Version finale corrigée',
        'status' => DeliverableSubmissionStatus::VALIDE,
        'is_late' => false,
        'submitted_at' => now()->setDateTime(2026, 12, 10, 10, 30, 0),
    ]);

    Evaluation::create([
        'sae_id' => $sae->id,
        'submission_id' => $bmcSubmission->id,
        'evaluator_id' => $manager->id,
        'score' => 88,
        'feedback' => 'Très bon modèle économique.',
        'status' => DeliverableSubmissionStatus::VALIDE,
        'evaluated_at' => now(),
    ]);

    $pitchSubmission = DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $pitchDefinition->id,
        'cohort_id' => $cohort->id,
        'project_id' => $projectKoffi->id,
        'entrepreneur_id' => $koffi->id,
        'version' => 1,
        'file_name' => 'pitch-finpay.pdf',
        'status' => DeliverableSubmissionStatus::SOUMIS,
        'is_late' => true,
        'submitted_at' => now()->setDateTime(2026, 12, 10, 11, 0, 0),
    ]);

    // Other tenant submission must never leak
    DeliverableSubmission::create([
        'sae_id' => $otherSae->id,
        'definition_id' => $otherSaeDefinition->id,
        'version' => 1,
        'file_name' => 'secret.pdf',
        'status' => DeliverableSubmissionStatus::SOUMIS,
        'submitted_at' => now(),
    ]);

    $this->actingAs($manager);
    Filament::setCurrentPanel(Filament::getPanel('sae'));
    Filament::setTenant($sae);

    $component = Livewire::test(ListDeliverableSubmissions::class)
        ->assertCanSeeTableRecords([$bmcSubmission, $pitchSubmission])
        ->filterTable('definition_id', [$bmcDefinition->id])
        ->assertCanSeeTableRecords([$bmcSubmission])
        ->assertCanNotSeeTableRecords([$pitchSubmission]);

    // Verify filter options only list deliverables that have at least one submission
    $definitionField = $component->instance()
        ->getTableFiltersForm()
        ->getFlatFields(withHidden: true)['definition_id.values'];
    $filterOptions = $definitionField->getOptions();

    expect($filterOptions)
        ->toHaveKey($bmcDefinition->id)
        ->toHaveKey($pitchDefinition->id)
        ->not->toHaveKey($unusedDefinition->id)
        ->not->toHaveKey($otherSaeDefinition->id);

    // Export filtered list to Excel (.xlsx)
    $component->callAction('export_excel')
        ->assertFileDownloaded();

    $downloadEffect = data_get($component->effects, 'download');
    expect($downloadEffect['name'] ?? '')
        ->toContain('livrables-deposes-business-model-canvas-cube-tech-')
        ->toEndWith('.xlsx');

    $xlsxBinary = base64_decode((string) ($downloadEffect['content'] ?? ''), true);
    expect($xlsxBinary)->not->toBeFalse();

    $rows = readXlsxRowsFromBinary((string) $xlsxBinary);

    expect($rows)->toHaveCount(2);
    expect($rows[0])->toBe(app(DeliverableSubmissionsExportService::class)->headers());

    expect($rows[1])->toBe([
        1,
        'Business Model Canvas',
        'Aminata Diallo',
        'Aminata',
        'Diallo',
        'aminata.diallo@example.com',
        '+221771112233',
        'AgriSolar',
        'Cohorte 2026',
        'v2',
        'Validé',
        'Non',
        88,
        '10/12/2026 10:30',
        'bmc-agrisolar-v2.pdf',
        'Version finale corrigée',
    ]);
});

test('deliverable submissions export handles missing entrepreneur fallback and formula-like text safely', function () {
    $sae = Sae::create([
        'name' => 'SAE Sécurité Export',
        'slug' => 'sae-securite-export',
    ]);

    $submitter = User::factory()->create([
        'name' => '=HYPERLINK("https://evil.test")',
        'email' => 'staff@example.com',
    ]);

    $definition = DeliverableDefinition::create([
        'sae_id' => $sae->id,
        'sequence_order' => null,
        'name' => 'Rapport SAEI',
    ]);

    $submission = DeliverableSubmission::create([
        'sae_id' => $sae->id,
        'definition_id' => $definition->id,
        'submitted_by_id' => $submitter->id,
        'version' => 1,
        'file_name' => 'rapport.pdf',
        'comment' => '=SUM(A1:A2)',
        'status' => DeliverableSubmissionStatus::SOUMIS,
        'is_late' => true,
        'submitted_at' => now()->setDateTime(2026, 12, 10, 14, 15, 0),
    ]);

    $service = app(DeliverableSubmissionsExportService::class);
    $response = $service->streamXlsx(
        submissions: DeliverableSubmission::withoutGlobalScopes()->whereKey($submission->id),
        saeSlug: $sae->slug,
    );

    ob_start();
    $response->sendContent();
    $xlsxBinary = (string) ob_get_clean();

    $rows = readXlsxRowsFromBinary($xlsxBinary);

    expect($rows)->toHaveCount(2);
    expect($rows[1][1])->toBe('Rapport SAEI')
        ->and($rows[1][2])->toBe('=HYPERLINK("https://evil.test")')
        ->and($rows[1][5])->toBe('staff@example.com')
        ->and($rows[1][7])->toBe('Livrable SAEI / Programme')
        ->and($rows[1][11])->toBe('Oui')
        ->and($rows[1][15])->toBe('=SUM(A1:A2)');
});
