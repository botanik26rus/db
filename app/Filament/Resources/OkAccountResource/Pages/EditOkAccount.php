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
        // The blank value of a legacy record is not a request to change its identity.
        if (array_key_exists('okid',$data) && trim((string)$data['okid'])==='' && trim((string)$this->record->okid)==='') unset($data['okid']);
        return $data;
    }
    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($record,$data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $fresh=OkAccountResource::getEloquentQuery()->lockForUpdate()->findOrFail($record->id);
            return parent::handleRecordUpdate($fresh,$data);
        });
    }
    protected function afterSave(): void { $this->data['pass']=null; $this->data['code']=null; }
    protected function getHeaderActions(): array { return [OkAccountResource::secretsAction(), OkAccountResource::primaryCheckAction(), OkAccountResource::primaryCheckAction(true), Actions\Action::make('addToken')->label('Добавить токен')->icon('heroicon-o-key')->url(fn()=>\App\Filament\Resources\OkAccountTokenResource::getUrl('create',['account'=>$this->record->id]))->visible(fn()=>!$this->record->trashed()), Actions\DeleteAction::make(),Actions\RestoreAction::make(),Actions\ForceDeleteAction::make()]; }
}
