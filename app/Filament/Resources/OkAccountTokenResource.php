<?php
namespace App\Filament\Resources;

use App\Models\{OkAccount, OkAccountToken, OkApplication};
use App\Filament\Resources\OkAccountTokenResource\Pages;
use App\Filament\Support\{PanelTable, OkSecrets};
use App\Services\Ok\{OkApi, OkOAuth, OkTokenException};
use Filament\Actions;
use Filament\Forms\Components\{Select,DateTimePicker};
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;
use BackedEnum;
use UnitEnum;

class OkAccountTokenResource extends Resource
{
    protected static ?string $model=OkAccountToken::class;
    protected static string|BackedEnum|null $navigationIcon='heroicon-o-lock-closed';
    protected static string|UnitEnum|null $navigationGroup='Социальные сети';
    protected static ?string $navigationLabel='Токены Одноклассников';
    protected static ?string $modelLabel='токен Одноклассников';
    protected static ?string $pluralModelLabel='Токены Одноклассников';
    protected static ?int $navigationSort=6;
    protected static bool $shouldRegisterNavigation = false;
    public static function getEloquentQuery(): Builder {
        return self::scopeQuery(parent::getEloquentQuery());
    }
    public static function scopeQuery(Builder $query): Builder {
        return $query->ownedBy(auth()->id())
            ->whereHas('account',fn(Builder $query)=>$query->ownedBy(auth()->id()))
            ->where(fn(Builder $query)=>$query->whereNull('ok_application_id')->orWhereHas('application',fn(Builder $query)=>$query->ownedBy(auth()->id())));
    }
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Токен OK REST API')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                Select::make('ok_account_id')->label('Аккаунт')->required()->searchable()
                    ->options(fn()=>OkAccount::query()->withTrashed()->ownedBy(auth()->id())->orderBy('okid')->get(['id','okid','username','deleted_at'])->mapWithKeys(fn($record)=>[$record->id=>$record->okid.' · '.$record->username.($record->trashed()?' (корзина)':'')]))
                    ->rule(fn()=>Rule::exists('ok_accounts','id')->where('user_id',auth()->id()))
                    ->default(fn()=>OkAccount::query()->ownedBy(auth()->id())->find(request()->integer('account'))?->id)
                    ->disabled(fn(?OkAccountToken $record)=>$record!==null),
                Select::make('ok_application_id')->label('Приложение')->searchable()->preload()
                    ->options(fn()=>OkApplication::query()->ownedBy(auth()->id())->orderBy('name')->pluck('name','id'))
                    ->rule(fn()=>Rule::exists('ok_applications','id')->where('user_id',auth()->id()))
                    ->default(fn()=>OkApplication::query()->ownedBy(auth()->id())->find(request()->integer('application'))?->id)
                    ->helperText('Для перенесённых токенов выберите исходное приложение; соответствие автоматически не угадывается.'),
                OkSecrets::field('access_token','Access token')->required(fn(string $operation)=>$operation==='create'),
                OkSecrets::field('session_secret_key','Session secret key','Если выдан вместе с токеном; иначе подпись рассчитывается с секретным ключом приложения.'),
                OkSecrets::field('refresh_token','Refresh token','Можно обменять явным действием с исходным приложением, если ОК поддерживает этот refresh token.'),
                DateTimePicker::make('expires_at')->label('Истекает (если известно)')->timezone(config('app.display_timezone')),
            ]),
        ]);
    }
    public static function secretsAction(): Actions\Action { return OkSecrets::reveal(self::class,['access_token'=>'Access token','refresh_token'=>'Refresh token','session_secret_key'=>'Session secret key']); }
    public static function checkAction(bool $profile=false): Actions\Action
    {
        return Actions\Action::make($profile?'refreshProfile':'checkToken')->label($profile?'Обновить профиль':'Проверить токен')->icon($profile?'heroicon-o-chart-bar':'heroicon-o-arrow-path')
            ->authorize(fn(OkAccountToken $record)=>Gate::allows('update',$record))
            ->visible(fn(OkAccountToken $record)=>!$record->account?->trashed())
            ->requiresConfirmation()->modalDescription('Читающий запрос OK API с сохранённым токеном; сначала сохраните изменения формы.')
            ->action(function(OkAccountToken $record) use ($profile) {
                Gate::authorize('update',$record);
                $result=app(OkApi::class)->check(auth()->id(),$record->id,$profile);
                self::notifyCheckResult($record->id,$result);
            });
    }
    public static function notifyCheckResult(int $id,string $result): void
    {
        $fresh=self::getEloquentQuery()->select(['id','status','check_error','ok_application_id'])->find($id);
        $title=match ($result) {
            'partial'=>'Токен валиден, данные профиля недоступны',
            'stale'=>'Запись изменилась; повторите проверку',
            default=>$fresh?->statusLabel() ?? (OkAccountToken::STATUSES[$result] ?? 'Проверка завершена'),
        };
        $notice=Notification::make()->title($title);
        if ($fresh?->check_error && $result !== 'stale') {
            $reason=OkAccountToken::CHECK_ERRORS[$fresh->check_error] ?? $fresh->check_error;
            if ($reason !== $title) $notice->body($reason);
        }
        ($result==='valid'?$notice->success():$notice->warning())->send();
    }

    public static function lifecycleAction(bool $refresh=false): Actions\Action
    {
        return Actions\Action::make($refresh?'refreshToken':'extendToken')
            ->label($refresh?'Обновить через refresh token':'Продлить сессию на 30 дней')
            ->icon($refresh?'heroicon-o-arrow-path-rounded-square':'heroicon-o-clock')
            ->visible(fn (OkAccountToken $record)=>filled($record->ok_application_id) && !$record->account?->trashed())
            ->authorize(fn (OkAccountToken $record)=>Gate::allows('update',$record))
            ->requiresConfirmation()
            ->modalDescription($refresh
                ? 'Обмен через классический OAuth исходного приложения. Перенесённый refresh token может быть несовместим. ОК может заменить его на новый; локальная запись изменится только после подтверждения OK ID.'
                : 'ОК должен подтвердить разрешение LONG_ACCESS_TOKEN. Продление выполняется вызовом auth.touchSession (лимит 10 вызовов в месяц на пользователя). Access token при этом не заменяется.')
            ->action(function (OkAccountToken $record) use ($refresh) {
                try {
                    $fresh=self::getEloquentQuery()->findOrFail($record->id);
                    Gate::authorize('update',$fresh);
                    $service=app(OkOAuth::class);
                    if ($refresh) $service->refresh((int)auth()->id(),$fresh->id);
                    else $service->extend((int)auth()->id(),$fresh->id);
                    Notification::make()->title($refresh?'Токен обновлён':'Сессия продлена на 30 дней')->success()->send();
                } catch (\Throwable $error) {
                    Notification::make()->title($refresh?'Не удалось обновить токен':'Не удалось продлить сессию')
                        ->body(OkTokenException::label($error instanceof OkTokenException ? $error->reason : 'response'))->warning()->send();
                }
            });
    }
    public static function primaryAction(): Actions\Action
    {
        return Actions\Action::make('makePrimary')->label('Выбрать основным')->icon('heroicon-o-star')
            ->visible(fn(OkAccountToken $record)=>!$record->is_primary && !$record->account?->trashed())
            ->authorize(fn(OkAccountToken $record)=>Gate::allows('update',$record))
            ->requiresConfirmation()->modalDescription('Это локальный выбор, а не подтверждение действительности токена. Проверять и обновлять профиль можно любым токеном.')
            ->action(function(OkAccountToken $record) {
                $selected=DB::transaction(function() use ($record) {
                    $account=OkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($record->ok_account_id);
                    $token=self::getEloquentQuery()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('update',$token);
                    abort_unless((string)$token->ok_account_id===(string)$account->id,409);
                    if (OkSecrets::presence($token,'access_token')!=='stored') return false;
                    $account->tokens()->ownedBy(auth()->id())->update(['is_primary'=>null]);
                    $token->forceFill(['is_primary'=>true])->save();
                    return true;
                });
                if (!$selected) {
                    Notification::make()->title('Не удалось выбрать основной токен')->body('Access token отсутствует или не расшифровывается.')->warning()->send();
                    return;
                }
                Notification::make()->title('Основной токен выбран')->success()->send();
            });
    }
    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('account.okid')->label('OK ID')->searchable()->url(fn(OkAccountToken $record)=>OkAccountResource::getUrl('edit',['record'=>$record->ok_account_id])),
            TextColumn::make('account.username')->label('Имя')->searchable(),
            TextColumn::make('application.name')->label('Приложение')->placeholder('Не выбрано')->url(fn(OkAccountToken $record)=>$record->ok_application_id?OkApplicationResource::getUrl('edit',['record'=>$record->ok_application_id]):null),
            TextColumn::make('source')->label('Источник')->formatStateUsing(fn($state)=>OkAccountToken::SOURCES[$state]??$state),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn(OkAccountToken $record)=>$record->statusLabel())->placeholder('Не проверен')->badge(),
            TextColumn::make('is_primary')->label('Основной')->state(fn(OkAccountToken $record)=>$record->is_primary?'Да':'—'),
            TextColumn::make('checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
            TextColumn::make('check_error')->label('Причина / ошибка')->formatStateUsing(fn($state)=>OkAccountToken::CHECK_ERRORS[$state]??$state)->placeholder('—')->toggleable(),
            TextColumn::make('expires_at')->label('Истекает')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
        ])->defaultSort('id','desc')->recordActions([self::secretsAction(),self::checkAction(),self::checkAction(true),self::lifecycleAction(true),self::lifecycleAction(),self::primaryAction(),Actions\EditAction::make(),Actions\DeleteAction::make()->modalDescription('Удаляется только локальная запись. Токен может оставаться действительным в ОК.')]);
    }
    public static function getPages(): array { return ['index'=>Pages\ListOkAccountTokens::route('/'),'create'=>Pages\CreateOkAccountToken::route('/create'),'edit'=>Pages\EditOkAccountToken::route('/{record}/edit')]; }
}
