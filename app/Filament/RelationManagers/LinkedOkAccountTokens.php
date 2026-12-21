<?php
namespace App\Filament\RelationManagers;
use App\Models\OkAccountToken;
use App\Filament\Resources\OkAccountTokenResource;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
final class LinkedOkAccountTokens extends ReadOnlyLinks
{
    protected static string $relationship='tokens';
    protected static ?string $title='Токены';
    protected function relatedQuery(Builder $query): Builder {
        return $query->select(['id','user_id','ok_account_id','ok_application_id','source','status','is_primary'])
            ->with(['application'=>fn(Builder $query)=>$query->ownedBy(auth()->id())->select(['id','user_id','name'])]);
    }
    protected function relatedColumns(): array {
        return [
            TextColumn::make('id')->label('Токен №')->url(fn(OkAccountToken $record)=>self::editUrl($record,OkAccountTokenResource::class)),
            TextColumn::make('application.name')->label('Приложение')->placeholder('Не выбрано'),
            TextColumn::make('source')->label('Источник')->formatStateUsing(fn($state)=>OkAccountToken::SOURCES[$state]??$state),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn($state)=>OkAccountToken::STATUSES[$state]??$state)->placeholder('Не проверен'),
            TextColumn::make('is_primary')->label('Основной')->state(fn(OkAccountToken $record)=>$record->is_primary?'Да':'—'),
        ];
    }
}
