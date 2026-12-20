<?php

namespace App\Filament\RelationManagers;

use App\Models\VpsHoster;
use App\Filament\Resources\VpsHosterResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedHostingAccounts extends ReadOnlyLinks
{
    protected static string $relationship = 'vpsHosters';
    protected static ?string $title = 'Хостеры';

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','email_account_id','name','website','login']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('name')->label('Хостер')->searchable()->sortable()->color('primary')->url(fn (VpsHoster $record) => self::editUrl($record,VpsHosterResource::class)),
            TextColumn::make('website')->label('Сайт')->placeholder('—')->limit(65),
            TextColumn::make('login')->label('Логин')->placeholder('—'),
        ];
    }
}
