<?php

namespace App\Filament\Resources\PersonResource\Pages;

use App\Filament\Resources\PersonResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPerson extends EditRecord
{
    protected static string $resource = PersonResource::class;
    protected function getHeaderActions(): array { return [DeleteAction::make()->label('Удалить')->modalDescription('Персона удалится, SIM-карты сохранятся без привязки к ней.')]; }
}
