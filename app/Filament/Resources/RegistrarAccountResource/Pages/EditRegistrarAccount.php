<?php
namespace App\Filament\Resources\RegistrarAccountResource\Pages;

use App\Filament\Resources\RegistrarAccountResource;
use App\Services\Registrars\RegistrarAccountData;
use App\Services\Registrars\RegistrarDrivers;
use Filament\Resources\Pages\EditRecord;
use Filament\Actions\DeleteAction;

class EditRegistrarAccount extends EditRecord
{
    protected static string $resource = RegistrarAccountResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['credentials']);
        $driver = $this->record->registrar->api_driver;
        foreach (RegistrarDrivers::get($driver)->credentialFields() as $key => $definition) {
            $data['credential_'.$driver.'_'.$key] = $definition['secret'] ? null : ($this->record->credentials[$key] ?? null);
        }
        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RegistrarAccountData::prepare($data, $this->record);
    }

    protected function afterSave(): void
    {
        $driver = $this->record->registrar->api_driver;
        foreach (RegistrarDrivers::get($driver)->credentialFields() as $key => $definition) {
            if ($definition['secret']) {
                $this->data['credential_'.$driver.'_'.$key] = null;
            }
        }
    }

    protected function getHeaderActions(): array { return [DeleteAction::make()->label('Удалить')]; }
}
