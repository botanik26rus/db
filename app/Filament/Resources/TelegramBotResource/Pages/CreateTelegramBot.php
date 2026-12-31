<?php

namespace App\Filament\Resources\TelegramBotResource\Pages;

use App\Filament\Resources\TelegramBotResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\TelegramBot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateTelegramBot extends CreateInventoryRecord
{
    protected static string $resource = TelegramBotResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $record = new TelegramBot($data);
            $record->user_id = auth()->id();
            $record->save();
            return $record;
        });
    }

    protected function afterCreate(): void { $this->data['bot_token'] = null; TelegramBotResource::refreshAndNotify($this->getRecord()); }
}
