<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum AccompanimentTemplateApplyMode: string implements HasDescription, HasLabel
{
    case MERGE = 'merge';
    case REPLACE = 'replace';

    public static function resolve(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return self::tryFrom((string) $value) ?? self::MERGE;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::MERGE => 'Fusionner / Mettre à jour',
            self::REPLACE => 'Remplacer (supprimer les anciens)',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::MERGE => 'Conserve les phases, livrables et critères existants et ajoute ou met à jour ceux du modèle.',
            self::REPLACE => 'Supprime les phases, livrables et critères actuels du programme avant d\'appliquer le nouveau parcours.',
        };
    }
}
