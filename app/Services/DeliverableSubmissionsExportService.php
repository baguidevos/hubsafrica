<?php

namespace App\Services;

use App\Enums\DeliverableSubmissionStatus;
use App\Models\DeliverableSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliverableSubmissionsExportService
{
    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return [
            'N° Livrable',
            'Livrable',
            'Nom complet',
            'Prénom',
            'Nom',
            'Email',
            'Téléphone',
            'Projet',
            'Cohorte',
            'Version',
            'Statut',
            'En retard',
            'Note (/100)',
            'Déposé le',
            'Nom du fichier',
            'Commentaire',
        ];
    }

    /**
     * Formate une ligne d'export pour un livrable déposé (fonction pure sur le modèle déjà chargé).
     *
     * @return list<int|float|string>
     */
    public function formatRow(DeliverableSubmission $submission): array
    {
        $entrepreneur = $submission->entrepreneur;
        $submittedBy = $submission->submittedBy;

        $fullName = $entrepreneur !== null
            ? trim($entrepreneur->full_name)
            : trim((string) ($submittedBy?->name ?? ''));

        $email = (string) ($entrepreneur?->email ?? $submittedBy?->email ?? '');

        $statusLabel = $submission->status instanceof DeliverableSubmissionStatus
            ? ($submission->status->getLabel() ?? $submission->status->value)
            : (string) ($submission->status ?? '');

        $sequenceOrder = $submission->definition?->sequence_order;
        $latestScore = $submission->latestEvaluation?->score;

        return [
            $sequenceOrder !== null ? (int) $sequenceOrder : '',
            (string) ($submission->definition?->name ?? ''),
            $fullName !== '' ? $fullName : '—',
            (string) ($entrepreneur?->first_name ?? ''),
            (string) ($entrepreneur?->last_name ?? ''),
            $email,
            (string) ($entrepreneur?->phone ?? ''),
            (string) ($submission->project?->name ?? 'Livrable SAEI / Programme'),
            (string) ($submission->cohort?->name ?? ''),
            'v'.(int) ($submission->version ?? 1),
            $statusLabel,
            $submission->is_late ? 'Oui' : 'Non',
            $latestScore !== null ? (float) $latestScore : '',
            $submission->submitted_at?->format('d/m/Y H:i') ?? '',
            (string) ($submission->file_name ?? ''),
            (string) ($submission->comment ?? ''),
        ];
    }

    public function buildFilename(?string $saeSlug = null, ?string $deliverableName = null): string
    {
        $parts = ['livrables-deposes'];

        if (filled($deliverableName)) {
            $parts[] = Str::slug($deliverableName);
        }

        if (filled($saeSlug)) {
            $parts[] = Str::slug($saeSlug);
        }

        $parts[] = now()->format('Ymd-His');

        return implode('-', array_filter($parts)).'.xlsx';
    }

    /**
     * @param  Builder<DeliverableSubmission>|Collection<int, DeliverableSubmission>  $submissions
     */
    public function writeXlsx(Builder|Collection $submissions, ?string $path = null): void
    {
        $records = $this->resolveRecords($submissions);

        $writer = new Writer;
        $writer->openToFile($path ?? 'php://output');

        $headerStyle = (new Style)->setFontBold();
        $writer->addRow(new Row(
            array_map(fn (string $label): Cell => new StringCell($label, $headerStyle), $this->headers()),
            $headerStyle,
        ));

        foreach ($records as $submission) {
            $writer->addRow(new Row(
                array_map($this->toSafeCell(...), $this->formatRow($submission)),
            ));
        }

        $writer->close();
    }

    /**
     * @param  Builder<DeliverableSubmission>|Collection<int, DeliverableSubmission>  $submissions
     */
    public function streamXlsx(
        Builder|Collection $submissions,
        ?string $saeSlug = null,
        ?string $deliverableName = null,
    ): StreamedResponse {
        $filename = $this->buildFilename($saeSlug, $deliverableName);

        return response()->streamDownload(
            function () use ($submissions): void {
                $this->writeXlsx($submissions);
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    /**
     * @param  Builder<DeliverableSubmission>|Collection<int, DeliverableSubmission>  $submissions
     * @return Collection<int, DeliverableSubmission>
     */
    private function resolveRecords(Builder|Collection $submissions): Collection
    {
        if ($submissions instanceof Collection) {
            return $submissions;
        }

        return (clone $submissions)
            ->with([
                'definition',
                'cohort',
                'project',
                'entrepreneur',
                'submittedBy',
                'latestEvaluation',
            ])
            ->get();
    }

    /**
     * Convertit une valeur en cellule XLSX sécurisée (évite l'injection de formules Excel).
     */
    private function toSafeCell(int|float|string $value): Cell
    {
        if (is_string($value) && $value !== '') {
            return new StringCell($value, null);
        }

        return Cell::fromValue($value);
    }
}
