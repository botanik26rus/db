<?php
namespace App\Filament\Resources\HestiaConnectionResource\Pages;

use App\Filament\Resources\HestiaConnectionResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\HestiaConnection;
use Illuminate\Database\Eloquent\Model;

class CreateHestiaConnection extends CreateInventoryRecord
{
    protected static string $resource = HestiaConnectionResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        $record = new HestiaConnection(HestiaConnectionResource::prepare($data));
        $record->owner()->associate(auth()->user());
        $record->save();
        return $record;
    }
    protected function afterCreate(): void { $this->data['access_key'] = $this->data['secret_key'] = null; }
}
