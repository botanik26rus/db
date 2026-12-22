<?php
namespace App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Resources\OkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
class ListOkAccounts extends ListRecords
{
    protected static string $resource=OkAccountResource::class;
    protected function getHeaderActions(): array { return [Actions\Action::make('oauth')->label('Получить токен ОК')->icon('heroicon-o-key')->url(fn()=>route('ok.oauth.choose',absolute:false)), Actions\CreateAction::make()->label('Добавить аккаунт')->icon('heroicon-o-plus')]; }
}
