<?php
namespace App\Filament\Resources\RegistrarAccountResource\Pages;

use App\Filament\Resources\RegistrarAccountResource;
use App\Services\Registrars\RegistrarAccountData;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRegistrarAccount extends CreateRecord
{
    protected static string $resource = RegistrarAccountResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->registrarAccounts()->create(RegistrarAccountData::prepare($data));
    }
}
