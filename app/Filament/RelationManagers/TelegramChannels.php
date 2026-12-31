<?php

namespace App\Filament\RelationManagers;

final class TelegramChannels extends TelegramCommunities
{
    protected static ?string $title = 'Каналы';
    protected static string $kind = 'channel';
}
