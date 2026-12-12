<?php

namespace App\Filament\Resources\DomainResource\Pages;

use App\Filament\Resources\DomainResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDomains extends ListRecords
{
    protected static string $resource = DomainResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('importApi')->label('Загрузить из API')->icon('heroicon-o-arrow-down-tray')
                ->schema([\Filament\Forms\Components\Select::make('account_id')->label('API-подключение')
                    ->options(fn () => \App\Filament\Resources\RegistrarAccountResource::accountOptions())
                    ->helperText('Сначала создайте подключение в разделе «Учётные записи регистраторов».')->searchable()->required()])
                ->action(fn (array $data) => \App\Filament\Resources\RegistrarAccountResource::importFrom((int) $data['account_id'])),
            Actions\CreateAction::make()->label('Добавить домен')->icon('heroicon-o-plus'),
        ];
    }
}
