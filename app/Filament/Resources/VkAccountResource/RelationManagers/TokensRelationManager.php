<?php
namespace App\Filament\Resources\VkAccountResource\RelationManagers;

use App\Models\{VkAccount,VkAccountToken,VkApplication};
use App\Services\Vk\{VkMonitor,VkTokenPermissions,VkManualTokens,VkApiException,VkFriendRequests};
use Filament\Forms\Components\{Select,TextInput};
use Filament\Notifications\Notification;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\{TextColumn,IconColumn};
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB,Gate};

class TokensRelationManager extends RelationManager
{
    protected static string $relationship='oauthTokens';
    protected static ?string $title='Токены';
    private function account(): VkAccount
    {
        $account=VkAccount::query()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->id);
        Gate::authorize('update',$account); return $account;
    }
    private function entry(VkAccountToken $record): VkAccountToken
    {
        $entry=$this->account()->oauthTokens()->ownedBy(auth()->id())->whereHas('application',fn($q)=>$q->ownedBy(auth()->id()))->findOrFail($record->id);
        Gate::authorize('update',$entry); return $entry;
    }
    public function table(Table $table): Table
    {
        Gate::authorize('view',$this->getOwnerRecord());
        return \App\Filament\Support\PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id())->whereHas('application', fn (Builder $applicationQuery) => $applicationQuery->ownedBy(auth()->id())))->columns([
            TextColumn::make('id')->label('ID')->sortable(),
            TextColumn::make('source')->label('Источник')->formatStateUsing(fn($state)=>VkAccountToken::SOURCES[$state]??'Неизвестно'),
            TextColumn::make('application.name')->label('Приложение')->searchable()->color('primary')
                ->url(fn (VkAccountToken $record) => $record->application && Gate::allows('view',$record->application) ? \App\Filament\Resources\VkApplicationResource::getUrl('edit',['record'=>$record->application]) : null),
            TextColumn::make('auth_mode')->label('Авторизация')->formatStateUsing(fn($state)=>VkAccountToken::AUTH_MODES[$state]??'Неизвестно'),
            IconColumn::make('is_primary')->label('Для статистики')->boolean(),
            IconColumn::make('for_friends')->label('Для автоприёма')->state(fn(VkAccountToken $record)=>$record->for_friends && $record->account?->friend_token_policy==='selected')->boolean(),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn($state)=>VkAccount::TOKEN_LABELS[$state]??'Не проверен')->placeholder('Не проверен')->badge()->sortable(),
            TextColumn::make('expires_at')->label('Истекает')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('Не указан')->sortable(),
            TextColumn::make('checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->sortable(),
            IconColumn::make('auto_refresh')->label('Автообновление')->state(fn(VkAccountToken $record)=>$record->auth_mode==='vkid' && $record->auto_refresh && filled($record->getRawOriginal('refresh_token')) && filled($record->getRawOriginal('device_id')) && $record->expires_at!==null)->boolean(),
            TextColumn::make('refresh_error')->label('Ошибка обновления')->placeholder('—'),
            TextColumn::make('requested_scope')->label('Запрошенные права (scope)')->limit(55)->placeholder('Не сохранены')->tooltip(fn(VkAccountToken $record)=>$record->requested_scope)->toggleable(),
            TextColumn::make('permissions_mask')->label('Проверенные права')->formatStateUsing(fn($state)=>implode(', ',VkTokenPermissions::names((int)$state))?:'Нет известных прав')->placeholder('Не подтверждены')->limit(55)->tooltip(fn(VkAccountToken $record)=>$record->permissions_mask===null ? ($record->permissions_error ? 'Проверка недоступна: '.VkFriendRequests::reasonLabel($record->permissions_error) : 'Не проверены') : 'Маска '.$record->permissions_mask.': '.implode(', ',VkTokenPermissions::names($record->permissions_mask))),
            TextColumn::make('permissions_checked_at')->label('Права проверены')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->toggleable(),
            TextColumn::make('granted_scope')->label('Выданные права (scope)')->limit(55)->placeholder('ВК не сообщил')->tooltip(fn(VkAccountToken $record)=>$record->granted_scope)->toggleable(),
        ])->headerActions([
            Action::make('getToken')->label('Получить токен')->url(fn()=>route('vk.oauth.choose',['account'=>$this->account()->id], absolute:false))->icon('heroicon-o-key'),
            Action::make('manual')->label('Добавить токен вручную')->modalDescription('Один ручной токен на приложение. Полученные через OAuth и перенесённые токены хранятся отдельно.')->icon('heroicon-o-plus')->schema([
                Select::make('application')->label('Приложение Classic OAuth')->options(fn()=>VkApplication::query()->ownedBy(auth()->id())->where('mode','classic')->pluck('name','id'))->required(),
                TextInput::make('access_token')->label('Access Token')->password()->revealable()->required()->maxLength(16384),
            ])->action(fn(array $data)=>$this->addManual($data,false)),
            Action::make('moveLegacy')->label('Перенести старый токен')->visible(fn()=>filled($this->getOwnerRecord()->token))->schema([
                Select::make('application')->label('Приложение Classic OAuth')->options(fn()=>VkApplication::query()->ownedBy(auth()->id())->where('mode','classic')->pluck('name','id'))->required(),
            ])->action(fn(array $data)=>$this->addManual($data,true)),
        ])->recordActions([
            Action::make('check')->label('Проверить')->icon('heroicon-o-arrow-path')->action(function(VkAccountToken $record){$entry=$this->entry($record); app(VkMonitor::class)->checkEntry($entry); app(VkTokenPermissions::class)->check($entry->fresh());}),
            Action::make('permissions')->label('Проверить права')->icon('heroicon-o-shield-check')->action(function(VkAccountToken $record){
                $entry=$this->entry($record); app(VkTokenPermissions::class)->check($entry);
                $fresh=$entry->fresh(); Notification::make()->title($fresh?->permissions_mask===null?'ВК не подтвердил права токена':'Права проверены')->body($fresh?->permissions_mask===null?'Запрошенные или выданные VK ID права показаны отдельно.':implode(', ',VkTokenPermissions::names($fresh->permissions_mask)))->send();
            }),
            Action::make('showPermissions')->label('Список прав')->icon('heroicon-o-list-bullet')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')->modalContent(fn(VkAccountToken $record)=>view('filament.vk-accounts.permissions',['entry'=>$this->entry($record),'bits'=>VkTokenPermissions::BITS,'labels'=>VkTokenPermissions::LABELS])),
            Action::make('friends')->label('Для автоприёма')->icon('heroicon-o-user-plus')->requiresConfirmation()->modalDescription('Автоприём будет использовать только этот токен, без автоматической замены.')->action(function(VkAccountToken $record){
                DB::transaction(function()use($record){
                    $account=VkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($this->account()->id);
                    $entry=$this->entry($record); abort_unless(filled($entry->access_token),422);
                    $account->oauthTokens()->ownedBy(auth()->id())->update(['for_friends'=>null]);
                    $entry->forceFill(['for_friends'=>true])->save();
                    $account->forceFill(['friend_token_policy'=>'selected'])->save();
                    \Illuminate\Support\Facades\Cache::forget(VkFriendRequests::key($account->user_id,$account->id).':result');
                    \Illuminate\Support\Facades\Cache::forget(VkFriendRequests::key($account->user_id,$account->id).':used_token');
                });
                $this->redirect(\App\Filament\Resources\VkAccountResource::getUrl('edit',['record'=>$this->getOwnerRecord()]));
            }),
            Action::make('primary')->label('Для статистики')->icon('heroicon-o-star')->visible(fn(VkAccountToken $record)=>!$record->is_primary)->requiresConfirmation()->action(function(VkAccountToken $record){
                DB::transaction(function()use($record){
                    $account=VkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($this->account()->id);
                    $entry=$this->entry($record); abort_unless(filled($entry->access_token),422);
                    $account->oauthTokens()->ownedBy(auth()->id())->update(['is_primary'=>null]);
                    $entry->forceFill(['is_primary'=>true])->save();
                    $account->forceFill(['token_status'=>null,'token_checked_at'=>null,'check_token'=>false,'token_error'=>null,'stats_attempted_at'=>null])->save();
                    $entry->forceFill(['checked_at'=>null])->save();
                });
                $this->redirect(\App\Filament\Resources\VkAccountResource::getUrl('edit',['record'=>$this->getOwnerRecord()]));
            }),
            Action::make('autoRefresh')->label(fn(VkAccountToken $record)=>$record->auto_refresh?'Выключить автообновление':'Включить автообновление')->visible(fn(VkAccountToken $record)=>$record->auth_mode==='vkid')->action(function(VkAccountToken $record){$entry=$this->entry($record);$entry->update(['auto_refresh'=>!$entry->auto_refresh]);}),
            Action::make('reveal')->label('Показать токен')->icon('heroicon-o-eye')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')->modalContent(fn(VkAccountToken $record)=>view('filament.email-accounts.reveal-password',['password'=>$this->entry($record)->access_token??'Токен не задан'])),
            Action::make('remove')->label('Удалить из базы')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                ->modalHeading('Удалить токен из базы данных?')
                ->modalDescription('Токен и данные его обновления будут удалены локально. Отзыв на стороне ВКонтакте не выполняется и не требуется; токен может оставаться действительным в ВК.')
                ->action(function(VkAccountToken $record){
                    DB::transaction(function()use($record){
                        $account=VkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($this->account()->id);
                        $entry=$account->oauthTokens()->ownedBy(auth()->id())->whereHas('application',fn($q)=>$q->ownedBy(auth()->id()))->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('delete',$entry);
                        if($entry->is_primary)$account->forceFill(['token_status'=>null,'token_checked_at'=>null,'check_token'=>false,'token_error'=>null,'stats_attempted_at'=>null])->save();
                        if($entry->for_friends && $account->friend_token_policy==='selected') $account->forceFill(['friend_token_policy'=>'off'])->save();
                        $entry->delete();
                        \Illuminate\Support\Facades\Cache::forget(VkFriendRequests::key($account->user_id,$account->id).':result');
                        \Illuminate\Support\Facades\Cache::forget(VkFriendRequests::key($account->user_id,$account->id).':used_token');
                    });
                    Notification::make()->title('Токен удалён из базы')->success()->send();
                    $this->redirect(\App\Filament\Resources\VkAccountResource::getUrl('edit',['record'=>$this->getOwnerRecord()]));
                }),
        ]);
    }
    private function addManual(#[\SensitiveParameter] array $data,bool $legacy): void
    {
        try {
            $entry=app(VkManualTokens::class)->add($this->account(),(int)$data['application'],$data['access_token']??null,$legacy);
            app(VkMonitor::class)->checkEntry($entry);
            app(VkTokenPermissions::class)->check($entry->fresh());
            Notification::make()->title($legacy?'Старый токен перенесён':'Токен добавлен')->success()->send();
            $this->redirect(\App\Filament\Resources\VkAccountResource::getUrl('edit',['record'=>$this->getOwnerRecord()]));
        } catch (VkApiException $error) {
            Notification::make()->title('Токен не сохранён')->body($error->reason==='token_slot_occupied'?'В приложении уже есть другой токен этого источника. Удалите его только после проверки.':VkFriendRequests::reasonLabel($error->reason))->danger()->send();
        }
    }

}
