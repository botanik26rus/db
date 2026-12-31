<?php

namespace App\Filament\Resources\TelegramAccountResource\Pages;

use App\Filament\Resources\TelegramAccountResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\TelegramAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateTelegramAccount extends CreateInventoryRecord
{
    protected static string $resource = TelegramAccountResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $record = new TelegramAccount($data);
            $record->user_id = auth()->id();
            $record->save();
            return $record;
        });
    }

    protected function afterCreate(): void { $this->data['cloud_password'] = null; $this->data['local_passcode'] = null; }
}
