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
        return \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            \App\Models\User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $record=new OkAccount($data);
            $record->user_id=auth()->id();
            $record->save();
            return $record;
        });
    }
    protected function afterCreate(): void { $this->data['pass']=null; $this->data['code']=null; }
}
