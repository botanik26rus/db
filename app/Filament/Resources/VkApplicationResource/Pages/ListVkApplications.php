<?php
namespace App\Filament\Resources\VkApplicationResource\Pages;
use App\Filament\Resources\VkApplicationResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Actions\CreateAction;
class ListVkApplications extends ListRecords
{
    protected static string $resource=VkApplicationResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Добавить приложение')]; }
}
