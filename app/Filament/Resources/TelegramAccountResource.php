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
            ->where(fn (Builder $query) => $query->whereNull('phone_number_id')->orWhereHas('phoneNumber',fn (Builder $query) => $query->ownedBy(auth()->id())))
            ->where(fn (Builder $query) => $query->whereNull('email_account_id')
                ->orWhereHas('emailAccount', fn (Builder $query) => $query->ownedBy(auth()->id())));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Аккаунт')->icon('heroicon-o-user-circle')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('name')->label('Имя / название')->required()->maxLength(255),
                Select::make('phone_number_id')->label('Номер телефона')->searchable()->rule('nullable')
                    ->options(fn () => PhoneNumber::query()->ownedBy(auth()->id())->whereNotNull('number')->where('type','!=','adapter')->orderBy('number')->pluck('number','id'))
                    ->rule(fn () => Rule::exists('phone_numbers','id')->where('user_id',auth()->id())->whereNotNull('number')->whereNot('type','adapter'))
                    ->rule(fn (?TelegramAccount $record) => Rule::unique('telegram_accounts','phone_number_id')->where('user_id',auth()->id())->ignore($record?->id))
                    ->helperText('Необязательно для учёта. Для авторизации API по номеру телефона нужна привязка.'),
                Select::make('email_account_id')->label('Электронная почта')->searchable()
                    ->options(fn () => EmailAccount::query()->ownedBy(auth()->id())->orderBy('login')->pluck('login','id'))
                    ->rule(fn () => Rule::exists('email_accounts','id')->where('user_id',auth()->id()))
                    ->helperText('Почта для восстановления или входа, если настроена.'),
                TextInput::make('username')->label('Имя пользователя (@username)')->maxLength(65)
                    ->regex('/^@?[A-Za-z0-9_]{1,64}$/D')->dehydrateStateUsing(fn ($state) => filled($state) ? ltrim($state,'@') : null),
                TextInput::make('telegram_id')->label('Telegram ID')->maxLength(18)->regex('/^[1-9][0-9]{0,17}$/D')
                    ->rule(fn (?TelegramAccount $record) => Rule::unique('telegram_accounts','telegram_id')->where('user_id',auth()->id())->ignore($record?->id)),
            ]),
            Section::make('Профиль Telegram')->visible(fn (?TelegramAccount $record)=>$record !== null)->columnSpanFull()->columns(2)->schema([
                \Filament\Infolists\Components\TextEntry::make('profile_name')->label('Имя в Telegram')->placeholder('—'),
                \Filament\Infolists\Components\TextEntry::make('is_premium')->label('Premium')->state(fn (?TelegramAccount $record)=>match($record?->is_premium){true=>'Да',false=>'Нет',null=>'Не проверен'})->badge(),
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

    public static function apiSettingsAction(): Actions\Action
    {
        return Actions\Action::make('telegramSettings')->label('Настроить API')->icon('heroicon-o-cog-6-tooth')
            ->url(fn()=>route('telegram.settings',absolute:false));
    }

    public static function sessionAction(): Actions\Action
    {
        return Actions\Action::make('telegramSession')->label('Авторизация / API')->icon('heroicon-o-key')
            ->authorize(fn (TelegramAccount $record)=>Gate::allows('update',$record))
            ->url(fn (TelegramAccount $record)=>route('telegram.session.show',['account'=>$record->id],absolute:false));
    }

    public static function importAction(string $operation, ?TelegramAccount $account=null): Actions\Action
    {
        [$name,$label,$icon] = match($operation) {
            'bots'=>['importTelegramBots','Загрузить ботов','heroicon-o-arrow-down-tray'],
            'tokens'=>['importTelegramTokens','Загрузить токены ботов','heroicon-o-key'],
            'check'=>['refreshTelegramAccount','Обновить аккаунт','heroicon-o-arrow-path'],
            'communities'=>['importTelegramCommunities','Загрузить каналы и группы','heroicon-o-arrow-down-tray'],
        };
        $action = Actions\Action::make($name)->label($label)->icon($icon);
        if ($operation==='tokens') $action->requiresConfirmation()->modalDescription('Запросит текущие токены у официального BotFather (до трёх ботов без токена за запуск). Перевыпуска и замены сохранённых токенов не будет. Не используйте BotFather вручную одновременно с импортом.');
        if ($operation==='check') $action->requiresConfirmation()->modalDescription('Обновит имя профиля, username, Telegram ID и Premium. Ваше локальное название не изменится.');
        $run = function (TelegramAccount $target) use ($operation) {
            $id = $target->id;
            abort_unless($id,404);
            $fresh = self::getEloquentQuery()->findOrFail($id);
            Gate::authorize('update',$fresh);
            $result = app(\App\Services\Telegram\AccountApi::class)->operate((int)auth()->id(),$fresh->id,$operation);
            $message = app(\App\Http\Controllers\TelegramSessionController::class)->message($result);
            $notice = \Filament\Notifications\Notification::make()->title($message);
            (in_array($result['status']??null,['imported','authorized'],true)||(($result['status']??null)==='tokens_imported'&&$result['saved']>0)?$notice->success():$notice->warning())->send();
            $target->refresh();
        };
        return $account ? $action->visible(fn()=>Gate::allows('update',$account))->action(fn()=>$run($account))
            : $action->authorize(fn(TelegramAccount $record)=>Gate::allows('update',$record))->action(function (TelegramAccount $record, $livewire) use ($run,$operation) {
                $run($record);
                if ($operation==='check' && $livewire instanceof Pages\EditTelegramAccount) $livewire->refreshFormData(['username','telegram_id','profile_name','is_premium']);
            });
    }

    public static function secretsAction(): Actions\Action
    {
        return OkSecrets::reveal(self::class,['cloud_password'=>'Облачный пароль','local_passcode'=>'Локальный PIN / код-пароль']);
    }

    public static function deleteAction(): Actions\DeleteAction
    {
        return Actions\DeleteAction::make()->authorize(fn (TelegramAccount $record) => Gate::allows('delete',$record) && !$record->bots()->exists() && !$record->mtprotoSession()->exists())
            ->modalDescription('Удаляется только локальная запись и её локальный список каналов и групп. Сначала завершите сессию и перенесите или удалите ботов.');
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Аккаунт')->searchable()->sortable(),
            TextColumn::make('username')->label('Username')->formatStateUsing(fn ($state) => '@'.$state)->placeholder('—')->searchable()
                ->url(fn (TelegramAccount $record) => preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)$record->username) ? 'https://t.me/'.$record->username : null)->openUrlInNewTab(),
            TextColumn::make('phoneNumber.number')->label('Номер')->searchable()->placeholder('—')->url(fn (TelegramAccount $record) => $record->phone_number_id ? PhoneNumberResource::getUrl('edit',['record'=>$record->phone_number_id]) : null),
            TextColumn::make('emailAccount.login')->label('Почта')->searchable()->placeholder('—')
                ->url(fn (TelegramAccount $record) => $record->email_account_id ? EmailAccountResource::getUrl('edit',['record'=>$record->email_account_id]) : null),
            TextColumn::make('telegram_id')->label('Telegram ID')->searchable()->placeholder('—')->toggleable(),
            TextColumn::make('is_premium')->label('Premium')->state(fn (TelegramAccount $record)=>match($record->is_premium){true=>'Да',false=>'Нет',null=>'Не проверен'})->badge()->color(fn (TelegramAccount $record)=>$record->is_premium ? 'success':'gray'),
            TextColumn::make('auth_state')->label('Авторизация')->state(fn (TelegramAccount $record)=>match(app(\App\Services\Telegram\AccountApi::class)->stage((int)auth()->id(),$record->id)) {
                'authorized'=>'Сессия сохранена','code_required'=>'Ожидает код','password_required'=>'Ожидает пароль','expired'=>'Код истёк','error'=>'Ошибка','none'=>'Не авторизован',default=>'Неизвестный статус',
            })->badge()->color('gray'),
            TextColumn::make('communities_count')->label('Каналы и группы')->counts(['communities'=>fn (Builder $query)=>$query->ownedBy(auth()->id())])->badge()->sortable(),
            TextColumn::make('bots_count')->label('Боты')->counts(['bots'=>fn (Builder $query) => $query->ownedBy(auth()->id())])->badge()->sortable(),
            TextColumn::make('notes')->label('Примечания')->limit(60)->toggleable(isToggledHiddenByDefault:true),
        ])->defaultSort('id','desc')->recordActions([self::sessionAction(),self::secretsAction(),self::importAction('check'),Actions\EditAction::make(),self::deleteAction()]);
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\TelegramBots::class, \App\Filament\RelationManagers\TelegramChannels::class, \App\Filament\RelationManagers\TelegramGroups::class]; }
    public static function getPages(): array
    {
        return ['index'=>Pages\ListTelegramAccounts::route('/'),'create'=>Pages\CreateTelegramAccount::route('/create'),'edit'=>Pages\EditTelegramAccount::route('/{record}/edit')];
    }
}
