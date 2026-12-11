<?php

namespace App\Filament\Resources\VkAccountResource\Pages;

use App\Filament\Resources\VkAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditVkAccount extends EditRecord
{
    protected static string $resource = VkAccountResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Hidden in general model serialization, deliberately shown only in the owner's edit form.
        $data['pass'] = $this->record->pass;
        $data['token'] = $this->record->token;
        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }
}
