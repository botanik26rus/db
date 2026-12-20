<?php

namespace App\Filament\RelationManagers;

use App\Models\PhoneNumber;
use App\Filament\Resources\PhoneNumberResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedSimCards extends ReadOnlyLinks
{
    protected static string $relationship = 'simCards';
    protected static ?string $title = 'SIM-карты и номера';

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','person_id','number','type','description','operator']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('number')->label('Номер')->state(fn (PhoneNumber $record) => $record->number ?? 'Без номера')->searchable()->color('primary')->url(fn (PhoneNumber $record) => self::editUrl($record,PhoneNumberResource::class)),
            TextColumn::make('type')->label('Тип')->formatStateUsing(fn ($state) => PhoneNumber::TYPES[$state] ?? $state),
            TextColumn::make('description')->label('Описание')->placeholder('—')->searchable()->wrap(),
            TextColumn::make('operator')->label('Оператор')->placeholder('—'),
        ];
    }
}
