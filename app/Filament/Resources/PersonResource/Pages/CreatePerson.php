<?php

namespace App\Filament\Resources\PersonResource\Pages;

use App\Filament\Resources\PersonResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePerson extends CreateInventoryRecord
{
    protected static string $resource = PersonResource::class;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->persons()->create($data); }
}
