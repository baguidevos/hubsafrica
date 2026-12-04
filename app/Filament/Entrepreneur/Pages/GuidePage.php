<?php

namespace App\Filament\Entrepreneur\Pages;

use App\Filament\Concerns\InteractsWithUserGuide;
use Filament\Pages\Page;

class GuidePage extends Page
{
    use InteractsWithUserGuide;

    protected static string|\UnitEnum|null $navigationGroup = 'Aide';

    protected static ?string $navigationLabel = 'Guide d\'utilisation';

    protected static ?string $title = 'Guide d\'utilisation Entrepreneur';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bookmark-square';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.sae.pages.guide-page';
}
