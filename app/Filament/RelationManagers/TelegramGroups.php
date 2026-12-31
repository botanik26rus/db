<?php

namespace App\Filament\RelationManagers;

final class TelegramGroups extends TelegramCommunities
{
    protected static ?string $title = 'Группы';
    protected static string $kind = 'group';
}
