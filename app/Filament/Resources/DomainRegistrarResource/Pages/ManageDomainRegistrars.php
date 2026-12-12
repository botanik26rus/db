<?php

namespace App\Filament\Resources\DomainRegistrarResource\Pages;

use App\Filament\Resources\DomainRegistrarResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageDomainRegistrars extends ManageRecords
{
    protected static string $resource = DomainRegistrarResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\Filament\Support\PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить регистратора'))];
    }
}
