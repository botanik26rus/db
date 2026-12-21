<?php
namespace App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Resources\OkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
class EditOkAccount extends EditRecord
{
    protected static string $resource=OkAccountResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['pass'], $data['code']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['pass', 'code'] as $field) if (!filled($data[$field]??null)) unset($data[$field]);
        
        return $data;
    }
    protected function afterSave(): void { $this->data['pass']=null; $this->data['code']=null; }
    protected function getHeaderActions(): array { return [OkAccountResource::secretsAction(), OkAccountResource::primaryCheckAction(), OkAccountResource::primaryCheckAction(true), Actions\Action::make('addToken')->label('Добавить токен')->icon('heroicon-o-key')->url(fn()=>\App\Filament\Resources\OkAccountTokenResource::getUrl('create',['account'=>$this->record->id]))->visible(fn()=>!$this->record->trashed()), Actions\DeleteAction::make(),Actions\RestoreAction::make(),Actions\ForceDeleteAction::make()]; }
}
