<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\{TelegramAccountResource,TelegramCommunityResource};
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder,Model};
use Illuminate\Support\Facades\Gate;

abstract class TelegramCommunities extends RelationManager
{
    protected static string $relationship = 'communities';
    protected static string $kind;

    public static function canViewForRecord(Model $ownerRecord,string $pageClass): bool
    {
        return auth()->check() && Gate::allows('view',$ownerRecord) && parent::canViewForRecord($ownerRecord,$pageClass);
    }

    public function table(Table $table): Table
    {
        $owner = TelegramAccountResource::getEloquentQuery()->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('view',$owner);
        return TelegramCommunityResource::table($table, withinAccount:true)
            ->heading(static::$title.' — '.$owner->name)
            ->modifyQueryUsing(fn (Builder $query)=>TelegramCommunityResource::scopeQuery($query)->where('telegram_account_id',$owner->id)->where('kind',static::$kind))
            ->headerActions([TelegramAccountResource::importAction('communities',$owner)])
            ->toolbarActions([]);
    }
}
