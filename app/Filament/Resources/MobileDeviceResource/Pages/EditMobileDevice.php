<?php

namespace App\Filament\Resources\MobileDeviceResource\Pages;

use App\Filament\Resources\MobileDeviceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMobileDevice extends EditRecord
{
    protected static string $resource = MobileDeviceResource::class;
    protected function getHeaderActions(): array { return [DeleteAction::make()->label('Удалить')->modalDescription('Телефон и его слоты удалятся. SIM-карты сохранятся без привязки к этим слотам.')]; }
}
