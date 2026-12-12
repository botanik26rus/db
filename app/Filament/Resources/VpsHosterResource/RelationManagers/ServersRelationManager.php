<?php

namespace App\Filament\Resources\VpsHosterResource\RelationManagers;

use App\Filament\Resources\VpsServerResource;
use App\Models\VpsServer;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ServersRelationManager extends RelationManager
{
    protected static string $relationship = 'servers';
    protected static ?string $title = 'VPS-серверы';
    public function table(Table $table): Table
    {
        Gate::authorize('view',$this->getOwnerRecord());
        return \App\Filament\Support\PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id()))->columns([
            TextColumn::make('name')->label('Сервер')->searchable()->sortable(),
            TextColumn::make('ip_addresses')->label('IP-адреса')->limit(80),
        ])->recordActions([Action::make('openServer')->label('Открыть сервер')->icon('heroicon-o-pencil-square')->authorize(fn (VpsServer $record) => Gate::allows('update',$record))->url(fn (VpsServer $record) => VpsServerResource::getUrl('edit',['record'=>$record]))]);
    }
}
