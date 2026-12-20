<?php

namespace App\Filament\RelationManagers;

use App\Models\RegistrarAccount;
use App\Filament\Resources\RegistrarAccountResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedRegistrarAccounts extends ReadOnlyLinks
{
    protected static string $relationship = 'accounts';
    protected static ?string $title = 'Учётные записи регистраторов';

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','domain_registrar_id','label']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('label')->label('Подключение')->searchable()->sortable()->color('primary')->url(fn (RegistrarAccount $record) => self::editUrl($record,RegistrarAccountResource::class)),
        ];
    }
}
