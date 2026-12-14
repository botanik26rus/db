<?php
namespace App\Filament\Pages;
use Filament\Pages\Page;
// Compatibility tombstone: old URLs and navigation are disabled. Remove this file after upgrade.
class BrowserAccess extends Page
{
    protected static bool $shouldRegisterNavigation = false;
    protected string $view = 'filament.pages.browser-access';
    public static function canAccess(): bool { return false; }
}
