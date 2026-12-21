<?php
namespace App\Filament\RelationManagers;
use App\Models\OkAccountToken;
use App\Filament\Resources\{OkAccountResource,OkAccountTokenResource};
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
final class LinkedOkApplicationTokens extends ReadOnlyLinks
{
    protected static string $relationship='tokens';
    protected static ?string $title='Токены и аккаунты';
    protected function relatedQuery(Builder $query): Builder {
        return $query->select(['id','user_id','ok_account_id','ok_application_id','source','status'])
            ->whereHas('account',fn(Builder $query)=>$query->ownedBy(auth()->id()))
            ->with(['account'=>fn(Builder $query)=>$query->ownedBy(auth()->id())->select(['id','user_id','okid','username','deleted_at'])]);
    }
    protected function relatedColumns(): array {
        return [
            TextColumn::make('id')->label('Токен №')->url(fn(OkAccountToken $record)=>self::editUrl($record,OkAccountTokenResource::class)),
            TextColumn::make('account.okid')->label('OK ID')->url(fn(OkAccountToken $record)=>self::editUrl($record->account,OkAccountResource::class)),
            TextColumn::make('account.username')->label('Имя'),
            TextColumn::make('source')->label('Источник')->formatStateUsing(fn($state)=>OkAccountToken::SOURCES[$state]??$state),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn($state)=>OkAccountToken::STATUSES[$state]??$state)->placeholder('Не проверен'),
        ];
    }
}
