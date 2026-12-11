<?php

namespace App\Filament\Resources\VkAccountResource\Pages;

use App\Filament\Resources\VkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVkAccount extends CreateRecord
{
    protected static string $resource = VkAccountResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->vkAccounts()->create($data);
    }
}
