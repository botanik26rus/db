<?php
namespace App\Filament\Resources\OkAccountTokenResource\Pages;
use App\Filament\Resources\OkAccountTokenResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
class ListOkAccountTokens extends ListRecords
{
    protected static string $resource=OkAccountTokenResource::class;
    protected function getHeaderActions(): array { return [Actions\CreateAction::make()->label('Добавить')->icon('heroicon-o-plus')]; }
}
