<?php

namespace App\Filament\Resources\VkAccountResource\Pages;

use App\Filament\Resources\VkAccountResource;
use Filament\Actions;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVkAccount extends CreateInventoryRecord
{
    protected static string $resource = VkAccountResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $data['token']=$data['token']??'';
        return auth()->user()->vkAccounts()->create($data);
    }
}
