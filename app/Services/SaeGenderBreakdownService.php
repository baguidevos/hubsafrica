<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Models\Application;
use App\Models\Entrepreneur;
use App\Models\Sae;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaeGenderBreakdownService
{
    public const UNKNOWN_LABEL = 'Non renseigné';

    /** @var list<string> */
    private const PRIORITY_ANSWER_KEYS = [
        'gender',
        'genre',
        'sexe',
        'sex',
        'sexe_facultatif',
        'civilite',
    ];

    public static function normalizeGender(Gender|string|null $raw): ?Gender
    {
        if ($raw instanceof Gender) {
            return $raw;
        }

        if ($raw === null) {
            return null;
        }

        $normalized = strtolower(Str::ascii(trim($raw)));

        if ($normalized === '') {
            return null;
        }

        if (
            in_array($normalized, ['f', 'femme', 'feminin', 'feminine', 'female', 'woman', 'mme', 'madame', 'mlle'], true)
            || str_starts_with($normalized, 'fem')
        ) {
            return Gender::F;
        }

        if (
            in_array($normalized, ['m', 'h', 'homme', 'masculin', 'masculine', 'male', 'man', 'mr', 'monsieur'], true)
            || str_starts_with($normalized, 'hom')
            || str_starts_with($normalized, 'masc')
        ) {
            return Gender::M;
        }

        if (in_array($normalized, ['autre', 'other', 'non-binaire', 'non binaire'], true)) {
            return Gender::AUTRE;
        }

        return null;
    }

    /**
     * Extrait et normalise un genre depuis les réponses JSON d'une candidature.
     *
     * @param  array<string, mixed>|null  $answers
     */
    public static function extractGenderFromAnswers(?array $answers): ?Gender
    {
        if (empty($answers)) {
            return null;
        }

        foreach (self::PRIORITY_ANSWER_KEYS as $key) {
            if (! array_key_exists($key, $answers) || ! is_scalar($answers[$key])) {
                continue;
            }

            $normalized = self::normalizeGender((string) $answers[$key]);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        foreach ($answers as $key => $value) {
            if (! is_scalar($value)) {
                continue;
            }

            $lowerKey = strtolower((string) $key);

            if (! str_contains($lowerKey, 'gender') && ! str_contains($lowerKey, 'genre') && ! str_contains($lowerKey, 'sexe')) {
                continue;
            }

            $normalized = self::normalizeGender((string) $value);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    public static function labelFor(?Gender $gender): string
    {
        return $gender?->getLabel() ?? self::UNKNOWN_LABEL;
    }

    /**
     * Résout le genre d'un entrepreneur :
     * 1. Champ `gender` du compte entrepreneur
     * 2. Fallback sur les réponses de ses candidatures (la plus récente en premier)
     * 3. Sinon `Non renseigné`
     *
     * @param  Collection<int, Application>  $applications
     */
    public function resolveGenderForEntrepreneur(Entrepreneur $entrepreneur, Collection $applications): string
    {
        $fromProfile = self::normalizeGender($entrepreneur->gender);

        if ($fromProfile !== null) {
            return self::labelFor($fromProfile);
        }

        foreach ($applications->sortByDesc('id') as $application) {
            $fromApplication = self::extractGenderFromAnswers($application->answers);

            if ($fromApplication !== null) {
                return self::labelFor($fromApplication);
            }
        }

        return self::UNKNOWN_LABEL;
    }

    /**
     * Résout le genre d'une candidature (compte entrepreneur en priorité, puis réponses de la candidature).
     */
    public function resolveGenderForApplication(Application $application): string
    {
        $fromProfile = self::normalizeGender($application->entrepreneur?->gender);

        if ($fromProfile !== null) {
            return self::labelFor($fromProfile);
        }

        $fromApplication = self::extractGenderFromAnswers($application->answers);

        return self::labelFor($fromApplication);
    }

    /**
     * Calcule la répartition par genre globale (tous les comptes, y compris sans projet)
     * et la répartition par appel (programme / cohorte) × genre pour les candidatures.
     *
     * @return array{
     *     summary: array{
     *         total_accounts: int,
     *         accounts_with_application: int,
     *         accounts_with_project: int,
     *         accounts_without_project: int,
     *         total_applications: int,
     *         total_calls: int
     *     },
     *     global_by_gender: list<array{
     *         gender: string,
     *         total_accounts: int,
     *         with_application: int,
     *         with_project: int,
     *         without_project: int,
     *         percentage: float
     *     }>,
     *     by_call_and_gender: list<array{
     *         call_key: string,
     *         call_label: string,
     *         program_name: string,
     *         cohort_name: ?string,
     *         total_applications: int,
     *         genders: list<array{
     *             gender: string,
     *             count: int,
     *             percentage: float
     *         }>
     *     }>
     * }
     */
    public function buildForSae(Sae $sae, ?int $programId = null, ?int $cohortId = null): array
    {
        $entrepreneurs = Entrepreneur::withoutGlobalScopes()
            ->where('sae_id', $sae->id)
            ->with([
                'applications' => fn ($query) => $query->withoutGlobalScopes()->where('status', '!=', ApplicationStatus::BROUILLON->value),
            ])
            ->withCount('projects')
            ->get();

        $totalAccounts = $entrepreneurs->count();
        $accountsWithApplication = 0;
        $accountsWithProject = 0;
        $accountsWithoutProject = 0;

        /** @var array<string, array{gender: string, total_accounts: int, with_application: int, with_project: int, without_project: int}> $globalBuckets */
        $globalBuckets = [];

        foreach ($entrepreneurs as $entrepreneur) {
            $hasApplication = $entrepreneur->applications->isNotEmpty();
            $hasProject = (int) $entrepreneur->projects_count > 0;

            if ($hasApplication) {
                $accountsWithApplication++;
            }

            if ($hasProject) {
                $accountsWithProject++;
            } else {
                $accountsWithoutProject++;
            }

            $genderLabel = $this->resolveGenderForEntrepreneur($entrepreneur, $entrepreneur->applications);

            if (! isset($globalBuckets[$genderLabel])) {
                $globalBuckets[$genderLabel] = [
                    'gender' => $genderLabel,
                    'total_accounts' => 0,
                    'with_application' => 0,
                    'with_project' => 0,
                    'without_project' => 0,
                ];
            }

            $globalBuckets[$genderLabel]['total_accounts']++;

            if ($hasApplication) {
                $globalBuckets[$genderLabel]['with_application']++;
            }

            if ($hasProject) {
                $globalBuckets[$genderLabel]['with_project']++;
            } else {
                $globalBuckets[$genderLabel]['without_project']++;
            }
        }

        $globalByGender = array_values($globalBuckets);
        usort($globalByGender, function (array $left, array $right): int {
            if ($left['gender'] === self::UNKNOWN_LABEL && $right['gender'] !== self::UNKNOWN_LABEL) {
                return 1;
            }
            if ($right['gender'] === self::UNKNOWN_LABEL && $left['gender'] !== self::UNKNOWN_LABEL) {
                return -1;
            }
            if ($left['total_accounts'] !== $right['total_accounts']) {
                return $right['total_accounts'] <=> $left['total_accounts'];
            }

            return strcmp($left['gender'], $right['gender']);
        });

        foreach ($globalByGender as &$row) {
            $row['percentage'] = $totalAccounts > 0
                ? round(($row['total_accounts'] / $totalAccounts) * 100, 1)
                : 0.0;
        }
        unset($row);

        $applicationsQuery = Application::withoutGlobalScopes()
            ->where('sae_id', $sae->id)
            ->where('status', '!=', ApplicationStatus::BROUILLON->value)
            ->with(['entrepreneur', 'program', 'cohort']);

        if ($programId !== null) {
            $applicationsQuery->where('program_id', $programId);
        }

        if ($cohortId !== null) {
            $applicationsQuery->where('cohort_id', $cohortId);
        }

        $applications = $applicationsQuery->get();

        /** @var array<string, array{call_key: string, call_label: string, program_name: string, cohort_name: ?string, total_applications: int, gender_counts: array<string, int>}> $callBuckets */
        $callBuckets = [];

        foreach ($applications as $application) {
            $programName = $application->program?->name ?? 'Appel sans programme';
            $cohortName = $application->cohort?->name;
            $callKey = ($application->program_id ?? 0).':'.($application->cohort_id ?? 0);
            $callLabel = $cohortName ? "{$programName} — {$cohortName}" : $programName;

            if (! isset($callBuckets[$callKey])) {
                $callBuckets[$callKey] = [
                    'call_key' => $callKey,
                    'call_label' => $callLabel,
                    'program_name' => $programName,
                    'cohort_name' => $cohortName,
                    'total_applications' => 0,
                    'gender_counts' => [],
                ];
            }

            $genderLabel = $this->resolveGenderForApplication($application);
            $callBuckets[$callKey]['total_applications']++;
            $callBuckets[$callKey]['gender_counts'][$genderLabel] = ($callBuckets[$callKey]['gender_counts'][$genderLabel] ?? 0) + 1;
        }

        $byCallAndGender = [];

        foreach ($callBuckets as $bucket) {
            $genders = [];
            foreach ($bucket['gender_counts'] as $genderLabel => $count) {
                $genders[] = [
                    'gender' => $genderLabel,
                    'count' => $count,
                    'percentage' => $bucket['total_applications'] > 0
                        ? round(($count / $bucket['total_applications']) * 100, 1)
                        : 0.0,
                ];
            }

            usort($genders, function (array $left, array $right): int {
                if ($left['gender'] === self::UNKNOWN_LABEL && $right['gender'] !== self::UNKNOWN_LABEL) {
                    return 1;
                }
                if ($right['gender'] === self::UNKNOWN_LABEL && $left['gender'] !== self::UNKNOWN_LABEL) {
                    return -1;
                }
                if ($left['count'] !== $right['count']) {
                    return $right['count'] <=> $left['count'];
                }

                return strcmp($left['gender'], $right['gender']);
            });

            $byCallAndGender[] = [
                'call_key' => $bucket['call_key'],
                'call_label' => $bucket['call_label'],
                'program_name' => $bucket['program_name'],
                'cohort_name' => $bucket['cohort_name'],
                'total_applications' => $bucket['total_applications'],
                'genders' => $genders,
            ];
        }

        usort($byCallAndGender, fn (array $a, array $b): int => $b['total_applications'] <=> $a['total_applications']);

        return [
            'summary' => [
                'total_accounts' => $totalAccounts,
                'accounts_with_application' => $accountsWithApplication,
                'accounts_with_project' => $accountsWithProject,
                'accounts_without_project' => $accountsWithoutProject,
                'total_applications' => $applications->count(),
                'total_calls' => count($byCallAndGender),
            ],
            'global_by_gender' => $globalByGender,
            'by_call_and_gender' => $byCallAndGender,
        ];
    }

    /**
     * Exporte en CSV (compatible Excel, UTF-8 BOM, séparateur ;) la répartition par genre globale et par appel.
     *
     * @param  array<string, mixed>  $breakdown
     */
    public function streamCsv(Sae $sae, array $breakdown): StreamedResponse
    {
        $filename = 'repartition-genre-appels-'.$sae->slug.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($sae, $breakdown): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['RÉPARTITION PAR GENRE & PAR APPEL — HUBS AFRICA'], ';');
            fputcsv($handle, ['Structure / SAE', $sae->name], ';');
            fputcsv($handle, ['Date d\'extraction', now()->format('d/m/Y H:i:s')], ';');
            fputcsv($handle, ['Total comptes inscrits', $breakdown['summary']['total_accounts'] ?? 0], ';');
            fputcsv($handle, ['Dont avec candidature', $breakdown['summary']['accounts_with_application'] ?? 0], ';');
            fputcsv($handle, ['Dont sans projet', $breakdown['summary']['accounts_without_project'] ?? 0], ';');
            fputcsv($handle, ['Total candidatures', $breakdown['summary']['total_applications'] ?? 0], ';');
            fputcsv($handle, [], ';');

            fputcsv($handle, ['--- 1. RÉPARTITION GLOBALE PAR GENRE (TOUS LES COMPTES, Y COMPRIS SANS PROJET) ---'], ';');
            fputcsv($handle, ['Genre', 'Total comptes', 'Avec candidature', 'Avec projet', 'Sans projet', 'Part (%)'], ';');

            foreach ($breakdown['global_by_gender'] ?? [] as $row) {
                fputcsv($handle, [
                    $row['gender'],
                    $row['total_accounts'],
                    $row['with_application'],
                    $row['with_project'],
                    $row['without_project'],
                    number_format((float) $row['percentage'], 1, ',', '').'%',
                ], ';');
            }

            fputcsv($handle, [], ';');
            fputcsv($handle, ['--- 2. RÉPARTITION PAR APPEL (PROGRAMME / COHORTE) ET PAR GENRE ---'], ';');
            fputcsv($handle, ['Appel (Programme / Cohorte)', 'Genre', 'Candidatures', 'Part de l\'appel (%)'], ';');

            foreach ($breakdown['by_call_and_gender'] ?? [] as $call) {
                foreach ($call['genders'] as $genderRow) {
                    fputcsv($handle, [
                        $call['call_label'],
                        $genderRow['gender'],
                        $genderRow['count'],
                        number_format((float) $genderRow['percentage'], 1, ',', '').'%',
                    ], ';');
                }
                fputcsv($handle, ["TOTAL — {$call['call_label']}", '', $call['total_applications'], '100,0%'], ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
