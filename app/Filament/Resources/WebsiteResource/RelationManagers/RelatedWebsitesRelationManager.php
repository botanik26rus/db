<?php

namespace App\Filament\Resources\WebsiteResource\RelationManagers;

use App\Filament\RelationManagers\ReadOnlyLinks;
use App\Filament\Resources\WebsiteResource;
use App\Models\Website;
use Filament\Tables\Columns\TextColumn;

class RelatedWebsitesRelationManager extends ReadOnlyLinks
{
    protected static string $relationship = 'websites';
    protected static ?string $title = 'Сайты';

    protected function relatedColumns(): array
    {
        return [
            TextColumn::make('name')->label('Сайт')->searchable()->sortable()->color('primary')
                ->url(fn (Website $record) => self::editUrl($record,WebsiteResource::class)),
            TextColumn::make('url')->label('Адрес')->searchable()->limit(65),
            TextColumn::make('status')->label('Статус')->formatStateUsing(fn ($state) => Website::STATUSES[$state] ?? $state),
        ];
    }
}
