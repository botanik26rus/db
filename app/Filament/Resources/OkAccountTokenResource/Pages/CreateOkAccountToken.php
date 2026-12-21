<?php
namespace App\Filament\Resources\OkAccountTokenResource\Pages;
use App\Filament\Resources\OkAccountTokenResource;
use App\Filament\Support\CreateInventoryRecord;
use App\Models\OkAccountToken;
use Illuminate\Database\Eloquent\Model;
class CreateOkAccountToken extends CreateInventoryRecord
{
    protected static string $resource=OkAccountTokenResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        $record=new OkAccountToken($data);
        $record->user_id=auth()->id();
        $record->save();
        return $record;
    }
    protected function afterCreate(): void { $this->data['access_token']=null; $this->data['refresh_token']=null; $this->data['session_secret_key']=null; }
}
