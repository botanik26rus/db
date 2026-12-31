<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TelegramBotResource\Pages;
use App\Filament\Support\{OkSecrets, PanelTable};
use App\Models\TelegramBot;
use App\Services\Telegram\BotApi;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{Select, Textarea, TextInput};
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use UnitEnum;

class TelegramBotResource extends Resource
{
    protected static ?string $model = TelegramBot::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-command-line';
    protected static string|UnitEnum|null $navigationGroup = 'Telegram';
    protected static ?string $navigationLabel = 'Telegram-боты';
    protected static ?string $modelLabel = 'Telegram-бот';
    protected static ?string $pluralModelLabel = 'Telegram-боты';
    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder { return self::scopeQuery(parent::getEloquentQuery()); }

    public static function scopeQuery(Builder $query): Builder
    {
        return $query->ownedBy(auth()->id())->whereHas('account', fn (Builder $query) => TelegramAccountResource::scopeQuery($query));
    }

    public static function accountOptions(): array
    {
        return TelegramAccountResource::getEloquentQuery()->with('phoneNumber')->orderBy('name')->get()
            ->mapWithKeys(fn ($account) => [$account->id => $account->name.($account->phoneNumber ? ' · '.$account->phoneNumber->number : '')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Бот')->icon('heroicon-o-command-line')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                Select::make('telegram_account_id')->label('Telegram-аккаунт')->required()->searchable()
                    ->options(fn () => self::accountOptions())
                    ->rule(fn () => Rule::exists('telegram_accounts','id')->where('user_id',auth()->id()))
                    ->default(fn () => TelegramAccountResource::getEloquentQuery()->find(request()->integer('account'))?->id),
                TextInput::make('label')->label('Метка / название для себя')->maxLength(255)->helperText('Необязательно: имя и username подтянутся из Telegram.'),
                OkSecrets::field('bot_token','API-токен BotFather','После создания или замены токена выполняется проверка.')
                    ->required(fn (string $operation) => $operation === 'create')
                    ->regex('/^[1-9][0-9]{0,19}:[A-Za-z0-9_-]{1,200}$/D'),
                Textarea::make('notes')->label('Примечания')->maxLength(16000)->columnSpanFull()->helperText('Не записывайте токен в примечания.'),
            ]),
            Section::make('Данные Telegram API')->icon('heroicon-o-information-circle')->columnSpanFull()->columns(['md'=>2,'xl'=>3])
                ->visible(fn (?TelegramBot $record) => $record !== null)->schema([
                    TextEntry::make('name')->label('Имя бота')->placeholder('—'),
                    TextEntry::make('username')->label('Username')->placeholder('—'),
                    TextEntry::make('bot_id')->label('Bot ID')->placeholder('—'),
                    TextEntry::make('api_status')->label('Статус')->state(fn (?TelegramBot $record) => $record?->statusLabel())->badge(),
                    TextEntry::make('checked_at')->label('Последняя проверка')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('—'),
                    TextEntry::make('short_description')->label('Краткое описание')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('description')->label('Описание')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    public static function secretsAction(): Actions\Action { return OkSecrets::reveal(self::class,['bot_token'=>'API-токен BotFather']); }

    public static function refreshAndNotify(TelegramBot $record): void
    {
        $fresh = self::getEloquentQuery()->findOrFail($record->id);
        Gate::authorize('update',$fresh);
        $status = app(BotApi::class)->refresh((int)auth()->id(),$fresh->id);
        $notice = Notification::make()->title($status === 'stale' ? 'Токен изменился; повторите проверку' : (TelegramBot::STATUSES[$status] ?? 'Не удалось проверить токен'));
        ($status === 'valid' ? $notice->success() : $notice->warning())->send();
        $record->refresh();
    }

    public static function refreshAction(): Actions\Action
    {
        return Actions\Action::make('refreshApi')->label('Обновить из API')->icon('heroicon-o-arrow-path')
            ->authorize(fn (TelegramBot $record) => Gate::allows('update',$record))
            ->action(fn (TelegramBot $record) => self::refreshAndNotify($record));
    }

    public static function importTokenAction(): Actions\Action
    {
        return Actions\Action::make('importBotToken')->label('Загрузить токен')->icon('heroicon-o-key')
            ->visible(fn (TelegramBot $record) => $record->getRawOriginal('bot_token') === null && filled($record->bot_id))
            ->authorize(fn (TelegramBot $record)=>Gate::allows('update',$record))
            ->requiresConfirmation()->modalDescription('Получить действующий токен из BotFather без перевыпуска.')
            ->action(function (TelegramBot $record) {
                $fresh = self::getEloquentQuery()->findOrFail($record->id);
                Gate::authorize('update',$fresh);
                if (!$fresh->bot_id) return;
                $result = app(\App\Services\Telegram\AccountApi::class)->operate((int)auth()->id(),$fresh->telegram_account_id,'tokens',(string)$fresh->bot_id);
                $message = app(\App\Http\Controllers\TelegramSessionController::class)->message($result);
                $notification = Notification::make()->title($message);
                (($result['saved']??0)>0?$notification->success():$notification->warning())->send();
                $record->refresh();
            });
    }

    public static function table(Table $table, bool $withinAccount = false): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Имя бота')->placeholder('Не получено')->searchable()->sortable(),
            TextColumn::make('username')->label('Username')->formatStateUsing(fn ($state) => '@'.$state)->placeholder('—')->searchable()
                ->url(fn (TelegramBot $record) => preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)$record->username) ? 'https://t.me/'.$record->username : null)->openUrlInNewTab(),
            TextColumn::make('label')->label('Метка')->placeholder('—')->searchable(),
            ...($withinAccount ? [] : [TextColumn::make('account.name')->label('Telegram-аккаунт')->searchable()
                ->url(fn (TelegramBot $record) => TelegramAccountResource::getUrl('edit',['record'=>$record->telegram_account_id]))]),
            TextColumn::make('bot_id')->label('Bot ID')->searchable()->placeholder('—'),
            TextColumn::make('api_status')->label('Статус')->state(fn (TelegramBot $record) => $record->statusLabel())->badge()
                ->color(fn (TelegramBot $record) => $record->api_status === 'valid' ? 'success' : ($record->api_status === null ? 'gray' : 'warning')),
            TextColumn::make('checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('—'),
        ])->defaultSort('id','desc')->filters([
            ...($withinAccount ? [] : [SelectFilter::make('telegram_account_id')->label('Telegram-аккаунт')->options(fn () => self::accountOptions())->searchable()]),
            SelectFilter::make('api_status')->label('Статус')->options(['unchecked'=>'Не проверен',...TelegramBot::STATUSES])
                ->query(fn (Builder $query,array $data) => match($data['value'] ?? null) {
                    'unchecked'=>$query->whereNull('api_status'), null,''=>$query, default=>$query->where('api_status',$data['value']),
                }),
            SelectFilter::make('checked_at')->label('Проверен')->options(['yes'=>'Да','no'=>'Нет'])
                ->query(fn (Builder $query,array $data) => match($data['value'] ?? null) {
                    'yes'=>$query->whereNotNull('checked_at'),'no'=>$query->whereNull('checked_at'),default=>$query,
                }),
        ])->recordActions([self::secretsAction(),self::importTokenAction(),self::refreshAction(),Actions\EditAction::make()->url(fn (TelegramBot $record) => self::getUrl('edit',['record'=>$record])),Actions\DeleteAction::make()->modalDescription('Удаляется лишь запись в проекте, бот в Telegram сохраняется.')]);
    }

    public static function getPages(): array
    {
        return ['index'=>Pages\ListTelegramBots::route('/'),'create'=>Pages\CreateTelegramBot::route('/create'),'edit'=>Pages\EditTelegramBot::route('/{record}/edit')];
    }
}
