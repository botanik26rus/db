<?php
namespace App\Filament\Resources\HestiaConnectionResource\Pages;

use App\Filament\Resources\HestiaConnectionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditHestiaConnection extends EditRecord
{
    protected static string $resource = HestiaConnectionResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['access_key'], $data['secret_key']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array { return HestiaConnectionResource::prepare($data, $this->record); }
    protected function afterSave(): void { $this->data['access_key'] = $this->data['secret_key'] = null; }
    protected function getHeaderActions(): array { return [HestiaConnectionResource::testAction(), DeleteAction::make()->label('Удалить')]; }
}
