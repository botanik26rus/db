<?php

namespace App\Filament\Resources\CmsPlatformResource\Pages;

use App\Filament\Resources\CmsPlatformResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageCmsPlatforms extends ManageRecords
{
    protected static string $resource = CmsPlatformResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\Filament\Support\PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить CMS / платформу'))];
    }
}
