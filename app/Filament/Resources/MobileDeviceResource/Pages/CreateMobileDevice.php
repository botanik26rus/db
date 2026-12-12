<?php

namespace App\Filament\Resources\MobileDeviceResource\Pages;

use App\Filament\Resources\MobileDeviceResource;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateMobileDevice extends CreateInventoryRecord
{
    protected static string $resource = MobileDeviceResource::class;
    protected function handleRecordCreation(array $data): Model { return \App\Models\MobileDevice::createWithDefaultSlot(auth()->user(), $data); }
}
