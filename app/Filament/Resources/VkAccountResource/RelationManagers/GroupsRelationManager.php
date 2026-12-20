<?php

namespace App\Filament\Resources\VkAccountResource\RelationManagers;

use App\Filament\Support\PanelTable;
use App\Models\{VkAccount, VkAccountGroup};
use App\Services\Vk\{VkApiException, VkGroups};
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class GroupsRelationManager extends RelationManager
{
    protected static string $relationship = 'groups';
    protected static ?string $title = 'Группы';

    private function account(): VkAccount
    {
        $account = VkAccount::withTrashed()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('view', $account);
        return $account;
    }

    public function table(Table $table): Table
    {
        Gate::authorize('view', $this->getOwnerRecord());
        return PanelTable::apply($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id()))
            ->description(function (): string {
                $account = $this->account();
                $date = $account->groups_synced_at?->timezone(config('app.display_timezone'))->format('d.m.Y H:i:s');
                return $date ? 'Последнее обновление: '.$date.' (МСК)' : 'Список пока не загружен. Нажмите «Обновить группы».';
            })
            ->columns([
                TextColumn::make('number')->label('№')->rowIndex(),
                TextColumn::make('name')->label('Название')->searchable()->sortable()->wrap(),
                TextColumn::make('link')->label('Ссылка')->state(fn (VkAccountGroup $record) => $record->groupUrl())
                    ->url(fn (VkAccountGroup $record) => $record->groupUrl())->openUrlInNewTab()->color('primary'),
                TextColumn::make('members_count')->label('Подписчики / участники')->numeric()->sortable()->placeholder('Нет данных'),
                TextColumn::make('group_role')->label('Роль')->badge()->sortable()->formatStateUsing(fn ($state) => VkAccountGroup::ROLES[$state] ?? 'Неизвестно')
                    ->placeholder('Не определена API')->tooltip(fn (VkAccountGroup $record) => $record->group_role === null ? 'VK не предоставил данные о роли. Попробуйте обновить список токеном с правом groups.' : null)->color(fn ($state) => match ($state) { 'administrator'=>'success', 'editor','moderator','manager'=>'info', 'advertiser'=>'warning', default=>'gray' }),
                TextColumn::make('group_type')->label('Тип')->formatStateUsing(fn ($state) => VkAccountGroup::TYPES[$state] ?? 'Неизвестно')->placeholder('—')->sortable(),
                TextColumn::make('visibility')->label('Доступ')->formatStateUsing(fn ($state) => VkAccountGroup::VISIBILITIES[$state] ?? 'Неизвестно')->placeholder('—')->sortable(),
                TextColumn::make('activity')->label('Тематика / статус')->placeholder('—')->limit(55)->tooltip(fn (VkAccountGroup $record) => $record->activity)->searchable()->toggleable(),
                TextColumn::make('verified')->label('Верификация')->formatStateUsing(fn ($state) => $state ? 'Да' : 'Нет')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('vk_group_id')->label('VK ID')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('screen_name')->label('Короткий адрес')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->searchPlaceholder('Название, тематика, VK ID, адрес')
            ->filters([
                SelectFilter::make('group_role')->label('Роль')->options(VkAccountGroup::ROLES),
                SelectFilter::make('group_type')->label('Тип')->options(VkAccountGroup::TYPES),
                SelectFilter::make('visibility')->label('Доступ')->options(VkAccountGroup::VISIBILITIES),
            ])
            ->emptyStateHeading('Нет сохранённых групп')
            ->emptyStateDescription(fn () => $this->account()->groups_synced_at ? 'ВКонтакте не вернул групп для этого аккаунта.' : 'Обновите список через API ВКонтакте.')
            ->headerActions([
                Action::make('refreshGroups')->label('Обновить группы')->icon('heroicon-o-arrow-path')
                    ->visible(fn () => !$this->account()->trashed())
                    ->authorize(fn () => !$this->account()->trashed() && Gate::allows('update', $this->account()))
                    ->modalHeading('Обновить список групп')
                    ->modalDescription('Только чтение списка через API. Никаких изменений сообществ или подписок в ВКонтакте.')
                    ->modalSubmitActionLabel('Обновить группы')
                    ->schema([
                        Select::make('token')->label('Токен ВКонтакте')->required()
                            ->options(fn () => app(VkGroups::class)->tokens($this->account()))
                            ->default(fn () => array_key_first(app(VkGroups::class)->tokens($this->account())))
                            ->helperText('Выберите токен с доступом к сообществам (groups). Если токенов нет, добавьте его во вкладке «Токены».'),
                    ])
                    ->action(function (array $data): void {
                        $account = $this->account();
                        Gate::authorize('update', $account);
                        abort_if($account->trashed(), 403);
                        try {
                            $count = app(VkGroups::class)->refresh(auth()->user(), $account->id, (string)($data['token'] ?? ''));
                            $unresolved = $account->groups()->ownedBy(auth()->id())->where(fn (Builder $query) => $query->whereNull('group_role')->orWhere('group_role', 'manager'))->count();
                            $this->resetTable();
                            $notification = Notification::make()->title('Группы обновлены')->body('Получено сообществ: '.$count
                                .($unresolved ? '. VK не позволил полностью уточнить роли: '.$unresolved.'. Проверьте права токена groups.' : ''));
                            ($unresolved ? $notification->warning() : $notification->success())->send();
                        } catch (VkApiException $error) {
                            Notification::make()->title('Группы не обновлены')->body(VkGroups::errorLabel($error).($account->groups_synced_at ? ' Предыдущий список сохранён.' : ' Первичную загрузку не удалось завершить.'))->danger()->send();
                        }
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
