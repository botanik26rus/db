<?php

namespace App\Filament\RelationManagers;

use App\Models\VkAccountToken;
use App\Filament\Resources\VkAccountResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedVkTokens extends ReadOnlyLinks
{
    protected static string $relationship = 'tokens';
    protected static ?string $title = 'Токены и аккаунты ВКонтакте';
    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','vk_account_id','vk_application_id','source','status','expires_at'])->whereHas('account',fn (Builder $query) => $query->ownedBy(auth()->id())->withTrashed())->with(['account'=>fn ($query) => $query->ownedBy(auth()->id())->withTrashed()->select(['id','user_id','vkid','username','deleted_at'])]); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('account.vkid')->label('VK ID')->searchable()->color('primary')->url(fn (VkAccountToken $record) => self::editUrl($record->account,VkAccountResource::class)),
            TextColumn::make('account.username')->label('Имя')->placeholder('—'),
            TextColumn::make('account.deleted_at')->label('Аккаунт')->state(fn (VkAccountToken $record) => $record->account?->trashed() ? 'В корзине' : 'Активен')->badge(),
            TextColumn::make('source')->label('Источник')->formatStateUsing(fn ($state) => VkAccountToken::SOURCES[$state] ?? $state),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn ($state) => \App\Models\VkAccount::TOKEN_LABELS[$state] ?? 'Не проверен')->placeholder('Не проверен'),
            TextColumn::make('expires_at')->label('Истекает')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('—'),
        ];
    }
}
