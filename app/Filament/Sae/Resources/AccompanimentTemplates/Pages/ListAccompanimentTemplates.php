<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates\Pages;

use App\Filament\Sae\Resources\AccompanimentTemplates\AccompanimentTemplateResource;
use App\Models\Level;
use App\Services\AccompanimentTemplateService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListAccompanimentTemplates extends ListRecords
{
    protected static string $resource = AccompanimentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importJson')
                ->label('Importer un JSON')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->slideOver()
                ->modalHeading("Importer un modèle d'accompagnement (JSON)")
                ->modalDescription('Téléversez un fichier .json ou collez directement son contenu pour créer un modèle complet (phases, livrables et critères).')
                ->form([
                    FileUpload::make('json_file')
                        ->label('Fichier JSON')
                        ->acceptedFileTypes(['application/json', 'text/plain', '.json'])
                        ->storeFiles(false)
                        ->maxSize(2048)
                        ->helperText('Sélectionnez un fichier .json exporté ou préparé (max 2 Mo).'),

                    Textarea::make('json_content')
                        ->label('Ou collez le JSON directement')
                        ->rows(8)
                        ->placeholder('{"schema_version": 1, "name": "...", "phases": [...], "deliverables": [...]}')
                        ->helperText('Utilisé si aucun fichier n\'est téléversé.'),

                    Select::make('level_id')
                        ->label('Niveau ciblé (Optionnel)')
                        ->options(fn (): array => Level::query()->orderBy('order')->pluck('name', 'id')->all())
                        ->placeholder('Détection automatique depuis le JSON')
                        ->searchable()
                        ->helperText('Laissez vide pour associer automatiquement le niveau indiqué dans le JSON (ex: Préincubation).'),

                    Toggle::make('is_public')
                        ->label('Rendre ce modèle public (partagé avec les autres SAE)')
                        ->helperText('Par défaut privé à votre SAE.')
                        ->default(false)
                        ->inline(false),
                ])
                ->action(function (array $data, AccompanimentTemplateService $service): void {
                    $sae = filament()->getTenant();
                    $rawJson = null;

                    if (($data['json_file'] ?? null) instanceof TemporaryUploadedFile) {
                        $rawJson = $data['json_file']->get();
                    } elseif (is_string($data['json_content'] ?? null) && trim($data['json_content']) !== '') {
                        $rawJson = $data['json_content'];
                    }

                    if (! is_string($rawJson) || trim($rawJson) === '') {
                        Notification::make()
                            ->title('Fichier ou contenu JSON requis')
                            ->body('Veuillez téléverser un fichier .json ou coller un contenu JSON valide.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $overrideLevelId = filled($data['level_id'] ?? null) ? (int) $data['level_id'] : null;
                        $template = $service->importFromJson(
                            $sae,
                            $rawJson,
                            $overrideLevelId,
                            (bool) ($data['is_public'] ?? false),
                        );

                        Notification::make()
                            ->title('Modèle importé avec succès !')
                            ->success()
                            ->body("« {$template->name} » créé : {$template->phases->count()} phase(s), {$template->deliverables->count()} livrable(s), {$template->criteria->count()} critère(s).")
                            ->send();
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()
                            ->title('Échec de l\'import JSON')
                            ->danger()
                            ->body($exception->getMessage())
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
