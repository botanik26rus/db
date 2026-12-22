<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\{OkAccountResource, OkAccountTokenResource, OkApplicationResource};
use App\Filament\Support\{OkSecrets, PanelTable};
use App\Models\{OkAccount, OkAccountToken, OkApplication, User};
use Filament\Actions\Action;
use Filament\Forms\Components\{DateTimePicker, Hidden, Select};
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\{IconColumn, TextColumn};
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;

/** The same token inventory is managed from either owning record, without exposing secrets in the table. */
abstract class OkTokensRelationManager extends RelationManager
{
    protected static string $relationship = 'tokens';

    private const SECRET_FIELDS = ['access_token', 'session_secret_key', 'refresh_token'];

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->check() && Gate::allows('view', $ownerRecord) && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    private function accountContext(): bool
    {
        return $this->getOwnerRecord() instanceof OkAccount;
    }

    private function owner(string $ability = 'view'): OkAccount|OkApplication
    {
        $resource = $this->accountContext() ? OkAccountResource::class : OkApplicationResource::class;
        $owner = $resource::getEloquentQuery()->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize($ability, $owner);

        return $owner;
    }

    private function tokenQuery(): Builder
    {
        $owner = $this->owner();

        return OkAccountTokenResource::getEloquentQuery()
            ->where($owner instanceof OkAccount ? 'ok_account_id' : 'ok_application_id', $owner->id);
    }

    private function entry(OkAccountToken $record, string $ability, bool $lock = false): OkAccountToken
    {
        $this->owner($ability === 'view' ? 'view' : 'update');
        $query = $this->tokenQuery();
        if ($lock) $query->lockForUpdate();
        $entry = $query->findOrFail($record->id);
        Gate::authorize($ability, $entry);

        return $entry;
    }

    private function canManage(): bool
    {
        return Gate::allows('update', $this->getOwnerRecord());
    }

    private function canAdd(): bool
    {
        $owner = $this->owner();

        return $this->canManage() && Gate::allows('create', OkAccountToken::class)
            && !($owner instanceof OkAccount && $owner->trashed());
    }

