<?php

namespace App\Filament\RelationManagers;

use App\Models\PhoneNumber;
use App\Filament\Resources\PhoneNumberResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class LinkedProfiles extends ReadOnlyLinks
{
    protected static string $relationship = 'profiles';
    protected static ?string $title = 'Профили eSIM';

    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord,$pageClass) && $ownerRecord instanceof PhoneNumber && $ownerRecord->type === 'adapter';
    }

    protected function relatedQuery(Builder $query): Builder { return $query->select(['id','user_id','adapter_id','number','description','operator']); }

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('number')->label('Номер')->state(fn (PhoneNumber $record) => $record->number ?? 'Без номера')->searchable()->color('primary')->url(fn (PhoneNumber $record) => self::editUrl($record,PhoneNumberResource::class)),
            TextColumn::make('description')->label('Описание')->placeholder('—')->searchable()->wrap(),
            TextColumn::make('operator')->label('Оператор')->placeholder('—'),
        ];
    }
}
