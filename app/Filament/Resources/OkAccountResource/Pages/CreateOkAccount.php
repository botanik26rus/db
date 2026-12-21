<?php
namespace App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Resources\OkAccountResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\OkAccount;
use Illuminate\Database\Eloquent\Model;
class CreateOkAccount extends CreateInventoryRecord
{
    protected static string $resource=OkAccountResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        $record=new OkAccount($data);
        $record->user_id=auth()->id();
        $record->save();
        return $record;
    }
    protected function afterCreate(): void { $this->data['pass']=null; $this->data['code']=null; }
}
