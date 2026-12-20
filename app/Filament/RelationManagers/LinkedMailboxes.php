<?php

namespace App\Filament\RelationManagers;

use App\Models\EmailAccount;
use App\Filament\Resources\EmailAccountResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedMailboxes extends ReadOnlyLinks
{
    protected static string $relationship = 'accounts';
    protected static ?string $title = 'Почтовые ящики';

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','email_domain_id','login']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('login')->label('E-mail')->searchable()->sortable()->color('primary')->url(fn (EmailAccount $record) => self::editUrl($record,EmailAccountResource::class)),
        ];
    }
}
