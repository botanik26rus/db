<?php

namespace App\Filament\Resources\PhoneNumberResource\Pages;

use App\Filament\Resources\PhoneNumberResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePhoneNumber extends CreateRecord
{
    protected static string $resource = PhoneNumberResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->phoneNumbers()->create($data);
    }
}
