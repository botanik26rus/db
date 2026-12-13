<?php
namespace App\Filament\Resources\VkAccountResource\RelationManagers;

use App\Models\{VkAccount,VkAccountToken};
use App\Services\Vk\VkMonitor;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\{TextColumn,IconColumn};
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB,Gate};

class TokensRelationManager extends RelationManager
{
    protected static string $relationship='oauthTokens';
    protected static ?string $title='Токены приложений';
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
            TextColumn::make('application.name')->label('Приложение')->searchable(),
            TextColumn::make('auth_mode')->label('Авторизация')->formatStateUsing(fn($state)=>VkAccountToken::AUTH_MODES[$state]??'Неизвестно'),
            IconColumn::make('is_primary')->label('Основной')->boolean(),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn($state)=>VkAccount::TOKEN_LABELS[$state]??'Не проверен')->placeholder('Не проверен')->badge()->sortable(),
            TextColumn::make('expires_at')->label('Истекает')->dateTime('d.m.Y H:i')->placeholder('Не указан')->sortable(),
            TextColumn::make('checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->sortable(),
            IconColumn::make('auto_refresh')->label('Автообновление')->state(fn(VkAccountToken $record)=>$record->auth_mode==='vkid' && $record->auto_refresh && filled($record->getRawOriginal('refresh_token')) && filled($record->getRawOriginal('device_id')) && $record->expires_at!==null)->boolean(),
            TextColumn::make('refresh_error')->label('Ошибка обновления')->placeholder('—'),
            TextColumn::make('requested_scope')->label('Запрошенные права (scope)')->limit(55)->placeholder('Не сохранены')->tooltip(fn(VkAccountToken $record)=>$record->requested_scope)->toggleable(),
            TextColumn::make('granted_scope')->label('Выданные права (scope)')->limit(55)->placeholder('ВК не сообщил')->tooltip(fn(VkAccountToken $record)=>$record->granted_scope)->toggleable(),
        ])->headerActions([
            Action::make('getToken')->label('Получить токен')->url(fn()=>route('vk.oauth.choose',['account'=>$this->account()->id], absolute:false))->icon('heroicon-o-key'),
        ])->recordActions([
            Action::make('check')->label('Проверить')->icon('heroicon-o-arrow-path')->action(fn(VkAccountToken $record)=>app(VkMonitor::class)->checkEntry($this->entry($record))),
            Action::make('primary')->label('Основной')->icon('heroicon-o-star')->visible(fn(VkAccountToken $record)=>!$record->is_primary)->requiresConfirmation()->action(function(VkAccountToken $record){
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
            Action::make('remove')->label('Удалить')->color('danger')->requiresConfirmation()->action(function(VkAccountToken $record){
                DB::transaction(function()use($record){$account=VkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($this->account()->id);$entry=$this->entry($record);Gate::authorize('delete',$entry);if($entry->is_primary)$account->forceFill(['token_status'=>null,'token_checked_at'=>null,'check_token'=>false,'token_error'=>null,'stats_attempted_at'=>null])->save();$entry->delete();});
                $this->redirect(\App\Filament\Resources\VkAccountResource::getUrl('edit',['record'=>$this->getOwnerRecord()]));
            }),
        ]);
    }
}
