<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Components\Attributes\Exposed;

abstract class CreateInventoryRecord extends CreateRecord
{
    // Request-local only: does not survive validation errors or subsequent requests.
    protected bool $closeAfterCreate = false;

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label('Создать')->icon('heroicon-o-check'),
            Action::make('createAndClose')->label('Создать и закрыть')
                ->icon('heroicon-o-check-circle')->color('gray')->action('createAndClose'),
            $this->getCreateAnotherFormAction()->label('Создать и ещё создать')->icon('heroicon-o-plus'),
            $this->getCancelFormAction()->label('Отменить'),
        ];
    }

    #[Exposed]
    public function createAndClose(): void
    {
        $this->closeAfterCreate = true;
        $this->create();
    }

    protected function getRedirectUrl(): string
    {
        $resource = static::getResource();
        if (! $this->closeAfterCreate && $resource::hasPage('edit') && $resource::canEdit($this->getRecord())) {
            return $resource::getUrl('edit', ['record' => $this->getRecord()]);
        }
        return $resource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Запись создана';
    }
}
