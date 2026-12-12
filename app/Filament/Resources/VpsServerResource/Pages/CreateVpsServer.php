<?php

namespace App\Filament\Resources\VpsServerResource\Pages;

use App\Filament\Resources\VpsServerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVpsServer extends CreateRecord
{
    protected static string $resource = VpsServerResource::class;
    protected static bool $canCreateAnother = false;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->vpsServers()->create($data); }
    protected function getRedirectUrl(): string { return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]); }
}
