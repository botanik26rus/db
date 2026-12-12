<?php

namespace App\Filament\Resources\VpsHosterResource\Pages;

use App\Filament\Resources\VpsHosterResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVpsHoster extends CreateInventoryRecord
{
    protected static string $resource = VpsHosterResource::class;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->vpsHosters()->create($data); }
    protected function afterCreate(): void { $this->data['password'] = null; }
}
