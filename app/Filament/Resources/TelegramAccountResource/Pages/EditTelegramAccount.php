<?php

namespace App\Filament\Resources\TelegramAccountResource\Pages;

use App\Filament\Resources\TelegramAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditTelegramAccount extends EditRecord
{
    protected static string $resource = TelegramAccountResource::class;

    protected function mutateFormDataBeforeFill(array $data): array { unset($data['cloud_password'], $data['local_passcode']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['cloud_password', 'local_passcode'] as $field) if (!filled($data[$field] ?? null)) unset($data[$field]);
        return $data;
    }
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $fresh = TelegramAccountResource::getEloquentQuery()->lockForUpdate()->findOrFail($record->id);
            return parent::handleRecordUpdate($fresh,$data);
        });
    }
    protected function afterSave(): void { $this->data['cloud_password'] = null; $this->data['local_passcode'] = null; }

    public function hasCombinedRelationManagerTabsWithContent(): bool { return true; }
    public function getContentTabComponent(): \Filament\Schemas\Components\Tabs\Tab
    {
        return parent::getContentTabComponent()->label('Основное')->icon('heroicon-o-user-circle');
    }

    protected function getHeaderActions(): array { return [TelegramAccountResource::sessionAction(), TelegramAccountResource::importAction('check'), TelegramAccountResource::importAction('bots'), TelegramAccountResource::importAction('communities'), TelegramAccountResource::secretsAction(), TelegramAccountResource::deleteAction()]; }
}
