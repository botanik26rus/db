<?php
namespace App\Filament\Resources\VkApplicationResource\Pages;
use App\Filament\Resources\VkApplicationResource;
use App\Models\VkApplication;
use App\Filament\Support\CreateInventoryRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
class CreateVkApplication extends CreateInventoryRecord
{
    protected static string $resource=VkApplicationResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        Validator::make($data,['mode'=>['required',Rule::in(array_keys(VkApplication::MODES))],'client_id'=>['required','regex:/^[0-9]+$/',Rule::unique('vk_applications','client_id')->where('user_id',auth()->id())->where('mode',$data['mode'])]])->validate();
        $app=new VkApplication($data); $app->user_id=auth()->id(); $app->save(); return $app;
    }
    protected function afterCreate(): void { $this->data['client_secret']=$this->data['service_token']=null; }
}
