<?php

namespace App\Filament\Resources\EmailAccountResource\Pages;

use App\Filament\Resources\EmailAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEmailAccount extends EditRecord
{
    protected static string $resource = EmailAccountResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['password']);
        $data['login'] = explode('@', (string)$data['login'], 2)[0];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['password'] ?? '') === '') {
            unset($data['password']);
        }

        return EmailAccountResource::composeAddress($data, $this->getRecord());
    }

    protected function afterSave(): void
    {
        $this->data['password'] = null;
    }

    protected function getHeaderActions(): array
    {
        return [EmailAccountResource::revealPasswordAction(), DeleteAction::make()->label('Удалить')];
    }
}
