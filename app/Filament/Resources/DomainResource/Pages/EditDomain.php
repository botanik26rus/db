<?php

namespace App\Filament\Resources\DomainResource\Pages;

use App\Filament\Resources\DomainResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDomain extends EditRecord
{
    protected static string $resource = DomainResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DomainResource::dnsAction()->record($this->getRecord())->after(fn () => $this->record->refresh()),
            DomainResource::refreshAction()->record($this->getRecord())->after(fn () => $this->record->refresh()),
            Actions\Action::make('detachApi')->label('Отвязать API')->requiresConfirmation()
                ->modalDescription('Локальный домен останется, данные синхронизации и связь с подключением будут очищены.')
                ->visible(fn (): bool => $this->record->registrar_account_id !== null)
                ->action(function (): void {
                    app(\App\Services\Registrars\DomainSynchronizer::class)->detach(auth()->user(), $this->record->id);
                    $this->redirect(DomainResource::getUrl('edit', ['record' => $this->record]));
                }),
            Actions\DeleteAction::make()->label('Удалить'),
        ];
    }
}
