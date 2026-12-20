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
            Section::make('Данные регистратора (API)')->icon('heroicon-o-cloud')->columnSpanFull()->columns(['md' => 2, 'xl' => 3, '2xl' => 4])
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
                    TextEntry::make('api_synced_at')->state(fn (?Domain $record) => $record?->api_synced_at)->label('Обновлено из API')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
                ]),
            Section::make('DNS-серверы и зона')->icon('heroicon-o-globe-alt')->columnSpanFull()->columns(['md'=>2])
                ->visible(fn (?Domain $record) => $record !== null)->schema([
                    TextEntry::make('dns_nameservers')->label('DNS-серверы')->state(fn (?Domain $record) => $record?->dns_nameservers)->placeholder('Не проверено'),
                    TextEntry::make('dns_zone_status')->label('Зона REG.RU')->state(fn (?Domain $record) => match($record?->dns_zone_status) { 'available'=>'Получена','zone_unavailable'=>'Недоступна через API (возможно, внешний DNS)',default=>'Не проверена' }),
                    TextEntry::make('dns_public_ips')->state(fn (?Domain $record) => $record?->dns_public_ips)->label('Публичные IP (A / AAAA)')->placeholder('Нет данных'),
                    TextEntry::make('dns_provider')->label('Обслуживание DNS (по NS)')->state(function (?Domain $record): string {
                        $ns = array_filter(explode("\n",$record?->dns_nameservers ?? ''));
                        if (! $ns) return 'Не определено';
                        $matches = fn (string $suffix) => count(array_filter($ns,fn ($name) => str_ends_with($name,$suffix))) === count($ns);
                        return match(true) { $matches('.hosting.reg.ru')=>'REG.RU — хостинг', $matches('.reg.ru')=>'REG.RU — DNS', $matches('.cloudflare.com')=>'Cloudflare', $matches('.beget.com')=>'Beget', $matches('.timeweb.ru')=>'Timeweb', default=>'Другие / смешанные NS' };
                    }),
                    TextEntry::make('dns_checked_at')->state(fn (?Domain $record) => $record?->dns_checked_at)->label('Проверено')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone')),
                    TextEntry::make('dns_records')->label('Записи зоны (тип · имя · значение)')->columnSpanFull()->state(function (?Domain $record): array {
                        $rows = json_decode($record?->dns_records ?? '[]',true);
                        return is_array($rows) ? array_map(fn ($rr) => ($rr['rectype'] ?? '').' · '.($rr['subname'] ?? '').' · '.($rr['content'] ?? '').(isset($rr['prio']) ? ' · '.$rr['prio'] : ''),array_filter($rows,fn ($rr) => is_array($rr) && is_string($rr['rectype'] ?? null) && is_string($rr['subname'] ?? null) && is_string($rr['content'] ?? null) && (!isset($rr['prio']) || is_scalar($rr['prio'])))) : [];
                    })->listWithLineBreaks()->placeholder('Нет доступных записей'),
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
                Tables\Columns\TextColumn::make('api_synced_at')->label('Синхронизация')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->sortable(),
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
                self::dnsAction(),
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

    public static function dnsAction(): Actions\Action
    {
        return Actions\Action::make('refreshDns')->label('Обновить DNS')->icon('heroicon-o-globe-alt')
            ->visible(fn (Domain $record) => $record->registrar?->api_driver === 'regru')
            ->authorize(fn (Domain $record) => Gate::allows('update',$record))
            ->schema([Forms\Components\Select::make('account_id')->label('API-подключение')->options(fn (Domain $record) => RegistrarAccountResource::accountOptions($record))->default(fn (Domain $record) => $record->registrar_account_id)->required()->searchable()])
            ->action(function (Domain $record,array $data): void {
                try {
                    app(DomainSynchronizer::class)->refreshDns(auth()->user(),$record->id,(int)$data['account_id']);
                    $record->refresh();
                    Notification::make()->title($record->dns_zone_status === 'available' ? 'DNS и зона обновлены' : 'DNS-серверы обновлены, зона недоступна')->success()->send();
                } catch (RegistrarApiException $e) { Notification::make()->title($e->getMessage())->danger()->send(); }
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
