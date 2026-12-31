<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TelegramAccountResource\Pages;
use App\Filament\Support\{OkSecrets, PanelTable};
use App\Models\{EmailAccount, PhoneNumber, TelegramAccount};
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{Select, Textarea, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use UnitEnum;

class TelegramAccountResource extends Resource
{
    protected static ?string $model = TelegramAccount::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';
    protected static string|UnitEnum|null $navigationGroup = 'Telegram';
    protected static ?string $navigationLabel = 'Telegram-аккаунты';
    protected static ?string $modelLabel = 'Telegram-аккаунт';
    protected static ?string $pluralModelLabel = 'Telegram-аккаунты';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder { return self::scopeQuery(parent::getEloquentQuery()); }

    public static function scopeQuery(Builder $query): Builder
    {
        return $query->ownedBy(auth()->id())
            ->whereHas('phoneNumber', fn (Builder $query) => $query->ownedBy(auth()->id()))
            ->where(fn (Builder $query) => $query->whereNull('email_account_id')
                ->orWhereHas('emailAccount', fn (Builder $query) => $query->ownedBy(auth()->id())));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Аккаунт')->icon('heroicon-o-user-circle')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('name')->label('Имя / название')->required()->maxLength(255),
                Select::make('phone_number_id')->label('Номер телефона')->required()->searchable()
                    ->options(fn () => PhoneNumber::query()->ownedBy(auth()->id())->whereNotNull('number')->where('type','!=','adapter')->orderBy('number')->pluck('number','id'))
                    ->rule(fn () => Rule::exists('phone_numbers','id')->where('user_id',auth()->id())->whereNotNull('number')->whereNot('type','adapter'))
                    ->rule(fn (?TelegramAccount $record) => Rule::unique('telegram_accounts','phone_number_id')->where('user_id',auth()->id())->ignore($record?->id))
                    ->helperText('Выберите существующий номер из раздела SIM-карт и номеров.'),
                Select::make('email_account_id')->label('Электронная почта')->searchable()
                    ->options(fn () => EmailAccount::query()->ownedBy(auth()->id())->orderBy('login')->pluck('login','id'))
                    ->rule(fn () => Rule::exists('email_accounts','id')->where('user_id',auth()->id()))
                    ->helperText('Почта для восстановления или входа, если настроена.'),
                TextInput::make('username')->label('Имя пользователя (@username)')->maxLength(65)
                    ->regex('/^@?[A-Za-z0-9_]{1,64}$/D')->dehydrateStateUsing(fn ($state) => filled($state) ? ltrim($state,'@') : null),
                TextInput::make('telegram_id')->label('Telegram ID')->maxLength(18)->regex('/^[1-9][0-9]{0,17}$/D')
                    ->rule(fn (?TelegramAccount $record) => Rule::unique('telegram_accounts','telegram_id')->where('user_id',auth()->id())->ignore($record?->id)),
            ]),
            Section::make('Безопасность')->icon('heroicon-o-lock-closed')->columnSpanFull()->columns(['md'=>2])->schema([
                OkSecrets::field('cloud_password','Облачный пароль','Пароль двухэтапной проверки Telegram.'),
                OkSecrets::field('local_passcode','Локальный PIN / код-пароль','Код блокировки приложения на устройстве, не одноразовый код входа.'),
            ]),
            Section::make('Примечания')->columnSpanFull()->schema([
                Textarea::make('notes')->label('Примечания')->maxLength(16000)->columnSpanFull()
                    ->helperText('Не записывайте пароли и токены в примечания.'),
            ]),
        ]);
    }

    public static function secretsAction(): Actions\Action
    {
        return OkSecrets::reveal(self::class,['cloud_password'=>'Облачный пароль','local_passcode'=>'Локальный PIN / код-пароль']);
    }

    public static function deleteAction(): Actions\DeleteAction
    {
        return Actions\DeleteAction::make()->authorize(fn (TelegramAccount $record) => Gate::allows('delete',$record) && !$record->bots()->exists())
            ->modalDescription('Удаляется только локальная запись. Сначала перенесите или удалите связанные записи ботов.');
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Аккаунт')->searchable()->sortable(),
            TextColumn::make('username')->label('Username')->formatStateUsing(fn ($state) => '@'.$state)->placeholder('—')->searchable()
                ->url(fn (TelegramAccount $record) => preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)$record->username) ? 'https://t.me/'.$record->username : null)->openUrlInNewTab(),
            TextColumn::make('phoneNumber.number')->label('Номер')->searchable()->url(fn (TelegramAccount $record) => PhoneNumberResource::getUrl('edit',['record'=>$record->phone_number_id])),
            TextColumn::make('emailAccount.login')->label('Почта')->searchable()->placeholder('—')
                ->url(fn (TelegramAccount $record) => $record->email_account_id ? EmailAccountResource::getUrl('edit',['record'=>$record->email_account_id]) : null),
            TextColumn::make('telegram_id')->label('Telegram ID')->searchable()->placeholder('—')->toggleable(),
            TextColumn::make('bots_count')->label('Боты')->counts(['bots'=>fn (Builder $query) => $query->ownedBy(auth()->id())])->badge()->sortable(),
            TextColumn::make('notes')->label('Примечания')->limit(60)->toggleable(isToggledHiddenByDefault:true),
        ])->defaultSort('id','desc')->recordActions([self::secretsAction(),Actions\EditAction::make(),self::deleteAction()]);
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\TelegramBots::class]; }
    public static function getPages(): array
    {
        return ['index'=>Pages\ListTelegramAccounts::route('/'),'create'=>Pages\CreateTelegramAccount::route('/create'),'edit'=>Pages\EditTelegramAccount::route('/{record}/edit')];
    }
}
