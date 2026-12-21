<?php

namespace App\Filament\Resources\WebsiteResource\Pages;

use App\Filament\Resources\WebsiteResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Tabs\Tab;

class EditWebsite extends EditRecord
{
    protected static string $resource = WebsiteResource::class;
    public function hasCombinedRelationManagerTabsWithContent(): bool { return true; }
    public function getContentTabComponent(): Tab
    {
        return parent::getContentTabComponent()
            ->label('Основное')
            ->icon('heroicon-o-globe-alt');
    }
    protected function getHeaderActions(): array { return [DeleteAction::make()->label('Удалить')->modalDescription('Сайт, его пользователи и базы данных будут удалены из учёта.')]; }
}
