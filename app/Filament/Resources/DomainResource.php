<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DomainResource\Pages;
use App\Models\Domain;
use App\Support\DomainName;
use Closure;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Actions;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use App\Models\DomainRegistrar;
use App\Services\Registrars\DomainSynchronizer;
use App\Services\Registrars\RegistrarApiException;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;

class DomainResource extends Resource
{
    protected static ?string $model = Domain::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-globe-alt';
    protected static ?string $navigationLabel = 'Доменные имена';
    protected static ?string $modelLabel = 'домен';
    protected static ?string $pluralModelLabel = 'Доменные имена';
    protected static string | UnitEnum | null $navigationGroup = 'Домены';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        $registrar = Forms\Components\Select::make('domain_registrar_id')
            ->label('Регистратор')
            ->relationship('registrar', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
            ->searchable()->preload()->required()->exists('domain_registrars', 'id');

        if (Gate::allows('create', DomainRegistrar::class)) {
            $registrar->createOptionForm(DomainRegistrarResource::fields(ignoreRecord: false))
                ->createOptionUsing(function (array $data): int {
                    Gate::authorize('create', DomainRegistrar::class);
                    return DomainRegistrar::create($data)->getKey();
                });
        }

        return $schema->components([
            Section::make('Доменное имя')->description('Основные данные и связь с регистратором.')
                ->icon('heroicon-o-globe-alt')->columnSpanFull()->columns(['md' => 2])->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Доменное имя')
                        ->placeholder('example.ru')
                        ->helperText('Без https:// и пути. Поддерживаются кириллические домены.')
                        ->required()
                        ->maxLength(253)
                        ->formatStateUsing(fn (?string $state): ?string => DomainName::display($state))
                        ->rule(fn (?Domain $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $name = is_string($value) ? DomainName::normalize($value) : null;
                            if ($name === null) {
                                $fail('Введите корректное доменное имя.');
                                return;
                            }
                            $query = Domain::query()->ownedBy(auth()->id())->where('name', $name);
                            if ($record !== null) {
                                $query->where('id', '!=', $record->getKey());
                            }
                            if ($query->exists()) {
                                $fail('Такой домен уже добавлен.');
                            }
                        }),
                    $registrar,
                ]),
            Section::make('Данные регистратора (API)')->icon('heroicon-o-cloud')->columnSpanFull()->columns(['md' => 2, 'xl' => 3])
                ->visible(fn (?Domain $record): bool => $record !== null && $record->api_synced_at !== null)
                ->schema([
                    TextEntry::make('registrarAccount.label')->state(fn (?Domain $record) => $record?->registrarAccount?->label)->label('API-подключение'),
                    TextEntry::make('external_service_id')->state(fn (?Domain $record) => $record?->external_service_id)->label('ID услуги'),
                    TextEntry::make('external_state')->state(fn (?Domain $record) => $record?->external_state)->label('Состояние (код API)'),
                    TextEntry::make('registered_on')->state(fn (?Domain $record) => $record?->registered_on)->label('Дата создания услуги')->date('d.m.Y'),
                    TextEntry::make('expires_on')->state(fn (?Domain $record) => $record?->expires_on)->label('Дата окончания')->date('d.m.Y'),
                    TextEntry::make('external_service_type')->state(fn (?Domain $record) => $record?->external_service_type)->label('Тип услуги'),
                    TextEntry::make('external_subtype')->state(fn (?Domain $record) => $record?->external_subtype)->label('Подтип услуги'),
                    TextEntry::make('external_uplink_id')->state(fn (?Domain $record) => $record?->external_uplink_id)->label('ID родительской услуги'),
                    TextEntry::make('api_synced_at')->state(fn (?Domain $record) => $record?->api_synced_at)->label('Обновлено из API')->dateTime('d.m.Y H:i'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Доменное имя')
                    ->formatStateUsing(fn (string $state): string => DomainName::display($state))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = DomainName::normalize($search) ?? $search;
                        return $query->where('name', 'like', '%' . $term . '%');
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('registrar.name')
                    ->label('Регистратор')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('registered_on')->label('Создан')->date('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('expires_on')->label('Дата окончания')->date('d.m.Y')->sortable(),
                Tables\Columns\TextColumn::make('external_state')->label('Состояние API')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('registrarAccount.label')->label('Подключение')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('api_synced_at')->label('Синхронизация')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('domain_registrar_id')
                    ->label('Регистратор')
                    ->relationship('registrar', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                self::refreshAction(),
                Actions\EditAction::make()->label('Изменить'),
                Actions\DeleteAction::make()->label('Удалить'),
            ]);
    }

    public static function refreshAction(): Actions\Action
    {
        return Actions\Action::make('refreshApi')->label('Обновить из API')->icon('heroicon-o-arrow-path')
            ->visible(fn (Domain $record): bool => array_key_exists($record->registrar->api_driver ?? '', \App\Services\Registrars\RegistrarDrivers::options()))
            ->authorize(fn (Domain $record): bool => Gate::allows('update', $record))
            ->schema([
                Forms\Components\Select::make('account_id')->label('API-подключение')
                    ->options(fn (Domain $record): array => RegistrarAccountResource::accountOptions($record))
                    ->default(fn (Domain $record) => $record->registrar_account_id)
                    ->helperText('Если подключений нет, создайте его в разделе «Учётные записи регистраторов».')
                    ->required()->searchable(),
            ])
            ->action(function (Domain $record, array $data): void {
                try {
                    app(DomainSynchronizer::class)->refresh(auth()->user(), $record->id, (int) $data['account_id']);
                    Notification::make()->title('Данные домена обновлены')->success()->send();
                } catch (RegistrarApiException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function getRelations(): array { return [\App\Filament\Resources\WebsiteResource\RelationManagers\RelatedWebsitesRelationManager::class]; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDomains::route('/'),
            'create' => Pages\CreateDomain::route('/create'),
            'edit' => Pages\EditDomain::route('/{record}/edit'),
        ];
    }
}
