<?php
namespace App\Filament\Resources\HestiaConnectionResource\Pages;

use App\Filament\Resources\{HestiaConnectionResource, WebsiteResource};
use Filament\Actions\{Action, CreateAction};
use Filament\Resources\Pages\ListRecords;

class ListHestiaConnections extends ListRecords
{
    protected static string $resource = HestiaConnectionResource::class;
    protected function getHeaderActions(): array
    {
        return [Action::make('websites')->label('Сайты')->icon('heroicon-o-globe-alt')->color('gray')->url(fn () => WebsiteResource::getUrl('index')), CreateAction::make()->label('Добавить подключение')->icon('heroicon-o-plus')];
    }
}
