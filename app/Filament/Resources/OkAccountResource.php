<?php
namespace App\Filament\Resources;

use App\Models\{OkAccount, OkAccountToken};
use App\Filament\Resources\OkAccountResource\Pages;
use App\Filament\Support\{PanelTable, OkSecrets};
use Filament\Actions;
use Filament\Forms\Components\{Select, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder, SoftDeletingScope};
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\Support\Facades\Gate;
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
            ]),
            Section::make('Дополнительно')->icon('heroicon-o-adjustments-horizontal')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->collapsible()->collapsed()->schema([
                TextInput::make('time')->label('Время / дата (исходное значение)')->maxLength(100),
                TextInput::make('price')->label('Цена')->maxLength(11),
                TextInput::make('eros_rew')->label('eros_rew (исходное поле)')->integer()->required()->default(0),
            ]),
            Section::make('Статистика')->icon('heroicon-o-chart-bar')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('friends')->label('Друзья')->maxLength(255),
                TextInput::make('followers')->label('Подписчики')->integer()->required()->default(0),
                \Filament\Infolists\Components\TextEntry::make('profile_checked_at')->label('Профиль обновлён')->state(fn (?OkAccount $record) => $record?->profile_checked_at)->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('Не обновлялся'),
                TextInput::make('image')->label('Ссылка / исходный путь аватара')->maxLength(2048),
            ]),
        ]);
    }
    public static function secretsAction(): Actions\Action { return OkSecrets::reveal(self::class,['pass'=>'Пароль','code'=>'Старый код']); }
    /** Only this account's accessible token records, with no secrets in option labels. */
    private static function tokenOptions(OkAccount $record): array
    {
        $account=OkAccount::query()->ownedBy(auth()->id())->findOrFail($record->id);
        Gate::authorize('update',$account);
        return OkAccountTokenResource::getEloquentQuery()->where('ok_account_id',$account->id)
            ->with(['application'=>fn($query)=>$query->ownedBy(auth()->id())->select(['id','user_id','name'])])
            ->orderBy('id')->get(['id','ok_application_id','source','status','check_error','is_primary'])
            ->mapWithKeys(fn(OkAccountToken $token)=>[$token->id=>sprintf(
                '#%s · %s · %s%s', $token->id, $token->application?->name ?? 'Без приложения',
                $token->statusLabel(), $token->is_primary ? ' · Основной' : ''
            )])->all();
    }

    public static function tokenCheckAction(bool $profile=false): Actions\Action {
        return Actions\Action::make($profile?'refreshProfile':'checkToken')->label($profile?'Обновить профиль':'Проверить токен')
            ->icon($profile?'heroicon-o-chart-bar':'heroicon-o-arrow-path')
            ->visible(fn(OkAccount $record)=>!$record->trashed())
            ->authorize(fn(OkAccount $record)=>Gate::allows('update',$record))
            ->modalDescription('Выберите любой сохранённый токен аккаунта. Основной токен не требуется. Запрос только для чтения; сначала сохраните изменения формы.')
            ->modalSubmitActionLabel($profile?'Обновить профиль':'Проверить')
            ->schema([
                Select::make('token_id')->label('Токен')->searchable()->required()
                    ->options(fn(OkAccount $record)=>self::tokenOptions($record))
                    ->default(function(OkAccount $record) {
                        $tokens=self::tokenOptions($record);
                        return count($tokens)===1 ? array_key_first($tokens) : null;
                    })
                    ->rule(fn(OkAccount $record)=>Rule::exists('ok_account_tokens','id')->where('user_id',auth()->id())->where('ok_account_id',$record->id))
                    ->helperText('Если токенов несколько, выберите нужный. Если их нет, добавьте на вкладке «Токены».'),
            ])
            ->action(function(OkAccount $record,array $data) use ($profile) {
                $account=OkAccount::query()->ownedBy(auth()->id())->findOrFail($record->id);
                Gate::authorize('update',$account);
                $token=OkAccountTokenResource::getEloquentQuery()->where('ok_account_id',$account->id)->find($data['token_id']??null);
                if (!$token) throw ValidationException::withMessages(['token_id'=>'Выберите токен этого аккаунта.']);
                Gate::authorize('update',$token);
                $result=app(\App\Services\Ok\OkApi::class)->check(auth()->id(),$token->id,$profile);
                OkAccountTokenResource::notifyCheckResult($token->id,$result);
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
            TextColumn::make('has_phone')->label('Телефон в ОК')->formatStateUsing(fn($state)=>$state?'Да':'Нет')->placeholder('Не проверен')->badge()->color(fn($state)=>$state?'success':'gray'),
            TextColumn::make('tokens_count')->label('Токены')->counts(['tokens'=>fn(Builder $query)=>$query->ownedBy(auth()->id())]),
            TextColumn::make('price')->label('Цена')->toggleable(isToggledHiddenByDefault:true),
            TextColumn::make('desc')->label('Описание')->limit(50)->toggleable(isToggledHiddenByDefault:true),
        ])->defaultSort('id','desc')->filters([TrashedFilter::make()])->recordActions([
            self::secretsAction(), self::tokenCheckAction(), self::tokenCheckAction(true), Actions\EditAction::make(),Actions\DeleteAction::make(),Actions\RestoreAction::make(),Actions\ForceDeleteAction::make(),
        ]);
    }
    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedOkAccountTokens::class]; }
    public static function getPages(): array { return ['index'=>Pages\ListOkAccounts::route('/'),'create'=>Pages\CreateOkAccount::route('/create'),'edit'=>Pages\EditOkAccount::route('/{record}/edit')]; }
}
