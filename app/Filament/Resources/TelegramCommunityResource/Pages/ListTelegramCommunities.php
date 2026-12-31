<?php

namespace App\Filament\Resources\TelegramCommunityResource\Pages;

use App\Filament\Resources\TelegramCommunityResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTelegramCommunities extends ListRecords
{
    protected static string $resource = TelegramCommunityResource::class;

    public function getTabs(): array
    {
        return [
            'all'=>Tab::make('Все'),
            'channels'=>Tab::make('Каналы')->modifyQueryUsing(fn (Builder $query)=>$query->where('kind','channel')),
            'groups'=>Tab::make('Группы')->modifyQueryUsing(fn (Builder $query)=>$query->where('kind','group')),
        ];
    }
}
