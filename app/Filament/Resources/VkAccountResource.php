<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VkAccountResource\Pages;
use App\Models\VkAccount;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Actions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class VkAccountResource extends Resource
{
    protected static ?string $model = VkAccount::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Секция основных данных
                Section::make('Основная информация')
                    ->columnSpanFull()
                    ->schema([
                        Forms\Components\TextInput::make('vkid')
                            ->label('VK ID')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('username')
                            ->label('Имя пользователя')
                            ->maxLength(100),
                        Forms\Components\TextInput::make('login')
                            ->label('Логин / Телефон')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('pass')
                            ->label('Пароль')
                            ->password() // Скроет символы под точки
                            ->revealable() // Добавит иконку «глаза» для просмотра
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('token')
                            ->label('Токен доступа')
                            ->required()
                            ->maxLength(255),
                    ])->columns(2),

                // Секция статистики и статусов
                Section::make('Статистика и Статусы')
                    ->columnSpanFull()
                    ->schema([
                        Forms\Components\TextInput::make('followers')
                            ->label('Подписчики')
                            ->numeric()
                            ->default(0),
                        Forms\Components\TextInput::make('friends')
                            ->label('Друзья (строка/список)')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('mess')
                            ->label('Сообщения')
                            ->numeric()
                            ->default(0),
                        Forms\Components\TextInput::make('price')
                            ->label('Цена аккаунта')
                            ->maxLength(11),

                        // Красивые переключатели (Toggles)
                        Forms\Components\Toggle::make('check_token')
                            ->label('Токен валиден')
                            ->inline(false),
                        Forms\Components\Toggle::make('mobile')
                            ->label('Мобильный прокси / привязка')
                            ->inline(false),
                        Forms\Components\Toggle::make('eros_rew')
                            ->label('Eros Reward')
                            ->inline(false),
                    ])->columns(3),

                // Секция медиа и описания
                Section::make('Дополнительно')
                    ->columnSpanFull()
                    ->schema([
                        Forms\Components\Textarea::make('desc')
                            ->label('Описание / Заметки')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\FileUpload::make('image')
                            ->label('Аватар аккаунта')
                            ->image() // Разрешит загружать только картинки
                            ->disk(config('filament.default_filesystem_disk'))
                            ->visibility('public')
                            ->directory('vk-avatars'),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image')
                    ->disk(config('filament.default_filesystem_disk'))
                    ->visibility('public')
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
                Tables\Columns\IconColumn::make('check_token')
                    ->label('Токен')
                    ->boolean(),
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
                Tables\Filters\SelectFilter::make('check_token')
                    ->label('Статус токена')
                    ->options([
                        1 => 'Валидные',
                        0 => 'Невалидные',
                    ]),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(), // Обычное удаление (переместит в корзину)
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                    Actions\ForceDeleteBulkAction::make(), // Полное удаление из БД
                    Actions\RestoreBulkAction::make(), // Восстановление из корзины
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
