<?php

namespace App\Filament\Resources\EmailAccountResource\Pages;

use App\Filament\Resources\EmailAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmailAccounts extends ListRecords
{
    protected static string $resource = EmailAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\Filament\Support\HestiaMailAction::make(), \Filament\Actions\Action::make('domains')->label('Почтовые домены')->icon('heroicon-o-globe-alt')->url(\App\Filament\Resources\EmailDomainResource::getUrl()), CreateAction::make()->label('Добавить почтовый ящик')->icon('heroicon-o-plus')];
    }
}
