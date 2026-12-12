<?php

namespace App\Filament\Resources\VpsServerResource\Pages;

use App\Filament\Resources\VpsServerResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVpsServer extends CreateInventoryRecord
{
    protected static string $resource = VpsServerResource::class;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->vpsServers()->create($data); }
}
