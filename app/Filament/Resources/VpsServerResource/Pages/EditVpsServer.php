<?php

namespace App\Filament\Resources\VpsServerResource\Pages;

use App\Filament\Resources\VpsServerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditVpsServer extends EditRecord
{
    protected static string $resource = VpsServerResource::class;
    protected function getHeaderActions(): array { return [DeleteAction::make()->label('Удалить')->modalDescription('Сервер и все его учётные записи для входа будут удалены.')]; }
}
