<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TelegramCommunityResource\Pages;
use App\Filament\Support\PanelTable;
use App\Models\TelegramCommunity;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TelegramCommunityResource extends Resource
{
    protected static ?string $model = TelegramCommunity::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';
    protected static string|UnitEnum|null $navigationGroup = 'Telegram';
    protected static ?string $navigationLabel = 'Каналы и группы';
    protected static ?string $modelLabel = 'сообщество Telegram';
    protected static ?string $pluralModelLabel = 'Каналы и группы Telegram';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder { return self::scopeQuery(parent::getEloquentQuery()); }
    public static function scopeQuery(Builder $query): Builder
    {
        return $query->ownedBy(auth()->id())->whereHas('account',fn (Builder $query) => TelegramAccountResource::scopeQuery($query));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Сообщество')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextEntry::make('title')->label('Название'),
                TextEntry::make('kind')->label('Тип')->formatStateUsing(fn ($state)=>TelegramCommunity::KINDS[$state]??$state),
                TextEntry::make('role')->label('Роль')->formatStateUsing(fn ($state)=>TelegramCommunity::ROLES[$state]??$state),
                TextEntry::make('username')->label('Username')->placeholder('—'),
                TextEntry::make('peer_id')->label('Telegram ID'),
                TextEntry::make('account.name')->label('Аккаунт'),
                TextEntry::make('synced_at')->label('Обновлено')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
                Textarea::make('notes')->label('Примечания')->maxLength(16000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table, bool $withinAccount = false): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('title')->label('Название')->searchable()->sortable(),
            ...($withinAccount ? [] : [TextColumn::make('kind')->label('Тип')->formatStateUsing(fn ($state)=>TelegramCommunity::KINDS[$state]??$state)->badge()]),
            TextColumn::make('username')->label('Username')->searchable()->placeholder('—')
                ->url(fn (TelegramCommunity $record)=>preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)$record->username)?'https://t.me/'.$record->username:null)->openUrlInNewTab(),
            TextColumn::make('role')->label('Роль')->formatStateUsing(fn ($state)=>TelegramCommunity::ROLES[$state]??$state)->badge(),
            ...($withinAccount ? [] : [TextColumn::make('account.name')->label('Аккаунт')->searchable()
                ->url(fn (TelegramCommunity $record)=>TelegramAccountResource::getUrl('edit',['record'=>$record->telegram_account_id]))]),
            TextColumn::make('peer_id')->label('Telegram ID')->searchable()->toggleable(),
            TextColumn::make('synced_at')->label('Обновлено')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
        ])->defaultSort('title')->filters([
            ...($withinAccount ? [] : [SelectFilter::make('kind')->label('Тип')->options(TelegramCommunity::KINDS)]),
            SelectFilter::make('role')->label('Роль')->options(TelegramCommunity::ROLES),
            ...($withinAccount ? [] : [SelectFilter::make('telegram_account_id')->label('Аккаунт')->options(fn()=>TelegramBotResource::accountOptions())->searchable()]),
        ])->recordActions([
            Actions\EditAction::make()->url(fn (TelegramCommunity $record)=>self::getUrl('edit',['record'=>$record])),
            Actions\DeleteAction::make()->modalDescription('Удаляется только локальная запись. При новом импорте она может появиться снова.'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index'=>Pages\ListTelegramCommunities::route('/'),'edit'=>Pages\EditTelegramCommunity::route('/{record}/edit')];
    }
}
