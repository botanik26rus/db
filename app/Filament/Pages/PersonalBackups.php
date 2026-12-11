<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class PersonalBackups extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-circle-stack';
    protected static string | UnitEnum | null $navigationGroup = 'Данные';
    protected static ?string $navigationLabel = 'Резервное копирование';
    protected static ?string $title = 'Резервное копирование';
    protected string $view = 'filament.pages.personal-backups';
}
