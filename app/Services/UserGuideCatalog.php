<?php

namespace App\Services;

class UserGuideCatalog
{
    private const GUIDES_DIRECTORY = 'docs/guides';

    /**
     * Registre déclaratif des guides PDF par panel.
     * Pour activer un nouveau guide (ex. Coach ou Administrateur), il suffit de déposer
     * le fichier PDF correspondant dans `public/docs/guides/`.
     *
     * @var array<string, array{filename: string, download_filename: string, title: string, subtitle: string}>
     */
    private const PANEL_GUIDES = [
        'sae' => [
            'filename' => 'guide-responsable-sae.pdf',
            'download_filename' => 'Guide-Responsable-SAE-Hubs-Africa.pdf',
            'title' => 'Guide Utilisateur — Responsable de SAE',
            'subtitle' => 'Manuel officiel complet pour piloter vos programmes, cohortes, jurys, accompagnements et indicateurs M&E.',
        ],
        'entrepreneur' => [
            'filename' => 'guide-entrepreneur.pdf',
            'download_filename' => 'Guide-Entrepreneur-Hubs-Africa.pdf',
            'title' => 'Guide Utilisateur — Entrepreneur',
            'subtitle' => 'Manuel officiel complet pour suivre votre projet, vos livrables, vos séances de coaching et vos candidatures.',
        ],
        'coach' => [
            'filename' => 'guide-coach.pdf',
            'download_filename' => 'Guide-Coach-Hubs-Africa.pdf',
            'title' => 'Guide Utilisateur — Coach & Mentor',
            'subtitle' => 'Manuel officiel complet pour accompagner vos startups, animer les séances et participer aux jurys.',
        ],
        'hubs-hq' => [
            'filename' => 'guide-administrateur.pdf',
            'download_filename' => 'Guide-Administrateur-Hubs-Africa.pdf',
            'title' => 'Guide Utilisateur — Administrateur Hubs Africa',
            'subtitle' => 'Manuel officiel complet d\'administration de la plateforme, des structures SAE et des paramètres globaux.',
        ],
    ];

    /**
     * Alias acceptés dans les URLs ou identifiants de panel.
     *
     * @var array<string, string>
     */
    private const PANEL_ALIASES = [
        'admin' => 'hubs-hq',
        'administrateur' => 'hubs-hq',
    ];

    public function __construct(
        private readonly ?string $baseDirectory = null,
    ) {}

    public function normalizePanelKey(string $panel): string
    {
        $normalized = strtolower(trim($panel));

        return self::PANEL_ALIASES[$normalized] ?? $normalized;
    }

    /**
     * Retourne les métadonnées d'un guide pour un panel donné, qu'il soit déjà présent sur disque ou non.
     *
     * @return array{
     *     panel: string,
     *     title: string,
     *     subtitle: string,
     *     filename: string,
     *     download_filename: string,
     *     absolute_path: string,
     *     is_available: bool,
     *     size_bytes: int|null,
     *     formatted_size: string|null,
     *     preview_url: string|null,
     *     download_url: string|null
     * }|null
     */
    public function findForPanel(string $panel): ?array
    {
        $panelKey = $this->normalizePanelKey($panel);
        $definition = self::PANEL_GUIDES[$panelKey] ?? null;

        if ($definition === null) {
            return null;
        }

        $absolutePath = $this->resolveAbsolutePath($definition['filename']);
        $isAvailable = is_file($absolutePath) && is_readable($absolutePath);
        $sizeBytes = $isAvailable ? (filesize($absolutePath) ?: null) : null;

        return [
            'panel' => $panelKey,
            'title' => $definition['title'],
            'subtitle' => $definition['subtitle'],
            'filename' => $definition['filename'],
            'download_filename' => $definition['download_filename'],
            'absolute_path' => $absolutePath,
            'is_available' => $isAvailable,
            'size_bytes' => $sizeBytes,
            'formatted_size' => $sizeBytes !== null ? $this->formatFileSize($sizeBytes) : null,
            'preview_url' => $isAvailable ? route('user-guides.preview', ['panel' => $panelKey]) : null,
            'download_url' => $isAvailable ? route('user-guides.download', ['panel' => $panelKey]) : null,
        ];
    }

    /**
     * Retourne les métadonnées uniquement si le fichier PDF existe et est lisible.
     *
     * @return array{
     *     panel: string,
     *     title: string,
     *     subtitle: string,
     *     filename: string,
     *     download_filename: string,
     *     absolute_path: string,
     *     is_available: bool,
     *     size_bytes: int|null,
     *     formatted_size: string|null,
     *     preview_url: string|null,
     *     download_url: string|null
     * }|null
     */
    public function findAvailableForPanel(string $panel): ?array
    {
        $guide = $this->findForPanel($panel);

        if ($guide === null || ! $guide['is_available']) {
            return null;
        }

        return $guide;
    }

    public function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1_048_576) {
            return number_format($bytes / 1_048_576, 1, ',', ' ').' Mo';
        }

        if ($bytes >= 1_024) {
            return number_format($bytes / 1_024, 0, ',', ' ').' Ko';
        }

        return $bytes.' o';
    }

    private function resolveAbsolutePath(string $filename): string
    {
        $directory = $this->baseDirectory ?? public_path(self::GUIDES_DIRECTORY);

        return rtrim($directory, DIRECTORY_SEPARATOR.'/').DIRECTORY_SEPARATOR.$filename;
    }
}
