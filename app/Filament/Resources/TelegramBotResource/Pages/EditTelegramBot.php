<?php

namespace App\Filament\Resources\TelegramBotResource\Pages;

use App\Filament\Resources\TelegramBotResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditTelegramBot extends EditRecord
{
    protected static string $resource = TelegramBotResource::class;
    protected bool $refreshToken = false;

    protected function mutateFormDataBeforeFill(array $data): array { unset($data['bot_token']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->refreshToken = filled($data['bot_token'] ?? null);
        foreach (['bot_token'] as $field) if (!filled($data[$field] ?? null)) unset($data[$field]);
        return $data;
    }
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $fresh = TelegramBotResource::getEloquentQuery()->lockForUpdate()->findOrFail($record->id);
            return parent::handleRecordUpdate($fresh,$data);
        });
    }
    protected function afterSave(): void { $this->data['bot_token'] = null; if ($this->refreshToken) TelegramBotResource::refreshAndNotify($this->getRecord()); }

    protected function getHeaderActions(): array { return [TelegramBotResource::secretsAction(), TelegramBotResource::importTokenAction(), TelegramBotResource::refreshAction(), Actions\DeleteAction::make()->modalDescription('Удаляется только локальная запись.')]; }
}
