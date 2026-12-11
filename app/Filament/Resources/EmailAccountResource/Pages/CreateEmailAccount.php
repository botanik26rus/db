<?php

namespace App\Filament\Resources\EmailAccountResource\Pages;

use App\Filament\Resources\EmailAccountResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateEmailAccount extends CreateRecord
{
    protected static string $resource = EmailAccountResource::class;

    protected static bool $canCreateAnother = false;

    protected function afterCreate(): void
    {
        $this->data['password'] = null;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->emailAccounts()->create($data);
    }
}
