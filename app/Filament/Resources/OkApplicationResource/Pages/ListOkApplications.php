<?php
namespace App\Filament\Resources\OkApplicationResource\Pages;
use App\Filament\Resources\OkApplicationResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
class ListOkApplications extends ListRecords
{
    protected static string $resource=OkApplicationResource::class;
    protected function getHeaderActions(): array { return [Actions\Action::make('docs')->label('Как создать приложение')->icon('heroicon-o-question-mark-circle')->url('https://apiok.ru/dev/app/create')->openUrlInNewTab(), Actions\CreateAction::make()->label('Добавить приложение')->icon('heroicon-o-plus')]; }
}
