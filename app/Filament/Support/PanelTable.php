<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Shared conventions for data tables. Does not alter action authorization. */
final class PanelTable
{
    public static function apply(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->recordUrl(fn (): ?string => null)
            ->recordAction(fn (): ?string => null)
            ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
            ->recordActionsColumnLabel('Действия')
            ->recordActionsAlignment('start')
            ->modifyUngroupedRecordActionsUsing(function (Action $action): void {
                [$label, $icon, $color] = match ($action->getName()) {
                    'edit' => ['Изменить', 'heroicon-o-pencil-square', 'gray'],
                    'delete' => ['Удалить', 'heroicon-o-trash', 'danger'],
                    'view', 'viewUser' => ['Просмотреть', 'heroicon-o-document-text', 'gray'],
                    'restore' => ['Восстановить', 'heroicon-o-arrow-uturn-left', 'success'],
                    'forceDelete' => ['Удалить окончательно', 'heroicon-o-trash', 'danger'],
                    'refreshApi' => ['Обновить из API', 'heroicon-o-arrow-path', 'primary'],
                    'testApi' => ['Проверить API', 'heroicon-o-signal', 'primary'],
                    'importDomains' => ['Загрузить домены', 'heroicon-o-arrow-down-tray', 'primary'],
                    'revealPassword' => ['Показать пароль', 'heroicon-o-eye', 'gray'],
                    default => [null, null, null],
                };
                $action->iconButton();
                if ($label !== null) {
                    $action->label($label)->tooltip($label)->icon($icon)->color($color);
                } else {
                    $action->tooltip(fn (Action $action): string => (string) $action->getLabel());
                }
            });
    }

    /** Three actual submit modes, using Filament's original validated CreateAction. */
    public static function modalCreate(CreateAction $action, string $nextAction = 'edit'): CreateAction
    {
        return $action->icon('heroicon-o-plus')->createAnother()
            ->modalSubmitActionLabel('Создать')
            ->modalCancelActionLabel('Отменить')
            ->createAnotherAction(fn (Action $action): Action => $action->label('Создать и ещё создать')->color('gray'))
            ->extraModalFooterActions(fn (CreateAction $action): array => [
                $action->makeModalSubmitAction('createAndClose', arguments: ['closeAfterCreate' => true])
                    ->label('Создать и закрыть')->color('gray'),
                $action->getCreateAnotherAction(),
            ])
            ->after(function (CreateAction $action, array $arguments, Model $record) use ($nextAction): void {
                if (($arguments['another'] ?? false) || ($arguments['closeAfterCreate'] ?? false)) {
                    return;
                }
                // The next table action independently rechecks record authorization.
                $action->getLivewire()->replaceMountedAction($nextAction, context: [
                    'table' => true, 'recordKey' => (string) $record->getKey(),
                ]);
            });
    }
}
