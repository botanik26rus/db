<?php

namespace App\Filament\RelationManagers;

use App\Models\WebsiteAccount;
use App\Filament\Resources\WebsiteResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedWebsiteAccounts extends ReadOnlyLinks
{
    protected static string $relationship = 'websiteAccounts';
    protected static ?string $title = 'Учётные записи сайтов';
    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','email_account_id','website_id','login','role','login_url'])->with(['website'=>fn ($query) => $query->ownedBy(auth()->id())->select(['id','user_id','name'])])->whereHas('website',fn (Builder $query) => $query->ownedBy(auth()->id())); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('website.name')->label('Сайт')->placeholder('—')->searchable()->color('primary')->url(fn (WebsiteAccount $record) => self::editUrl($record->website,WebsiteResource::class)),
            TextColumn::make('login')->label('Логин')->searchable()->sortable(),
            TextColumn::make('role')->label('Роль')->placeholder('—'),
            TextColumn::make('login_url')->label('Адрес входа')->limit(65)->placeholder('—'),
        ];
    }
}
