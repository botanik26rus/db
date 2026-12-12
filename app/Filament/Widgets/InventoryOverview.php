<?php

namespace App\Filament\Widgets;

use App\Filament\Support\InventoryCounts;
use Composer\InstalledVersions;
use Filament\Widgets\Widget;

class InventoryOverview extends Widget
{
    protected string $view = 'filament.widgets.inventory-overview';
    protected int | string | array $columnSpan = 'full';
    protected static bool $isLazy = false;

    protected function getViewData(): array
    {
        $owner = auth()->user();
        return [
            'ownerName' => $owner->name,
            'filamentVersion' => InstalledVersions::getPrettyVersion('filament/filament') ?? '—',
            'cards' => InventoryCounts::forUser($owner),
        ];
    }
}
