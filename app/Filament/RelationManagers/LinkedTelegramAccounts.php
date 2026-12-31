<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\TelegramAccountResource;
use App\Models\TelegramAccount;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedTelegramAccounts extends ReadOnlyLinks
{
    protected static string $relationship = 'telegramAccounts';
    protected static ?string $title = 'Telegram-аккаунты';

    protected function relatedQuery(Builder $query): Builder
    {
        return TelegramAccountResource::scopeQuery($query)
            ->select(['id','user_id','phone_number_id','email_account_id','name','username','telegram_id']);
    }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('name')->label('Аккаунт')->searchable()->color('primary')
                ->url(fn (TelegramAccount $record) => self::editUrl($record,TelegramAccountResource::class)),
            TextColumn::make('username')->label('Username')->searchable()->placeholder('—'),
            TextColumn::make('telegram_id')->label('Telegram ID')->placeholder('—'),
        ];
    }
}
