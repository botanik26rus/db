<?php
namespace App\Filament\Resources\OkAccountTokenResource\Pages;
use App\Filament\Resources\OkAccountTokenResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
class EditOkAccountToken extends EditRecord
{
    protected static string $resource=OkAccountTokenResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['access_token'], $data['refresh_token'], $data['session_secret_key']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['access_token', 'refresh_token', 'session_secret_key'] as $field) if (!filled($data[$field]??null)) unset($data[$field]);
        unset($data['ok_account_id']);
        return $data;
    }
    protected function afterSave(): void { $this->data['access_token']=null; $this->data['refresh_token']=null; $this->data['session_secret_key']=null; }
    protected function getHeaderActions(): array { return [OkAccountTokenResource::secretsAction(), OkAccountTokenResource::checkAction(), OkAccountTokenResource::checkAction(true), OkAccountTokenResource::lifecycleAction(true), OkAccountTokenResource::lifecycleAction(), OkAccountTokenResource::primaryAction(), Actions\DeleteAction::make()->modalDescription('Удаляется только локальная запись.')]; }
}
