<?php

namespace App\Filament\Resources\WebsiteResource\Pages;

use App\Filament\Resources\WebsiteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebsites extends ListRecords
{
    protected static string $resource = WebsiteResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить сайт')->icon('heroicon-o-plus')]; }
}
