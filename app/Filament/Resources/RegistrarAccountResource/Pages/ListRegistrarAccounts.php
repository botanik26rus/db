<?php
namespace App\Filament\Resources\RegistrarAccountResource\Pages;

use App\Filament\Resources\RegistrarAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRegistrarAccounts extends ListRecords
{
    protected static string $resource = RegistrarAccountResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить учётную запись')->icon('heroicon-o-plus')]; }
}
