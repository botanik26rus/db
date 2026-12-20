<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RegistrarAccountResource\Pages;
use App\Models\DomainRegistrar;
use App\Models\RegistrarAccount;
use App\Services\Registrars\RegistrarDrivers;
use App\Services\Registrars\RegistrarApiException;
use App\Services\Registrars\DomainSynchronizer;
use BackedEnum;
use UnitEnum;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class RegistrarAccountResource extends Resource
{
    protected static ?string $model = RegistrarAccount::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-key';
    protected static string | UnitEnum | null $navigationGroup = 'Домены';
    protected static ?string $navigationLabel = 'Учётные записи регистраторов';
    protected static ?string $modelLabel = 'учётная запись регистратора';
    protected static ?string $pluralModelLabel = 'Учётные записи регистраторов';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        $fields = [];
        foreach (array_keys(RegistrarDrivers::options()) as $driver) {
            foreach (RegistrarDrivers::get($driver)->credentialFields() as $key => $definition) {
                // Generate fields per driver, with unique state paths even if drivers share field names.
                $fields[] = TextInput::make('credential_'.$driver.'_'.$key)
                    ->label($definition['label'])->maxLength(1024)
                    ->visible(fn (Get $get, ?RegistrarAccount $record): bool => self::driverFor($get, $record) === $driver)
                    ->password($definition['secret'])
                    ->disabled(fn (?RegistrarAccount $record): bool => $record !== null && ! $definition['secret'])
                    ->required(fn (?RegistrarAccount $record): bool => $record === null)
                    ->helperText($definition['secret'] ? 'При редактировании оставьте пустым, чтобы сохранить прежнее значение.' : 'Логин существующего подключения не меняется. Для другого аккаунта создайте новое подключение.');
            }
        }
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Подключение регистратора')
                ->description('Выберите регистратора и настройте личный API-доступ.')
                ->icon('heroicon-o-key')->columnSpanFull()->columns(['md' => 2])->schema([
                    Select::make('domain_registrar_id')->label('Регистратор')
                        ->options(fn () => DomainRegistrar::query()->whereIn('api_driver', array_keys(RegistrarDrivers::options()))->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()->live()->required()->disabled(fn (?RegistrarAccount $record): bool => $record !== null),
                    TextInput::make('label')->label('Название подключения')->placeholder('Мой аккаунт')->required()->maxLength(255)
                        ->rule(fn (Get $get, ?RegistrarAccount $record) => Rule::unique('registrar_accounts', 'label')->where('user_id', auth()->id())->where('domain_registrar_id', $record?->domain_registrar_id ?? $get('domain_registrar_id'))->ignore($record?->id)),
                    ...$fields,
                ]),
        ]);
    }

    private static function driverFor(Get $get, ?RegistrarAccount $record): ?string
    {
        return $record?->registrar->api_driver ?? (is_scalar($get('domain_registrar_id')) ? DomainRegistrar::query()->find($get('domain_registrar_id'))?->api_driver : null);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('label')->label('Подключение')->searchable()->sortable(),
            TextColumn::make('registrar.name')->label('Регистратор')->sortable(),
            TextColumn::make('domains_count')->label('Домены')->counts(['domains' => fn (Builder $query) => $query->ownedBy(auth()->id())]),
        ])->recordActions([
            Actions\Action::make('testApi')->label('Проверить API')->icon('heroicon-o-signal')
                ->action(function (RegistrarAccount $record): void {
                    try {
                        app(DomainSynchronizer::class)->test(auth()->user(), $record->id);
                        Notification::make()->title('API доступен')->success()->send();
                    } catch (RegistrarApiException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Actions\Action::make('importDomains')->label('Загрузить домены')->icon('heroicon-o-arrow-down-tray')->requiresConfirmation()
                ->modalDescription('Новые домены будут добавлены, существующие — обновлены. Локальные записи не удаляются.')
                ->action(fn (RegistrarAccount $record) => self::importFrom($record->id)),
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить'),
        ])->defaultSort('label');
    }

    public static function importFrom(int $id): void
    {
        try {
            $counts = app(DomainSynchronizer::class)->import(auth()->user(), $id);
            Notification::make()->title('Импорт завершён')
                ->body("Добавлено: {$counts['created']}; обновлено: {$counts['updated']}; пропущено: {$counts['skipped']}.")
                ->success()->send();
        } catch (RegistrarApiException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function accountOptions(?\App\Models\Domain $domain = null): array
    {
        $query = RegistrarAccount::query()->ownedBy(auth()->id())->with('registrar')
            ->whereHas('registrar', fn (Builder $query) => $query->whereIn('api_driver', array_keys(RegistrarDrivers::options())));
        if ($domain !== null) {
            $query->where('domain_registrar_id', $domain->domain_registrar_id);
            if ($domain->registrar_account_id !== null) {
                $query->whereKey($domain->registrar_account_id);
            }
        }
        return $query->orderBy('label')->get()->mapWithKeys(fn (RegistrarAccount $account) => [$account->id => $account->registrar->name.' — '.$account->label])->all();
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedDomains::class]; }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRegistrarAccounts::route('/'), 'create' => Pages\CreateRegistrarAccount::route('/create'), 'edit' => Pages\EditRegistrarAccount::route('/{record}/edit')];
    }
}
