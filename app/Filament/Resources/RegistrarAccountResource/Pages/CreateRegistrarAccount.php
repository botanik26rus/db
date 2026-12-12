<?php
namespace App\Filament\Resources\RegistrarAccountResource\Pages;

use App\Filament\Resources\RegistrarAccountResource;
use App\Services\Registrars\RegistrarAccountData;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRegistrarAccount extends CreateInventoryRecord
{
    protected static string $resource = RegistrarAccountResource::class;
    protected function afterCreate(): void
    {
        foreach (array_keys($this->data ?? []) as $field) {
            if (str_starts_with($field, 'credential_')) {
                $this->data[$field] = null;
            }
        }
    }
    protected function handleRecordCreation(array $data): Model
    {
        return auth()->user()->registrarAccounts()->create(RegistrarAccountData::prepare($data));
    }
}
