<?php

namespace App\Filament\Resources\VpsHosterResource\Pages;

use App\Filament\Resources\VpsHosterResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVpsHoster extends CreateRecord
{
    protected static string $resource = VpsHosterResource::class;
    protected static bool $canCreateAnother = false;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->vpsHosters()->create($data); }
    protected function afterCreate(): void { $this->data['password'] = null; }
}
