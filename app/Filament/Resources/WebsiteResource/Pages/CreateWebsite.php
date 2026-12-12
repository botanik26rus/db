<?php

namespace App\Filament\Resources\WebsiteResource\Pages;

use App\Filament\Resources\WebsiteResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateWebsite extends CreateInventoryRecord
{
    protected static string $resource = WebsiteResource::class;
    protected function handleRecordCreation(array $data): Model { return auth()->user()->websites()->create($data); }
}
