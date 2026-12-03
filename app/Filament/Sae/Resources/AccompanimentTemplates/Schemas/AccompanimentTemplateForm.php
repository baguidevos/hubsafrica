<?php

namespace App\Filament\Sae\Resources\AccompanimentTemplates\Schemas;

use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AccompanimentTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identité & Ciblage du Modèle')
                    ->description('Définissez un modèle de parcours réutilisable pour un niveau donné (ex: Préincubation, Incubation) ou pour tous vos programmes.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('name')
                                ->label('Nom du modèle')
                                ->placeholder('Ex: Parcours Préincubation Standard')
                                ->required()
                                ->minLength(3)
                                ->maxLength(255),

                            Select::make('level_id')
                                ->label('Niveau ciblé')
                                ->relationship('level', 'name')
                                ->searchable()
                                ->preload()
                                ->placeholder('Transversal (tous les niveaux)')
                                ->helperText('Associez ce modèle à un niveau précis (ex: Préincubation) ou laissez vide pour un modèle transversal.'),

                            TextInput::make('subtitle')
                                ->label('Sous-titre / Résumé court')
                                ->placeholder('Ex: Validation problème-solution, MVP et Business Model Canvas')
                                ->maxLength(255),

                            Grid::make(2)->schema([
                                TextInput::make('badge')
                                    ->label('Badge / Étiquette')
                                    ->placeholder('Ex: Préincubation')
                                    ->maxLength(80),

                                TextInput::make('duration_weeks')
                                    ->label('Durée totale estimée')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(260)
                                    ->suffix('semaines'),
                            ]),

                            Toggle::make('is_active')
                                ->label('Modèle actif')
                                ->helperText('Un modèle actif peut être déployé sur vos programmes.')
                                ->default(true)
                                ->inline(false),

                            Toggle::make('is_public')
                                ->label('Modèle public (partagé avec les autres SAE)')
                                ->helperText('Par défaut désactivé (réservé uniquement à votre SAE). Activez pour permettre aux autres SAE de déployer ce modèle.')
                                ->default(false)
                                ->inline(false),

                            Textarea::make('description')
                                ->label('Description méthodologique')
                                ->placeholder('Décrivez les objectifs pédagogiques, la cible et la logique de progression de ce modèle...')
                                ->rows(3)
                                ->maxLength(5000)
                                ->columnSpanFull(),
                        ]),
                    ]),

                Section::make('Phases & Jalons pédagogiques')
                    ->description('Ordonnez les grandes étapes du parcours. L\'ordre (1, 2, 3...) sert de référence pour rattacher les livrables ci-dessous.')
                    ->schema([
                        Repeater::make('phases')
                            ->label('Phases du modèle')
                            ->relationship()
                            ->orderColumn('position')
                            ->addActionLabel('Ajouter une phase')
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? 'Nouvelle phase')
                            ->schema([
                                Grid::make(3)->schema([
                                    TextInput::make('name')
                                        ->label('Nom de la phase')
                                        ->placeholder('Ex: Phase 1 : Idéation & Diagnostic')
                                        ->required()
                                        ->maxLength(255)
                                        ->columnSpan(2),

                                    TextInput::make('duration_weeks')
                                        ->label('Durée')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->maxValue(104)
                                        ->suffix('sem.'),
                                ]),

                                Textarea::make('description')
                                    ->label('Description')
                                    ->rows(2)
                                    ->columnSpanFull(),

                                Grid::make(2)->schema([
                                    Textarea::make('objectives')
                                        ->label('Objectifs pédagogiques')
                                        ->rows(2),

                                    Textarea::make('passing_criteria')
                                        ->label('Critères de passage au jalon suivant')
                                        ->rows(2),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make('Livrables attendus (Startups & SAEI)')
                    ->description('Définissez les livrables générés automatiquement lors du déploiement sur un programme.')
                    ->collapsible()
                    ->schema([
                        Repeater::make('deliverables')
                            ->label('Livrables du modèle')
                            ->relationship()
                            ->addActionLabel('Ajouter un livrable')
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? 'Nouveau livrable')
                            ->schema([
                                Grid::make(4)->schema([
                                    TextInput::make('name')
                                        ->label('Nom du livrable')
                                        ->placeholder('Ex: Business Model Canvas validé')
                                        ->required()
                                        ->maxLength(255)
                                        ->columnSpan(2),

                                    TextInput::make('phase_position')
                                        ->label('N° de phase')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->placeholder('Ex: 1')
                                        ->helperText('Position de la phase associée'),

                                    TextInput::make('sequence_order')
                                        ->label('Ordre')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->default(1)
                                        ->required(),
                                ]),

                                Grid::make(4)->schema([
                                    Select::make('target_type')
                                        ->label('Cible')
                                        ->options(DeliverableTarget::class)
                                        ->default(DeliverableTarget::STARTUP)
                                        ->required(),

                                    Select::make('responsible_role')
                                        ->label('Rôle responsable')
                                        ->options(DeliverableResponsibleRole::class)
                                        ->default(DeliverableResponsibleRole::FONDATEUR)
                                        ->required(),

                                    TextInput::make('passing_score')
                                        ->label('Score de passage')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(0)
                                        ->maxValue(100)
                                        ->default(70)
                                        ->suffix('/100'),

                                    Toggle::make('is_required')
                                        ->label('Obligatoire')
                                        ->default(true)
                                        ->inline(false),
                                ]),

                                Grid::make(2)->schema([
                                    Textarea::make('description')
                                        ->label('Description')
                                        ->rows(2),

                                    Textarea::make('instructions')
                                        ->label('Consignes de soumission')
                                        ->rows(2),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make("Critères d'évaluation Jury")
                    ->description('Définissez les critères de sélection et notation générés automatiquement sur chaque programme.')
                    ->collapsible()
                    ->schema([
                        Repeater::make('criteria')
                            ->label('Critères du modèle')
                            ->relationship()
                            ->orderColumn('position')
                            ->addActionLabel('Ajouter un critère')
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? 'Nouveau critère')
                            ->schema([
                                Grid::make(4)->schema([
                                    TextInput::make('name')
                                        ->label('Intitulé du critère')
                                        ->placeholder('Ex: Pertinence du problème & Marché')
                                        ->required()
                                        ->maxLength(255)
                                        ->columnSpan(2),

                                    TextInput::make('weight')
                                        ->label('Poids (%)')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->maxValue(100)
                                        ->default(20)
                                        ->required(),

                                    TextInput::make('max_score')
                                        ->label('Note max')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->maxValue(100)
                                        ->default(100)
                                        ->required(),
                                ]),

                                Textarea::make('description')
                                    ->label('Description / Grille de notation')
                                    ->rows(2)
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
