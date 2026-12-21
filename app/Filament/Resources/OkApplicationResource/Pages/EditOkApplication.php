<?php
namespace App\Filament\Resources\OkApplicationResource\Pages;
use App\Filament\Resources\OkApplicationResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
class EditOkApplication extends EditRecord
{
    protected static string $resource=OkApplicationResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['client_secret']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['client_secret'] as $field) if (!filled($data[$field]??null)) unset($data[$field]);
        
        return $data;
    }
    protected function afterSave(): void { $this->data['client_secret']=null; }
    protected function getHeaderActions(): array { return [OkApplicationResource::secretsAction(), Actions\Action::make('addToken')->label('Добавить токен')->icon('heroicon-o-key')->url(fn()=>\App\Filament\Resources\OkAccountTokenResource::getUrl('create',['application'=>$this->record->id])), Actions\DeleteAction::make()->visible(fn()=>!$this->record->tokens()->exists())]; }
}
