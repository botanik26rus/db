<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\{TelegramAccountResource, TelegramBotResource};
use App\Models\TelegramBot;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\Gate;

final class TelegramBots extends RelationManager
{
    protected static string $relationship = 'bots';
    protected static ?string $title = 'Боты';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->check() && Gate::allows('view',$ownerRecord) && parent::canViewForRecord($ownerRecord,$pageClass);
    }

    public function table(Table $table): Table
    {
        $owner = TelegramAccountResource::getEloquentQuery()->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('view',$owner);
        return TelegramBotResource::table($table, withinAccount:true)
            ->heading(static::$title.' — '.$owner->name)
            ->modifyQueryUsing(fn (Builder $query) => TelegramBotResource::scopeQuery($query)->where('telegram_account_id',$owner->id))
            ->headerActions([
                TelegramAccountResource::importAction('bots',$owner),
                TelegramAccountResource::importAction('tokens',$owner),
                Action::make('addBot')->label('Добавить бота')->icon('heroicon-o-plus')
                    ->visible(fn () => Gate::allows('update',$owner) && Gate::allows('create',TelegramBot::class))
                    ->url(fn () => TelegramBotResource::getUrl('create',['account'=>$owner->id])),
            ])->toolbarActions([]);
    }
}
