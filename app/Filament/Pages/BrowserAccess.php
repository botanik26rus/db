<?php

namespace App\Filament\Pages;

use App\Services\BrowserAccess\Accounts;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class BrowserAccess extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-key';
    protected static string | UnitEnum | null $navigationGroup = 'Данные';
    protected static ?string $navigationLabel = 'Менеджер паролей';
    protected static ?string $title = 'Менеджер паролей';
    protected string $view = 'filament.pages.browser-access';

    protected function getViewData(): array
    {
        $groups=[];
        foreach (Accounts::SOURCES as $key=>[, $label]) $groups[$key]=['label'=>$label,'rows'=>[]];
        foreach (app(Accounts::class)->rows(auth()->user()) as $row) $groups[$row['source']]['rows'][]=$row;
        return ['groups'=>$groups];
    }
}
