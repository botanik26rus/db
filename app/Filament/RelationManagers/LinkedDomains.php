<?php

namespace App\Filament\RelationManagers;

use App\Models\Domain;
use App\Filament\Resources\DomainResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedDomains extends ReadOnlyLinks
{
    protected static string $relationship = 'domains';
    protected static ?string $title = 'Домены';

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','domain_registrar_id','registrar_account_id','name','expires_on']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('name')->label('Домен')->searchable()->sortable()->color('primary')->url(fn (Domain $record) => self::editUrl($record,DomainResource::class)),
            TextColumn::make('expires_on')->label('Истекает')->date('d.m.Y')->placeholder('—'),
        ];
    }
}
