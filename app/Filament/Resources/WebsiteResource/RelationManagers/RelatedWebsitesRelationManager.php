<?php

namespace App\Filament\Resources\WebsiteResource\RelationManagers;

use App\Filament\Resources\WebsiteResource;
use App\Models\Website;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class RelatedWebsitesRelationManager extends RelationManager
{
    protected static string $relationship = 'websites';
    protected static ?string $title = 'Сайты';
    public function table(Table $table): Table
    {
        Gate::authorize('view', $this->getOwnerRecord());
        return \App\Filament\Support\PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id()))->columns([
            TextColumn::make('name')->label('Сайт')->searchable()->sortable(),
            TextColumn::make('url')->label('Адрес')->searchable()->limit(65),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn ($state) => Website::STATUSES[$state] ?? $state),
        ])->recordActions([Action::make('openWebsite')->label('Открыть сайт')->icon('heroicon-o-pencil-square')->authorize(fn (Website $record) => Gate::allows('update',$record))->url(fn (Website $record) => WebsiteResource::getUrl('edit',['record'=>$record]))]);
    }
}