    public function table(Table $table): Table
    {
        $this->owner();
        $contextColumns = $this->accountContext() ? [
            TextColumn::make('application.name')->label('Приложение')->searchable()->placeholder('Не выбрано')
                ->url(fn (OkAccountToken $record) => $this->editUrl($record->application, OkApplicationResource::class))
                ->color('primary'),
        ] : [
            TextColumn::make('account.okid')->label('OK ID')->searchable()->placeholder('Не указан')
                ->url(fn (OkAccountToken $record) => $this->editUrl($record->account, OkAccountResource::class))
                ->color('primary'),
            TextColumn::make('account.username')->label('Имя')->searchable(),
            TextColumn::make('account_state')->label('Аккаунт')->state(fn (OkAccountToken $record) => $record->account?->trashed() ? 'В корзине' : 'Активен')
                ->badge()->color(fn ($state) => $state === 'В корзине' ? 'warning' : 'gray'),
        ];

        return PanelTable::apply($table)
            ->modifyQueryUsing(fn (Builder $query) => OkAccountTokenResource::scopeQuery($query)
                ->select(['id', 'user_id', 'ok_account_id', 'ok_application_id', 'source', 'status', 'is_primary', 'checked_at', 'check_error', 'expires_at'])
                ->with([
                    'account' => fn ($query) => $query->ownedBy(auth()->id())->select(['id', 'user_id', 'okid', 'username', 'deleted_at']),
                    'application' => fn ($query) => $query->ownedBy(auth()->id())->select(['id', 'user_id', 'name', 'scope']),
                ]))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                ...$contextColumns,
                TextColumn::make('source')->label('Источник')->formatStateUsing(fn ($state) => OkAccountToken::SOURCES[$state] ?? $state),
                IconColumn::make('is_primary')->label('Основной')->state(fn (OkAccountToken $record) => (bool) $record->is_primary)->boolean(),
                TextColumn::make('status')->label('Статус')->formatStateUsing(fn (OkAccountToken $record) => $record->statusLabel())
                    ->placeholder('Не проверен')->badge()->sortable()
                    ->color(fn (OkAccountToken $record) => match ($record->status) {
                        'valid' => 'success', 'invalid', 'mismatch' => 'danger',
                        'error', 'missing', 'missing_identity' => 'warning', default => 'gray',
                    }),
                TextColumn::make('expires_at')->label('Истекает')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))
                    ->placeholder('Не указан')->sortable()->color(fn (OkAccountToken $record) => $record->expires_at?->isPast() ? 'danger' : 'gray'),
                TextColumn::make('checked_at')->label('Проверен')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->placeholder('—')->sortable(),
                TextColumn::make('check_error')->label('Причина / ошибка')->formatStateUsing(fn ($state) => OkAccountToken::CHECK_ERRORS[$state] ?? $state)->placeholder('—')->toggleable(),
                TextColumn::make('application.scope')->label('Запрошенные права приложения')->placeholder('Не указаны')
                    ->limit(45)->tooltip(fn (OkAccountToken $record) => $record->application?->scope)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->label('Статус')->options(OkAccountToken::STATUSES)])
            ->headerActions([
                Action::make('getToken')->label('Получить токен')->icon('heroicon-o-key')
                    ->authorize(fn () => $this->canAdd())
                    ->url(fn () => route('ok.oauth.choose',[($this->accountContext() ? 'account' : 'application') => $this->owner()->id],absolute:false)),
                Action::make('manual')->label('Добавить токен вручную')->icon('heroicon-o-plus')
                    ->authorize(fn () => $this->canAdd())->schema($this->tokenForm(true))
                    ->modalDescription('Внесите токен, например сгенерированный создателем в настройках своего приложения ОК. Проверка выполняется отдельно.')
                    ->action(fn (#[\SensitiveParameter] array $data) => $this->addManual($data)),
            ])
            ->recordActions([
                OkAccountTokenResource::checkAction()->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record)),
                OkAccountTokenResource::checkAction(true)->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record)),
                OkAccountTokenResource::lifecycleAction(true)->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record)),
                OkAccountTokenResource::lifecycleAction()->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record)),
                Action::make('reauthorize')->label('Получить новый токен')->icon('heroicon-o-key')
                    ->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update',$record) && Gate::allows('create',OkAccountToken::class))
                    ->visible(fn (OkAccountToken $record) => !$record->account?->trashed())
                    ->url(fn (OkAccountToken $record) => route('ok.oauth.choose',array_filter(['account'=>$record->ok_account_id,'application'=>$record->ok_application_id]),absolute:false)),
                OkAccountTokenResource::primaryAction()->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record))->requiresConfirmation(),
                OkAccountTokenResource::secretsAction(),
                Action::make('edit')->label('Изменить')->icon('heroicon-o-pencil-square')
                    ->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('update', $record))
                    ->schema($this->tokenForm(false))
                    ->fillForm(function (OkAccountToken $record): array {
                        $entry = $this->entry($record, 'update');

                        $data=Arr::only($entry->getAttributes(), $this->accountContext() ? ['ok_application_id', 'expires_at'] : ['expires_at']);
                        foreach (self::SECRET_FIELDS as $field) {
                            $data['_presence_'.$field]=OkSecrets::presence($entry,$field);
                        }
                        return $data;
                    })
                    ->modalDescription('Пустые поля секретов сохраняют прежние значения. Изменение ключей или приложения сбрасывает проверку.')
                    ->action(fn (OkAccountToken $record, #[\SensitiveParameter] array $data) => $this->editToken($record, $data)),
                Action::make('delete')->label('Удалить из базы')->icon('heroicon-o-trash')->color('danger')
                    ->authorize(fn (OkAccountToken $record) => $this->canManage() && Gate::allows('delete', $record))
                    ->requiresConfirmation()->modalHeading('Удалить токен из базы данных?')
                    ->modalDescription('Удаляется только локальная запись. Токен может оставаться действительным в Одноклассниках.')
                    ->action(fn (OkAccountToken $record) => $this->deleteToken($record)),
            ])
            ->emptyStateHeading('Нет токенов')->defaultSort('id', 'desc')->toolbarActions([]);
    }

    private function editUrl(?Model $record, string $resource): ?string
    {
        if (!$record || Gate::denies('view', $record) || Gate::denies('update', $record)) return null;

        return $resource::getUrl('edit', ['record' => $record]);
    }

    private function tokenForm(bool $create): array
    {
        $fields = [];
        if ($this->accountContext()) {
            $fields[] = Select::make('ok_application_id')->label('Приложение')->searchable()->preload()
                ->options(fn () => OkApplication::query()->ownedBy(auth()->id())->orderBy('name')->get(['id', 'name', 'client_id'])
                    ->mapWithKeys(fn (OkApplication $app) => [$app->id => $app->name.' · ID '.$app->client_id]))
                ->rule(fn () => Rule::exists('ok_applications', 'id')->where('user_id', auth()->id()))
                ->required($create)->helperText('Укажите исходное приложение; для старых токенов оно автоматически не определяется.');
        } elseif ($create) {
            $fields[] = Select::make('ok_account_id')->label('Аккаунт')->searchable()->preload()->required()
                ->options(fn () => OkAccount::query()->ownedBy(auth()->id())->orderBy('okid')->get(['id', 'okid', 'username'])
                    ->mapWithKeys(fn (OkAccount $account) => [$account->id => '#'.$account->id.' · '.($account->okid ?: 'Без OK ID').' · '.$account->username]))
                ->rule(fn () => Rule::exists('ok_accounts', 'id')->where('user_id', auth()->id())->whereNull('deleted_at'));
        }

        foreach ([
            'access_token' => ['Access token', ''],
            'session_secret_key' => ['Session secret key', 'Если выдан вместе с токеном; иначе используется секрет приложения.'],
            'refresh_token' => ['Refresh token', 'Можно обменять явным действием с исходным приложением; старые значения могут быть несовместимы.'],
        ] as $name => [$label, $details]) {
            $field = OkSecrets::field($name, $label, $details)->required($create && $name === 'access_token');
            if ($create) {
                $field->placeholder('Введите значение')->helperText(OkSecrets::hint(null,$details));
            } else {
                // Only flags from the authorized fresh record are put into modal state.
                $fields[] = Hidden::make('_presence_'.$name)->saved(false);
                $field->placeholder(fn (Get $get) => OkSecrets::presenceLabel($get('_presence_'.$name)))
                    ->helperText(fn (Get $get) => OkSecrets::hint($get('_presence_'.$name),$details));
            }
            $fields[] = $field;
        }
        $fields[] = DateTimePicker::make('expires_at')->label('Истекает (если известно)')->timezone(config('app.display_timezone'));

        return $fields;
    }

    private function tokenData(#[\SensitiveParameter] array $data): array
    {
        $values = Arr::only($data, ['access_token', 'session_secret_key', 'refresh_token', 'expires_at']);
        foreach (['access_token', 'session_secret_key', 'refresh_token'] as $field) {
            if (!filled($values[$field] ?? null)) unset($values[$field]);
        }

        return $values;
    }

    private function addManual(#[\SensitiveParameter] array $data): void
    {
        Gate::authorize('create', OkAccountToken::class);
        DB::transaction(function () use ($data) {
            User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $owner = $this->owner('update');
            $account = OkAccount::query()->ownedBy(auth()->id())->lockForUpdate()->findOrFail($owner instanceof OkAccount ? $owner->id : ($data['ok_account_id'] ?? null));
            $application = OkApplication::query()->ownedBy(auth()->id())->findOrFail($owner instanceof OkApplication ? $owner->id : ($data['ok_application_id'] ?? null));
            Gate::authorize('update', $account);
            Gate::authorize('view', $application);
            $token = new OkAccountToken($this->tokenData($data));
            $token->forceFill(['user_id' => auth()->id(), 'ok_account_id' => $account->id, 'ok_application_id' => $application->id, 'source' => 'manual'])->save();
        });
        Notification::make()->title('Токен добавлен')->success()->send();
    }

    private function editToken(OkAccountToken $record, #[\SensitiveParameter] array $data): void
    {
        DB::transaction(function () use ($record, $data) {
            User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $entry = $this->entry($record, 'update', true);
            $values = $this->tokenData($data);
            if ($this->accountContext()) {
                $application = filled($data['ok_application_id'] ?? null)
                    ? OkApplication::query()->ownedBy(auth()->id())->findOrFail($data['ok_application_id']) : null;
                if ($application) Gate::authorize('view', $application);
                $values['ok_application_id'] = $application?->id;
            }
            $entry->fill($values)->save();
        });
        Notification::make()->title('Токен сохранён')->success()->send();
    }

    private function deleteToken(OkAccountToken $record): void
    {
        DB::transaction(function () use ($record) {
            User::query()->whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $this->entry($record, 'delete', true)->delete();
        });
        Notification::make()->title('Токен удалён из базы')->success()->send();
    }
}
