<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Cohort;
use App\Models\SelectionImportBatch;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ZipArchive;

class SelectionSpreadsheetService
{
    private const UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'email' => [
            'email',
            'e_mail',
            'adresse_email',
            'adresse_e_mail',
            'adresse_mail',
            'mail',
            'courriel',
            'email_entrepreneur',
            'entrepreneur_email',
        ],
        'application_id' => [
            'id',
            'application_id',
            'id_candidature',
            'candidature_id',
            'reference',
            'ref',
            'numero',
            'numero_candidature',
        ],
        'score' => [
            'score',
            'note',
            'note_jury',
            'score_jury',
            'note_finale',
        ],
        'comment' => [
            'commentaire',
            'commentaires',
            'comment',
            'observation',
            'observations',
            'avis',
            'avis_jury',
            'motif',
        ],
    ];

    /**
     * Parse un fichier de sélection (.xlsx ou .csv) en lignes normalisées.
     *
     * @return array<int, array{
     *     row_number: int,
     *     email: ?string,
     *     application_id: ?int,
     *     score: ?int,
     *     comment: ?string,
     *     raw: array<string, string>
     * }>
     */
    public function parseFile(string $filePath): array
    {
        if (! file_exists($filePath) || ! is_readable($filePath)) {
            throw new InvalidArgumentException("SELECTION_FILE_UNREADABLE: Le fichier d'import est introuvable ou illisible ({$filePath}).");
        }

        $extension = Str::lower(pathinfo($filePath, PATHINFO_EXTENSION));

        $extractedSheet = match ($extension) {
            'csv' => $this->readCsvSheet($filePath),
            'xlsx' => $this->readXlsxSheet($filePath),
            default => throw new InvalidArgumentException("SELECTION_UNSUPPORTED_FORMAT: Format .{$extension} non pris en charge. Utilisez un fichier .xlsx ou .csv."),
        };

        if ($extractedSheet['headers'] === []) {
            return [];
        }

        $columnMapping = $this->resolveColumnMapping($extractedSheet['headers']);

        if ($columnMapping['email'] === null && $columnMapping['application_id'] === null) {
            throw new InvalidArgumentException(
                'SELECTION_MISSING_IDENTIFIER_COLUMN: Aucune colonne identifiante détectée. Le fichier doit contenir au moins une colonne "email" ou "id_candidature".'
            );
        }

        return $this->normalizeSheetRows($extractedSheet['rows'], $extractedSheet['headers'], $columnMapping);
    }

    /**
     * Génère un modèle CSV (UTF-8 BOM, séparateur ;) pré-rempli avec les candidatures en cours de la cohorte.
     */
    public function generateTemplateCsv(Cohort $cohort): string
    {
        $pendingApplications = $cohort->applications()
            ->whereIn('status', [
                ApplicationStatus::SOUMISE,
                ApplicationStatus::EN_EXAMEN,
                ApplicationStatus::EN_ATTENTE,
            ])
            ->with(['entrepreneur', 'project'])
            ->orderBy('id')
            ->get();

        $csvRows = [
            ['id_candidature', 'email', 'entrepreneur', 'projet', 'statut_actuel', 'note', 'commentaire'],
        ];

        foreach ($pendingApplications as $application) {
            $csvRows[] = [
                (string) $application->id,
                (string) ($application->entrepreneur?->email ?? ''),
                trim((string) ($application->entrepreneur?->full_name ?? '')),
                (string) ($application->project?->name ?? ''),
                (string) ($application->status?->getLabel() ?? ''),
                $application->score !== null ? (string) $application->score : '',
                (string) ($application->comment ?? ''),
            ];
        }

        return $this->encodeCsvRows($csvRows);
    }

    /**
     * Exporte en CSV (UTF-8 BOM, séparateur ;) les candidatures rejetées d'un lot d'import.
     */
    public function exportRejectedCsv(SelectionImportBatch $batch): string
    {
        $rejectedItems = $batch->rejectedItems()
            ->with(['application.entrepreneur', 'application.project'])
            ->orderBy('id')
            ->get();

        $csvRows = [
            ['id_candidature', 'email', 'entrepreneur', 'projet', 'statut_precedent', 'motif_rejet', 'email_envoye_le'],
        ];

        foreach ($rejectedItems as $rejectedItem) {
            $application = $rejectedItem->application;
            $previousStatusLabel = $rejectedItem->previous_status !== null
                ? (ApplicationStatus::tryFrom($rejectedItem->previous_status)?->getLabel() ?? $rejectedItem->previous_status)
                : '';

            $csvRows[] = [
                (string) $rejectedItem->application_id,
                (string) ($application?->entrepreneur?->email ?? ''),
                trim((string) ($application?->entrepreneur?->full_name ?? '')),
                (string) ($application?->project?->name ?? ''),
                $previousStatusLabel,
                (string) ($application?->rejection_reason ?? $batch->rejection_reason ?? ''),
                $rejectedItem->email_notified_at?->format('Y-m-d H:i:s') ?? 'Non envoyé',
            ];
        }

        return $this->encodeCsvRows($csvRows);
    }

    /**
     * Normalise un nom d'en-tête (sans BOM, sans accents, minuscule, underscores).
     */
    public function normalizeHeader(string $header): string
    {
        $withoutBom = preg_replace('/^\xEF\xBB\xBF|\x{FEFF}/u', '', trim($header)) ?? trim($header);

        return Str::slug(Str::lower($withoutBom), '_');
    }

    /**
     * Détermine quelle colonne source correspond à chaque champ métier attendu.
     *
     * @param  array<string|int, string>  $headers
     * @return array{email: string|int|null, application_id: string|int|null, score: string|int|null, comment: string|int|null}
     */
    public function resolveColumnMapping(array $headers): array
    {
        $mapping = [
            'email' => null,
            'application_id' => null,
            'score' => null,
            'comment' => null,
        ];

        foreach ($headers as $columnKey => $rawHeader) {
            $normalizedHeader = $this->normalizeHeader($rawHeader);
            if ($normalizedHeader === '') {
                continue;
            }

            foreach (self::HEADER_ALIASES as $targetField => $aliases) {
                if ($mapping[$targetField] === null && in_array($normalizedHeader, $aliases, true)) {
                    $mapping[$targetField] = $columnKey;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Transforme les lignes brutes extraites du tableur en lignes métier normalisées.
     *
     * @param  array<int, array{row_number: int, cells: array<string|int, string>}>  $sheetRows
     * @param  array<string|int, string>  $headers
     * @param  array{email: string|int|null, application_id: string|int|null, score: string|int|null, comment: string|int|null}  $columnMapping
     * @return array<int, array{
     *     row_number: int,
     *     email: ?string,
     *     application_id: ?int,
     *     score: ?int,
     *     comment: ?string,
     *     raw: array<string, string>
     * }>
     */
    private function normalizeSheetRows(array $sheetRows, array $headers, array $columnMapping): array
    {
        $normalizedRows = [];

        foreach ($sheetRows as $sheetRow) {
            $cells = $sheetRow['cells'];
            if ($this->isEmptyCellRow($cells)) {
                continue;
            }

            $rawMap = [];
            foreach ($headers as $columnKey => $headerLabel) {
                $normalizedKey = $this->normalizeHeader($headerLabel);
                if ($normalizedKey !== '' && isset($cells[$columnKey])) {
                    $rawMap[$normalizedKey] = trim($cells[$columnKey]);
                }
            }

            $rawEmail = $columnMapping['email'] !== null ? trim((string) ($cells[$columnMapping['email']] ?? '')) : '';
            $rawApplicationId = $columnMapping['application_id'] !== null ? trim((string) ($cells[$columnMapping['application_id']] ?? '')) : '';
            $rawScore = $columnMapping['score'] !== null ? trim((string) ($cells[$columnMapping['score']] ?? '')) : '';
            $rawComment = $columnMapping['comment'] !== null ? trim((string) ($cells[$columnMapping['comment']] ?? '')) : '';

            $normalizedRows[] = [
                'row_number' => $sheetRow['row_number'],
                'email' => $rawEmail !== '' ? Str::lower($rawEmail) : null,
                'application_id' => $this->parsePositiveInteger($rawApplicationId),
                'score' => $this->parseScore($rawScore),
                'comment' => $rawComment !== '' ? $rawComment : null,
                'raw' => $rawMap,
            ];
        }

        return $normalizedRows;
    }

    /**
     * Lit un fichier CSV avec détection automatique du délimiteur (;, , ou tabulation).
     *
     * @return array{headers: array<int, string>, rows: array<int, array{row_number: int, cells: array<int, string>}>}
     */
    private function readCsvSheet(string $filePath): array
    {
        $fileHandle = fopen($filePath, 'r');
        if ($fileHandle === false) {
            throw new InvalidArgumentException("SELECTION_CSV_OPEN_FAILED: Impossible d'ouvrir le fichier CSV ({$filePath}).");
        }

        try {
            $firstLine = fgets($fileHandle);
            rewind($fileHandle);

            $delimiter = $this->detectCsvDelimiter($firstLine === false ? '' : $firstLine);
            $rawHeaders = fgetcsv($fileHandle, 0, $delimiter);

            if (! is_array($rawHeaders)) {
                return ['headers' => [], 'rows' => []];
            }

            $headers = [];
            foreach ($rawHeaders as $columnIndex => $headerValue) {
                $headers[$columnIndex] = (string) $headerValue;
            }

            $rows = [];
            $rowNumber = 1;
            while (($csvRow = fgetcsv($fileHandle, 0, $delimiter)) !== false) {
                $rowNumber++;

                $cells = [];
                foreach ($csvRow as $columnIndex => $cellValue) {
                    $cells[$columnIndex] = trim((string) $cellValue);
                }

                $rows[] = [
                    'row_number' => $rowNumber,
                    'cells' => $cells,
                ];
            }

            return [
                'headers' => $headers,
                'rows' => $rows,
            ];
        } finally {
            fclose($fileHandle);
        }
    }

    /**
     * Lit la première feuille d'un classeur Excel (.xlsx) via ZipArchive et SimpleXML.
     *
     * @return array{headers: array<string, string>, rows: array<int, array{row_number: int, cells: array<string, string>}>}
     */
    private function readXlsxSheet(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException("SELECTION_XLSX_OPEN_FAILED: Impossible d'ouvrir le fichier Excel ({$filePath}).");
        }

        try {
            $sharedStrings = $this->extractXlsxSharedStrings($zip);
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        } finally {
            $zip->close();
        }

        if ($sheetXml === false) {
            throw new InvalidArgumentException("SELECTION_XLSX_SHEET_MISSING: Feuille principale 'sheet1.xml' introuvable dans le classeur.");
        }

        $sheet = @simplexml_load_string($sheetXml);
        if (! $sheet || ! isset($sheet->sheetData->row)) {
            return ['headers' => [], 'rows' => []];
        }

        $matrix = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowNumber = (int) $rowNode['r'];
            $rowCells = [];

            foreach ($rowNode->c as $cellNode) {
                $cellReference = (string) $cellNode['r'];
                $columnLetter = preg_replace('/[0-9]/', '', $cellReference) ?? '';
                if ($columnLetter === '') {
                    continue;
                }

                $rowCells[$columnLetter] = $this->extractXlsxCellValue($cellNode, $sharedStrings);
            }

            if ($rowNumber > 0) {
                $matrix[$rowNumber] = $rowCells;
            }
        }

        if ($matrix === []) {
            return ['headers' => [], 'rows' => []];
        }

        ksort($matrix);
        $headerRowNumber = array_key_first($matrix);
        $headers = $matrix[$headerRowNumber];
        unset($matrix[$headerRowNumber]);

        $rows = [];
        foreach ($matrix as $rowNumber => $rowCells) {
            $rows[] = [
                'row_number' => $rowNumber,
                'cells' => $rowCells,
            ];
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * Extrait la table des chaînes partagées d'un fichier XLSX.
     *
     * @return array<int, string>
     */
    private function extractXlsxSharedStrings(ZipArchive $zip): array
    {
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml === false) {
            return [];
        }

        $xml = @simplexml_load_string($sharedStringsXml);
        if (! $xml) {
            return [];
        }

        $sharedStrings = [];
        foreach ($xml->si as $stringItem) {
            $text = '';
            if (isset($stringItem->t)) {
                $text = (string) $stringItem->t;
            } elseif (isset($stringItem->r)) {
                foreach ($stringItem->r as $run) {
                    $text .= (string) $run->t;
                }
            }

            $sharedStrings[] = $text;
        }

        return $sharedStrings;
    }

    /**
     * Extrait la valeur textuelle d'une cellule XLSX (chaîne partagée, inlineStr ou valeur brute).
     *
     * @param  array<int, string>  $sharedStrings
     */
    private function extractXlsxCellValue(\SimpleXMLElement $cellNode, array $sharedStrings): string
    {
        $cellType = (string) $cellNode['t'];

        if ($cellType === 'inlineStr') {
            if (isset($cellNode->is->t)) {
                return trim((string) $cellNode->is->t);
            }

            if (isset($cellNode->is->r)) {
                $inlineText = '';
                foreach ($cellNode->is->r as $run) {
                    $inlineText .= (string) $run->t;
                }

                return trim($inlineText);
            }

            return '';
        }

        $rawValue = isset($cellNode->v) ? (string) $cellNode->v : '';

        if ($cellType === 's' && isset($sharedStrings[(int) $rawValue])) {
            return trim($sharedStrings[(int) $rawValue]);
        }

        return trim($rawValue);
    }

    private function detectCsvDelimiter(string $firstLine): string
    {
        $semicolonCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");

        if ($semicolonCount >= $commaCount && $semicolonCount >= $tabCount && $semicolonCount > 0) {
            return ';';
        }

        if ($tabCount > $commaCount && $tabCount > 0) {
            return "\t";
        }

        return ',';
    }

    /**
     * @param  array<string|int, string>  $cells
     */
    private function isEmptyCellRow(array $cells): bool
    {
        foreach ($cells as $cellValue) {
            if (trim($cellValue) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parsePositiveInteger(string $rawValue): ?int
    {
        if ($rawValue === '') {
            return null;
        }

        $cleaned = ltrim($rawValue, '#');
        if (! ctype_digit($cleaned)) {
            return null;
        }

        $parsed = (int) $cleaned;

        return $parsed > 0 ? $parsed : null;
    }

    private function parseScore(string $rawValue): ?int
    {
        if ($rawValue === '') {
            return null;
        }

        $normalized = str_replace(',', '.', $rawValue);
        if (! is_numeric($normalized)) {
            return null;
        }

        return (int) round((float) $normalized);
    }

    /**
     * Encode un tableau de lignes en CSV UTF-8 avec BOM et séparateur point-virgule.
     *
     * @param  array<int, array<int, string>>  $rows
     */
    private function encodeCsvRows(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('SELECTION_CSV_BUFFER_FAILED: Impossible de créer le flux mémoire CSV.');
        }

        try {
            fwrite($stream, self::UTF8_BOM);

            foreach ($rows as $row) {
                fputcsv($stream, $row, ';');
            }

            rewind($stream);

            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }
}
