<?php
namespace App\Filament\Resources\OkApplicationResource\Pages;
use App\Filament\Resources\OkApplicationResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\OkApplication;
use Illuminate\Database\Eloquent\Model;
class CreateOkApplication extends CreateInventoryRecord
{
    protected static string $resource=OkApplicationResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        $record=new OkApplication($data);
        $record->user_id=auth()->id();
        $record->save();
        return $record;
    }
    protected function afterCreate(): void { $this->data['client_secret']=null; }
}
