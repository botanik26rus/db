<?php

namespace App\Filament\Resources\VpsHosterResource\Pages;

use App\Filament\Resources\VpsHosterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVpsHosters extends ListRecords
{
    protected static string $resource = VpsHosterResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить хостера')->icon('heroicon-o-plus')]; }
}
