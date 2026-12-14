<?php

namespace App\Filament\Resources\EmailAccountResource\Pages;

use App\Filament\Resources\EmailAccountResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateEmailAccount extends CreateInventoryRecord
{
    protected static string $resource = EmailAccountResource::class;


    protected function afterCreate(): void
    {
        $this->data['password'] = null;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->emailAccounts()->create(EmailAccountResource::composeAddress($data));
    }
}
