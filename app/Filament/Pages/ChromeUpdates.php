<?php

namespace App\Filament\Pages;

use App\Services\Browser\ChromeExtension;
use App\Services\Browser\ChromeRelease;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class ChromeUpdates extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-down-tray';
    protected static string | UnitEnum | null $navigationGroup = 'Интеграции';
    protected static ?string $navigationLabel = 'Расширение Chrome';
    protected static ?string $title = 'Расширение Chrome';
    protected string $view = 'filament.pages.chrome-updates';

    protected function getHeaderActions(): array
    {
        return [Action::make('publish')->label('Опубликовать версию')->icon('heroicon-o-arrow-up-tray')
            ->visible(fn () => auth()->user()?->isSuperAdmin() === true)->requiresConfirmation()
            ->action(function () {
                abort_unless(auth()->user()?->isSuperAdmin() === true, 403);
                try {
                    app(ChromeRelease::class)->publish(app(ChromeExtension::class), (string) config('app.url'));
                    Notification::make()->title('Версия опубликована')->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Не удалось опубликовать')->body($e->getMessage())->danger()->send();
                }
            })];
    }
}
