<?php

namespace App\Filament\Resources\VpsServerResource\Pages;

use App\Filament\Resources\VpsServerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVpsServers extends ListRecords
{
    protected static string $resource = VpsServerResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить VPS-сервер')->icon('heroicon-o-plus')]; }
}
