<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VkAccountResource\Pages;
use App\Models\{VkAccount, PhoneNumber};
use App\Services\Vk\VkMonitor;
use App\Services\Vk\VkFriendRequests;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconPosition;
use Illuminate\Support\Facades\Gate;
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
                Forms\Components\TextInput::make('vkid')->label('VK ID')->required()->maxLength(255)->disabled(fn(?VkAccount $record)=>$record?->oauthTokens()->exists()??false)
                    ->rule(fn (?VkAccount $record) => Rule::unique('vk_accounts','vkid')->where('user_id',auth()->id())->ignore($record?->getKey())),
                Forms\Components\TextInput::make('username')->label('Имя / название')->maxLength(100),
                Forms\Components\TextInput::make('email')->label('Email')->email()->maxLength(255),
                Forms\Components\TextInput::make('login')->label('Логин / телефон ВК')->maxLength(255),
                Forms\Components\Select::make('phone_number_id')->label('Мой номер (локальная привязка)')
                    ->relationship('phoneNumber','number',fn (Builder $query) => $query->ownedBy(auth()->id())->whereNotNull('number')->where('type','!=','adapter')->orderBy('number'))
                    ->searchable()->preload()->live()->placeholder('Не привязан')
                    ->afterLabel([Actions\Action::make('openInventoryPhone')->label('Открыть номер')
                        ->url(function (\Filament\Schemas\Components\Utilities\Get $get): ?string {
                            $id = $get('phone_number_id');
                            $phone = (is_string($id) || is_int($id)) && ctype_digit((string)$id) ? PhoneNumber::query()->ownedBy(auth()->id())->find($id) : null;
                            return $phone && Gate::allows('view',$phone) ? PhoneNumberResource::getUrl('edit',['record'=>$phone]) : null;
                        })
                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => filled($get('phone_number_id')))])
                    ->rule(fn () => Rule::exists('phone_numbers','id')->where('user_id',auth()->id())->where(fn ($query) => $query->whereNotNull('number')->where('type','!=','adapter')))
                    ->helperText('Связь с номером из реестра. Не изменяет логин, телефон и статус подтверждения в ВКонтакте.'),
                Forms\Components\TextInput::make('pass')->label('Пароль')->password()->revealable()->maxLength(255),
                Forms\Components\Textarea::make('desc')->label('Заметка')->rows(2)->maxLength(255)->columnSpanFull(),
            ]),
            Section::make('Мониторинг ВКонтакте')->icon('heroicon-o-chart-bar')->columnSpanFull()->columns(['md'=>2,'xl'=>3,'2xl'=>4])
                ->visible(fn (?VkAccount $record) => $record !== null)->schema([
                    \Filament\Infolists\Components\TextEntry::make('token_status')->label('Токен')->state(fn (?VkAccount $record) => VkAccount::TOKEN_LABELS[$record?->token_status ?? ''] ?? 'Не проверен')->badge(),
                    \Filament\Infolists\Components\TextEntry::make('token_checked_at')->state(fn (?VkAccount $record) => $record?->token_checked_at)->label('Проверка токена')->dateTime('d.m.Y H:i:s')->timezone(config('app.display_timezone')),
                    \Filament\Infolists\Components\TextEntry::make('stats_checked_at')->state(fn (?VkAccount $record) => $record?->stats_checked_at)->label('Обновление профиля')->dateTime('d.m.Y H:i:s')->timezone(config('app.display_timezone')),
                    \Filament\Infolists\Components\TextEntry::make('friendsget')->state(fn (?VkAccount $record) => $record?->friendsget)->label('Друзья')->numeric(),
                    \Filament\Infolists\Components\TextEntry::make('followers')->state(fn (?VkAccount $record) => $record?->followers)->label('Подписчики')->numeric(),
                    \Filament\Infolists\Components\TextEntry::make('vk_last_seen_at')->state(fn (?VkAccount $record) => $record?->vk_last_seen_at)->label('Последний онлайн')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
                    \Filament\Infolists\Components\TextEntry::make('vk_online')->label('Онлайн при проверке')->state(fn (?VkAccount $record) => $record?->vk_online === null ? 'Нет данных' : ($record->vk_online ? 'Да' : 'Нет')),
                    \Filament\Infolists\Components\TextEntry::make('vk_screen_name')->state(fn (?VkAccount $record) => $record?->vk_screen_name)->label('Короткий адрес'),
                    \Filament\Infolists\Components\TextEntry::make('vk_profile_status')->state(fn (?VkAccount $record) => $record?->vk_profile_status)->label('Состояние профиля')->formatStateUsing(fn ($state) => ['active'=>'Активен','deleted'=>'Удалён','banned'=>'Заблокирован'][$state ?? ''] ?? $state),
                    \Filament\Infolists\Components\TextEntry::make('token_error')->state(fn (?VkAccount $record) => $record?->token_error)->label('Ошибка токена'),
                    \Filament\Infolists\Components\TextEntry::make('friend_requests_status')->label('Автоприём заявок')->state(fn (?VkAccount $record) => $record ? VkFriendRequests::statusLabel($record) : null)->badge(),
                    \Filament\Infolists\Components\TextEntry::make('stats_error')->state(fn (?VkAccount $record) => $record?->stats_error)->label('Ошибка статистики'),
                    \Filament\Infolists\Components\ImageEntry::make('vk_photo_url')->state(fn (?VkAccount $record) => $record?->vk_photo_url)->label('Фото из ВК')->circular()->imageSize(48),
                ]),
            Section::make('Автоматические задачи')->icon('heroicon-o-cog-6-tooth')->columnSpanFull()->columns(['md'=>2])->schema([
                Forms\Components\Toggle::make('stats_auto_enabled')->label('Автообновление статистики')->default(true)->helperText('Использует основной токен, выбранный в разделе «Токены».'),
                Forms\Components\Select::make('friend_token_policy')->label('Автоприём друзей')->options(['auto'=>'Автоматический выбор','selected'=>'Только выбранный токен','off'=>'Выключен'])->default('auto')->required()->helperText('Назначить конкретный токен можно в разделе «Токены». При ошибке выбранного токена замены не будет.'),
            ]),
            Section::make('Дополнительно')->icon('heroicon-o-adjustments-horizontal')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->collapsible()->schema([
                Forms\Components\TextInput::make('friends')->label('Друзья (старое поле)')->maxLength(255),
                Forms\Components\TextInput::make('mess')->label('Сообщения (вручную)')->numeric()->default(0),
                Forms\Components\TextInput::make('price')->label('Цена аккаунта')->maxLength(11),
                Forms\Components\Toggle::make('mobile')->label('Телефон привязан и подтверждён')->helperText('Снимется при явной ошибке номера в VK API. Установите вручную после проверки в ВК.'),
                Forms\Components\Toggle::make('eros_rew')->label('Eros Reward'),
                Forms\Components\FileUpload::make('private_image')->label('Свой аватар')->image()->disk('local')->visibility('private')
                    ->directory(fn (): string => 'vk-avatars/'.auth()->id())->preventFilePathTampering(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['phoneNumber'=>fn ($query) => $query->ownedBy(auth()->id())]))
            ->columns([
                Tables\Columns\ImageColumn::make('avatar')
                    ->state(fn (VkAccount $record): ?string => $record->private_image ?: ($record->vk_photo_url ?: $record->image))
                    ->disk(fn (VkAccount $record): string => $record->private_image ? 'local' : config('filament.default_filesystem_disk'))
                    ->visibility(fn (VkAccount $record): string => $record->private_image ? 'private' : 'public')
                    ->label('Аватар')
                    ->circular(), // Сделает аватарку круглой
                Tables\Columns\TextColumn::make('vkid')
                    ->label('VK ID')
                    ->url(fn (VkAccount $record): ?string => $record->profileUrl())
                    ->openUrlInNewTab()->color('primary')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('username')
                    ->label('Имя')
                    ->searchable(['username', 'vk_screen_name']),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('login')
                    ->label('Логин / телефон')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('phoneNumber.number')->label('Мой номер')->placeholder('—')
                    ->url(fn (VkAccount $record): ?string => $record->phoneNumber && Gate::allows('view',$record->phoneNumber) ? PhoneNumberResource::getUrl('edit',['record'=>$record->phoneNumber]) : null)
                    ->color('primary')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('token_status')
                    ->label('Статус токена')
                    ->default('unchecked')
                    ->badge()
                    ->formatStateUsing(fn ($state) => VkAccount::TOKEN_LABELS[$state] ?? 'Не проверен')
                    ->color(fn ($state) => match ($state) {
                        'valid' => 'success',
                        'invalid', 'mismatch' => 'danger',
                        'error' => 'warning',
                        default => 'gray',
                    })
                    ->sortable()
                    ->icon(fn (VkAccount $record): ?string => $record->trashed() ? null : 'heroicon-o-arrow-path')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(fn (VkAccount $record): ?string => $record->trashed() ? null : 'Обновить статус токена')
                    ->disabledClick(fn (VkAccount $record): bool => $record->trashed())
                    ->action(
                        Actions\Action::make('checkToken')
                            ->label('Обновить статус токена')
                            ->authorize(fn (VkAccount $record): bool => ! $record->trashed() && Gate::allows('update', $record))
                            ->action(function (VkAccount $record): void {
                                Gate::authorize('update', $record);
                                $account = VkAccount::query()->ownedBy(auth()->id())->findOrFail($record->getKey());
                                app(VkMonitor::class)->check($account);
                                $record->refresh();
                                $status = $record->token_status;
                                $notification = Notification::make()->title(VkAccount::TOKEN_LABELS[$status] ?? 'Не проверен');
                                match ($status) {
                                    'valid' => $notification->success(),
                                    'invalid', 'mismatch' => $notification->danger(),
                                    default => $notification->warning(),
                                };
                                $notification->send();
                            }),
                    ),
                Tables\Columns\IconColumn::make('friend_requests_status')->label('Автоприём заявок')
                    ->state(fn (VkAccount $record): string => VkFriendRequests::status($record))
                    ->icon(fn (string $state): string => VkFriendRequests::statusIcon($state))
                    ->color(fn (string $state): string => VkFriendRequests::statusColor($state))
                    ->tooltip(fn (VkAccount $record): string => VkFriendRequests::statusLabel($record))
                    ->alignment('center')->toggleable(),
                Tables\Columns\TextColumn::make('friendsget')->label('Друзья')->sortable(),
                Tables\Columns\TextColumn::make('vk_last_seen_at')->label('Последний онлайн')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->sortable(),
                Tables\Columns\TextColumn::make('token_checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('mobile')
                    ->label('Телефон подтверждён в VK')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('followers')
                    ->label('Подписчики')
                    ->sortable(),
                Tables\Columns\TextColumn::make('mess')
                    ->label('Сообщения')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Добавлен')
                    ->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->searchPlaceholder('VK ID, имя, email, логин / телефон')
            ->filters([
                Tables\Filters\TrashedFilter::make(),
                Tables\Filters\SelectFilter::make('phone_number_id')->label('Мой номер')
                    ->relationship('phoneNumber','number',fn (Builder $query) => $query->ownedBy(auth()->id())->whereNotNull('number'))->searchable(), // Автоматический фильтр для просмотра удаленных аккаунтов
                Tables\Filters\SelectFilter::make('token_status')
                    ->label('Статус токена')
                    ->options(['unchecked' => 'Не проверен'] + VkAccount::TOKEN_LABELS)
                    ->query(function (Builder $query, array $data): Builder {
                        $status = $data['value'] ?? null;

                        return match (true) {
                            $status === 'unchecked' => $query->whereNull('token_status'),
                            is_string($status) && array_key_exists($status, VkAccount::TOKEN_LABELS) => $query->where('token_status', $status),
                            default => $query,
                        };
                    }),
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
            \App\Filament\Resources\VkAccountResource\RelationManagers\TokensRelationManager::class,
            \App\Filament\Resources\VkAccountResource\RelationManagers\GroupsRelationManager::class,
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
