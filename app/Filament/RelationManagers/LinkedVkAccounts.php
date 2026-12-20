<?php

namespace App\Filament\RelationManagers;

use App\Models\VkAccount;
use App\Filament\Resources\VkAccountResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedVkAccounts extends ReadOnlyLinks
{
    protected static string $relationship = 'vkAccounts';
    protected static ?string $title = 'Аккаунты ВКонтакте';
    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord,$pageClass) && $ownerRecord instanceof \App\Models\PhoneNumber && $ownerRecord->number !== null;
    }
    protected function relatedQuery(Builder $query): Builder { return $query->withTrashed()->select(['id','user_id','phone_number_id','vkid','username','login','deleted_at']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('vkid')->label('VK ID')->searchable()->sortable()->color('primary')->url(fn (VkAccount $record) => $record->profileUrl())->openUrlInNewTab(),
            TextColumn::make('username')->label('Аккаунт')->state(fn (VkAccount $record) => $record->username ?: 'Открыть карточку')->searchable()->color('primary')->url(fn (VkAccount $record) => self::editUrl($record,VkAccountResource::class)),
            TextColumn::make('deleted_at')->label('Состояние')->state(fn (VkAccount $record) => $record->trashed() ? 'В корзине' : 'Активен')->badge(),
            TextColumn::make('login')->label('Логин / телефон ВК')->placeholder('—'),
        ];
    }
}
