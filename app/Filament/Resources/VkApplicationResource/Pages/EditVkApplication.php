<?php
namespace App\Filament\Resources\VkApplicationResource\Pages;
use App\Filament\Resources\VkApplicationResource;
use App\Models\VkApplication;
use Filament\Resources\Pages\EditRecord;
use Filament\Actions;
use Illuminate\Support\Facades\{DB,Gate,Validator};
use Illuminate\Validation\Rule;
use Illuminate\Database\Eloquent\Model;
class EditVkApplication extends EditRecord
{
    protected static string $resource=VkApplicationResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['client_secret'],$data['service_token']); return $data; }
    protected function handleRecordUpdate(Model $record,array $data): Model
    {
        return DB::transaction(function () use ($record,$data) {
            $app=VkApplication::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($record->id); Gate::authorize('update',$app);
            if ($app->tokens()->exists()) unset($data['client_id'],$data['mode']);
            foreach (['client_secret','service_token'] as $field) if (empty($data[$field])) unset($data[$field]);
            $data += ['client_id'=>$app->client_id,'mode'=>$app->mode];
            Validator::make($data,['mode'=>['required',Rule::in(array_keys(VkApplication::MODES))],'client_id'=>['required','regex:/^[0-9]+$/',Rule::unique('vk_applications','client_id')->where('user_id',auth()->id())->where('mode',$data['mode'])->ignore($app->id)]])->validate();
            $app->update($data); return $app;
        });
    }
    protected function afterSave(): void { $this->data['client_secret']=$this->data['service_token']=null; }
    private function owned(): VkApplication { $app=VkApplication::query()->ownedBy(auth()->id())->findOrFail($this->record->id); Gate::authorize('view',$app); return $app; }
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('revealSecret')->label('Показать защищённый ключ')->icon('heroicon-o-eye')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')->modalContent(fn()=>view('filament.email-accounts.reveal-password',['password'=>$this->owned()->client_secret??'Не задан'])),
            Actions\Action::make('revealService')->label('Показать сервисный ключ')->icon('heroicon-o-eye')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')->modalContent(fn()=>view('filament.email-accounts.reveal-password',['password'=>$this->owned()->service_token??'Не задан'])),
            Actions\DeleteAction::make()->visible(fn()=>!$this->record->tokens()->exists())->using(function(Model $record){return DB::transaction(function()use($record){$app=VkApplication::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($record->id);Gate::authorize('delete',$app);abort_if($app->tokens()->exists(),409);return $app->delete();});}),
        ];
    }
}
