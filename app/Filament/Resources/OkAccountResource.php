<?php
namespace App\Filament\Resources;

use App\Models\OkAccount;
use App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Support\{PanelTable, OkSecrets};
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder, SoftDeletingScope};
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\Rule;
use BackedEnum;
use UnitEnum;

class OkAccountResource extends Resource
{
    protected static ?string $model=OkAccount::class;
    protected static string|BackedEnum|null $navigationIcon='heroicon-o-user-group';
    protected static string|UnitEnum|null $navigationGroup='Социальные сети';
    protected static ?string $navigationLabel='Аккаунты Одноклассников';
    protected static ?string $modelLabel='аккаунт Одноклассников';
    protected static ?string $pluralModelLabel='Аккаунты Одноклассников';
    protected static ?int $navigationSort=4;
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class])->ownedBy(auth()->id()); }
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Аккаунт')->icon('heroicon-o-user')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('okid')->label('OK ID')->maxLength(255)
                    ->required(fn(?OkAccount $record)=>!$record || trim((string)$record->okid)!=='')
                    ->rule(fn(?OkAccount $record, Get $get)=>$record && (string)$get('okid')===(string)$record->okid
                        ? 'nullable' : Rule::unique('ok_accounts','okid')->where('user_id',auth()->id())->ignore($record?->id))
                    ->disabled(fn(?OkAccount $record)=>$record && trim((string)$record->okid)!=='' && $record->tokens()->exists())
                    ->helperText(fn(?OkAccount $record)=>$record && trim((string)$record->okid)==='' ? 'Исходный OK ID отсутствует. Можно заполнить его, не удаляя перенесённые токены.' : null),
                TextInput::make('username')->label('Имя')->maxLength(100),
                TextInput::make('login')->label('Логин')->maxLength(255),
                OkSecrets::field('pass','Пароль'),
                OkSecrets::field('code','Старый код'),
                TextInput::make('desc')->label('Описание')->maxLength(255),
                TextInput::make('time')->label('Время / дата (исходное значение)')->maxLength(100),
                TextInput::make('price')->label('Цена')->maxLength(11),
                TextInput::make('eros_rew')->label('eros_rew (исходное поле)')->integer()->required()->default(0),
            ]),
            Section::make('Статистика')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('friends')->label('Друзья')->maxLength(255),
                TextInput::make('followers')->label('Подписчики')->integer()->required()->default(0),
                TextInput::make('image')->label('Ссылка / исходный путь аватара')->maxLength(2048),
            ]),
        ]);
    }
    public static function secretsAction(): Actions\Action { return OkSecrets::reveal(self::class,['pass'=>'Пароль','code'=>'Старый код']); }
    public static function primaryCheckAction(bool $profile=false): Actions\Action {
        return Actions\Action::make($profile?'refreshProfile':'checkToken')->label($profile?'Обновить профиль':'Проверить основной токен')
            ->icon($profile?'heroicon-o-chart-bar':'heroicon-o-arrow-path')->requiresConfirmation()
            ->visible(fn(OkAccount $record)=>!$record->trashed())
            ->authorize(fn(OkAccount $record)=>\Illuminate\Support\Facades\Gate::allows('update',$record))
            ->action(function(OkAccount $record) use ($profile) {
                \Illuminate\Support\Facades\Gate::authorize('update',$record);
                $account=self::getEloquentQuery()->findOrFail($record->id);
                $token=$account->tokens()->ownedBy(auth()->id())->where('is_primary',true)->first();
                if (!$token) { \Filament\Notifications\Notification::make()->title('Выберите основной токен на вкладке «Токены» карточки аккаунта')->warning()->send(); return; }
                $result=app(\App\Services\Ok\OkApi::class)->check(auth()->id(),$token->id,$profile);
                $notice=\Filament\Notifications\Notification::make()->title(\App\Models\OkAccountToken::STATUSES[$result]??($result==='partial'?'Токен валиден, профиль недоступен':'Запись изменилась'));
                ($result==='valid'?$notice->success():$notice->warning())->send();
            });
    }
    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('legacy_id')->label('ID в старой таблице')->toggleable(isToggledHiddenByDefault:true)->sortable(),
            TextColumn::make('okid')->label('OK ID')->placeholder('Не указан')->searchable()->sortable()->color('primary')->url(fn(OkAccount $record)=>$record->profileUrl())->openUrlInNewTab(),
            TextColumn::make('username')->label('Имя')->searchable()->sortable(),
            TextColumn::make('login')->label('Логин')->searchable(),
            TextColumn::make('friends')->label('Друзья')->sortable(),
            TextColumn::make('followers')->label('Подписчики')->sortable(),
            TextColumn::make('has_phone')->label('Телефон в ОК')->formatStateUsing(fn($state)=>$state?'Да':'Нет')->placeholder('Не проверен'),
            TextColumn::make('tokens_count')->label('Токены')->counts(['tokens'=>fn(Builder $query)=>$query->ownedBy(auth()->id())]),
            TextColumn::make('price')->label('Цена')->toggleable(),
            TextColumn::make('desc')->label('Описание')->limit(50)->toggleable(),
        ])->defaultSort('id','desc')->filters([TrashedFilter::make()])->recordActions([
            self::secretsAction(), self::primaryCheckAction(), self::primaryCheckAction(true), Actions\EditAction::make(),Actions\DeleteAction::make(),Actions\RestoreAction::make(),Actions\ForceDeleteAction::make(),
        ]);
    }
    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedOkAccountTokens::class]; }
    public static function getPages(): array { return ['index'=>Pages\ListOkAccounts::route('/'),'create'=>Pages\CreateOkAccount::route('/create'),'edit'=>Pages\EditOkAccount::route('/{record}/edit')]; }
}
