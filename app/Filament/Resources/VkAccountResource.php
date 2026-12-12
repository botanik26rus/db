<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VkAccountResource\Pages;
use App\Models\VkAccount;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Actions;
use BackedEnum;
use UnitEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rule;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class VkAccountResource extends Resource
{
    protected static ?string $model = VkAccount::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-user-group';
    protected static string | UnitEnum | null $navigationGroup = 'Социальные сети';
    protected static ?string $navigationLabel = 'Аккаунты ВКонтакте';
    protected static ?string $modelLabel = 'аккаунт ВКонтакте';
    protected static ?string $pluralModelLabel = 'Аккаунты ВКонтакте';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Профиль')->icon('heroicon-o-identification')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                Forms\Components\TextInput::make('vkid')->label('VK ID')->required()->maxLength(255)
                    ->rule(fn (?VkAccount $record) => Rule::unique('vk_accounts','vkid')->where('user_id',auth()->id())->ignore($record?->getKey())),
                Forms\Components\TextInput::make('username')->label('Имя / название')->maxLength(100),
                Forms\Components\TextInput::make('email')->label('Email')->email()->maxLength(255),
                Forms\Components\TextInput::make('login')->label('Логин / телефон')->maxLength(255),
                Forms\Components\TextInput::make('pass')->label('Пароль')->password()->revealable()->maxLength(255),
                Forms\Components\TextInput::make('token')->label('Токен доступа')->password()->revealable()->required()->maxLength(255),
                Forms\Components\Textarea::make('desc')->label('Заметка')->rows(2)->maxLength(255)->columnSpanFull(),
            ]),
            Section::make('Мониторинг ВКонтакте')->icon('heroicon-o-chart-bar')->columnSpanFull()->columns(['md'=>2,'xl'=>3])
                ->visible(fn (?VkAccount $record) => $record !== null)->schema([
                    \Filament\Infolists\Components\TextEntry::make('token_status')->label('Токен')->state(fn (?VkAccount $record) => VkAccount::TOKEN_LABELS[$record?->token_status ?? ''] ?? 'Не проверен')->badge(),
                    \Filament\Infolists\Components\TextEntry::make('token_checked_at')->state(fn (?VkAccount $record) => $record?->token_checked_at)->label('Проверка токена')->dateTime('d.m.Y H:i:s'),
                    \Filament\Infolists\Components\TextEntry::make('stats_checked_at')->state(fn (?VkAccount $record) => $record?->stats_checked_at)->label('Обновление профиля')->dateTime('d.m.Y H:i:s'),
                    \Filament\Infolists\Components\TextEntry::make('friendsget')->state(fn (?VkAccount $record) => $record?->friendsget)->label('Друзья')->numeric(),
                    \Filament\Infolists\Components\TextEntry::make('followers')->state(fn (?VkAccount $record) => $record?->followers)->label('Подписчики')->numeric(),
                    \Filament\Infolists\Components\TextEntry::make('vk_last_seen_at')->state(fn (?VkAccount $record) => $record?->vk_last_seen_at)->label('Последний онлайн')->dateTime('d.m.Y H:i'),
                    \Filament\Infolists\Components\TextEntry::make('vk_online')->label('Онлайн при проверке')->state(fn (?VkAccount $record) => $record?->vk_online === null ? 'Нет данных' : ($record->vk_online ? 'Да' : 'Нет')),
                    \Filament\Infolists\Components\TextEntry::make('vk_screen_name')->state(fn (?VkAccount $record) => $record?->vk_screen_name)->label('Короткий адрес'),
                    \Filament\Infolists\Components\TextEntry::make('vk_profile_status')->state(fn (?VkAccount $record) => $record?->vk_profile_status)->label('Состояние профиля')->formatStateUsing(fn ($state) => ['active'=>'Активен','deleted'=>'Удалён','banned'=>'Заблокирован'][$state ?? ''] ?? $state),
                    \Filament\Infolists\Components\TextEntry::make('token_error')->state(fn (?VkAccount $record) => $record?->token_error)->label('Ошибка токена'),
                    \Filament\Infolists\Components\TextEntry::make('stats_error')->state(fn (?VkAccount $record) => $record?->stats_error)->label('Ошибка статистики'),
                    \Filament\Infolists\Components\ImageEntry::make('vk_photo_url')->state(fn (?VkAccount $record) => $record?->vk_photo_url)->label('Фото из ВК')->circular()->imageSize(64),
                ]),
            Section::make('Дополнительно')->icon('heroicon-o-adjustments-horizontal')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->collapsible()->schema([
                Forms\Components\TextInput::make('friends')->label('Друзья (старое поле)')->maxLength(255),
                Forms\Components\TextInput::make('mess')->label('Сообщения (вручную)')->numeric()->default(0),
                Forms\Components\TextInput::make('price')->label('Цена аккаунта')->maxLength(11),
                Forms\Components\Toggle::make('mobile')->label('Мобильный прокси / привязка'),
                Forms\Components\Toggle::make('eros_rew')->label('Eros Reward'),
                Forms\Components\FileUpload::make('private_image')->label('Свой аватар')->image()->disk('local')->visibility('private')
                    ->directory(fn (): string => 'vk-avatars/'.auth()->id())->preventFilePathTampering(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)
            ->columns([
                Tables\Columns\ImageColumn::make('avatar')
                    ->state(fn (VkAccount $record): ?string => $record->private_image ?: ($record->vk_photo_url ?: $record->image))
                    ->disk(fn (VkAccount $record): string => $record->private_image ? 'local' : config('filament.default_filesystem_disk'))
                    ->visibility(fn (VkAccount $record): string => $record->private_image ? 'private' : 'public')
                    ->label('Аватар')
                    ->circular(), // Сделает аватарку круглой
                Tables\Columns\TextColumn::make('vkid')
                    ->label('VK ID')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('username')
                    ->label('Имя')
                    ->searchable(),
                Tables\Columns\TextColumn::make('login')
                    ->label('Логин')
                    ->toggleable(isToggledHiddenByDefault: true), // По умолчанию скрыта, но можно включить в интерфейсе

                // Отображение статусов в виде иконок-галочек
                Tables\Columns\TextColumn::make('token_status')->label('Токен')->badge()->formatStateUsing(fn ($state) => VkAccount::TOKEN_LABELS[$state ?? ''] ?? 'Не проверен')->placeholder('Не проверен')->color(fn ($state) => match($state) { 'valid'=>'success','invalid','mismatch'=>'danger','error'=>'warning',default=>'gray'}),
                Tables\Columns\TextColumn::make('friendsget')->label('Друзья')->sortable(),
                Tables\Columns\TextColumn::make('vk_last_seen_at')->label('Последний онлайн')->dateTime('d.m.Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('token_checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('mobile')
                    ->label('Мобильный')
                    ->boolean(),

                Tables\Columns\TextColumn::make('followers')
                    ->label('Подписчики')
                    ->sortable(),
                Tables\Columns\TextColumn::make('mess')
                    ->label('Сообщения')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Добавлен')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(), // Автоматический фильтр для просмотра удаленных аккаунтов
                Tables\Filters\SelectFilter::make('token_status')
                    ->label('Статус токена')
                    ->options(VkAccount::TOKEN_LABELS),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(), // Обычное удаление (переместит в корзину)
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                    Actions\ForceDeleteBulkAction::make()->authorizeIndividualRecords('forceDelete'), // Полное удаление из БД
                    Actions\RestoreBulkAction::make()->authorizeIndividualRecords('restore'), // Восстановление из корзины
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVkAccounts::route('/'),
            'create' => Pages\CreateVkAccount::route('/create'),
            'edit' => Pages\EditVkAccount::route('/{record}/edit'),
        ];
    }
}
