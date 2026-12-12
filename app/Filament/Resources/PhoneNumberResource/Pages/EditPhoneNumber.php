<?php

namespace App\Filament\Resources\PhoneNumberResource\Pages;

use App\Filament\Resources\PhoneNumberResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPhoneNumber extends EditRecord
{
    protected static string $resource = PhoneNumberResource::class;
    protected function mutateFormDataBeforeFill(array $data): array { unset($data['password']); return $data; }
    protected function mutateFormDataBeforeSave(array $data): array { if (($data['password'] ?? '') === '') unset($data['password']); return $data; }
    protected function afterSave(): void { $this->data['password'] = null; }
    protected function getHeaderActions(): array { return [PhoneNumberResource::revealPasswordAction(), DeleteAction::make()->label('Удалить')->modalDescription('SIM-карта удалится. Если это адаптер, его eSIM-профили сохранятся без привязки к нему.')]; }
}
