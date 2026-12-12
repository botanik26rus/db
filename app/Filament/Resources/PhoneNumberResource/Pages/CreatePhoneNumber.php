<?php

namespace App\Filament\Resources\PhoneNumberResource\Pages;

use App\Filament\Resources\PhoneNumberResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePhoneNumber extends CreateInventoryRecord
{
    protected static string $resource = PhoneNumberResource::class;
    protected function afterCreate(): void { $this->data['password'] = null; }
    protected function handleRecordCreation(array $data): Model { return auth()->user()->phoneNumbers()->create($data); }
}
