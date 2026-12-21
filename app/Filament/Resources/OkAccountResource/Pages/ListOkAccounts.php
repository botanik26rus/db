<?php
namespace App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Resources\OkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
class ListOkAccounts extends ListRecords
{
    protected static string $resource=OkAccountResource::class;
    protected function getHeaderActions(): array { return [Actions\CreateAction::make()->label('Добавить')->icon('heroicon-o-plus')]; }
}
