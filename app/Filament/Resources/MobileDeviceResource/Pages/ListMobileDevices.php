<?php

namespace App\Filament\Resources\MobileDeviceResource\Pages;

use App\Filament\Resources\MobileDeviceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMobileDevices extends ListRecords
{
    protected static string $resource = MobileDeviceResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить телефон')->icon('heroicon-o-plus')]; }
}
