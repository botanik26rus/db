<?php

namespace App\Filament\Resources\VpsHosterResource\Pages;

use App\Filament\Resources\VpsHosterResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditVpsHoster extends EditRecord
{
    protected static string $resource = VpsHosterResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['password']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array { if (($data['password'] ?? '') === '') unset($data['password']); return $data; }
    protected function afterSave(): void { $this->data['password'] = null; }
    protected function getHeaderActions(): array { return [VpsHosterResource::revealPasswordAction(), DeleteAction::make()->label('Удалить')]; }
}
