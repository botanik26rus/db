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
            Actions\Action::make('checkToken')->label('Проверить токен')->icon('heroicon-o-arrow-path')->requiresConfirmation()->modalDescription('Проверяется сохранённый токен. Сначала сохраните изменения формы.')
                ->visible(fn () => ! $this->record->trashed())
                ->authorize(fn () => \Illuminate\Support\Facades\Gate::allows('update',$this->record))
                ->action(function (): void {
                    app(\App\Services\Vk\VkMonitor::class)->check($this->record->fresh());
                    $this->record->refresh();
                    \Filament\Notifications\Notification::make()->title(\App\Models\VkAccount::TOKEN_LABELS[$this->record->token_status] ?? 'Не проверен')->send();
                }),
            Actions\Action::make('refreshStats')->label('Обновить статистику')->icon('heroicon-o-chart-bar')->requiresConfirmation()->modalDescription('Обновляется сохранённый аккаунт. Сначала сохраните изменения формы.')
                ->visible(fn () => ! $this->record->trashed() && $this->record->token_status === 'valid')
                ->authorize(fn () => \Illuminate\Support\Facades\Gate::allows('update',$this->record))
                ->action(function (): void {
                    app(\App\Services\Vk\VkMonitor::class)->stats($this->record->fresh());
                    $this->record->refresh();
                    \Filament\Notifications\Notification::make()->title($this->record->stats_error ? 'Статистика обновлена не полностью' : 'Статистика обновлена')->send();
                }),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }
}
