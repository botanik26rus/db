<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\InventoryOverview;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Главная';
    protected static ?string $title = 'Главная';

    public function getWidgets(): array
    {
        return [InventoryOverview::class];
    }
}
