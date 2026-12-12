<?php

namespace App\Filament\Resources\VkAccountResource\Pages;

use App\Filament\Resources\VkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListVkAccounts extends ListRecords
{
    protected static string $resource = VkAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('oauth')->label('Получить токен ВК')->icon('heroicon-o-key')->url(fn()=>route('vk.oauth.choose', absolute:false)),
            Actions\CreateAction::make()->label('Добавить аккаунт')->icon('heroicon-o-plus'),
        ];
    }
}
