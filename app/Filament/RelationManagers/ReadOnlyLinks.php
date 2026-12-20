<?php

namespace App\Filament\RelationManagers;

use App\Filament\Support\PanelTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\Gate;

abstract class ReadOnlyLinks extends RelationManager
{
    abstract protected function relatedColumns(): array;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->check() && Gate::allows('view',$ownerRecord) && parent::canViewForRecord($ownerRecord,$pageClass);
    }

    protected function relatedQuery(Builder $query): Builder { return $query; }

    protected static function editUrl(?Model $record, string $resource): ?string
    {
        if (!$record || Gate::denies('view',$record) || Gate::denies('update',$record)) return null;
        return $resource::getUrl('edit',['record'=>$record]);
    }

    public function table(Table $table): Table
    {
        Gate::authorize('view',$this->getOwnerRecord());
        return PanelTable::apply($table)
            ->modifyQueryUsing(fn (Builder $query) => $this->relatedQuery($query->ownedBy(auth()->id())))
            ->columns($this->relatedColumns())->defaultSort('id')
            ->emptyStateHeading('Нет связанных записей')
            ->headerActions([])->recordActions([])->toolbarActions([]);
    }
}
