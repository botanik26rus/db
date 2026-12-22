<?php

namespace App\Filament\Resources\WebsiteResource\Pages;

use App\Filament\Resources\WebsiteResource;
use App\Filament\Resources\HestiaConnectionResource;
use App\Models\{CmsPlatform, HestiaConnection, VpsHoster, VpsServer, Website};
use App\Services\Hestia\{HestiaException, HestiaWebsiteImporter};
use Filament\Actions\{Action, CreateAction};
use Filament\Forms\Components\{Select, Textarea, TextInput};
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListWebsites extends ListRecords
{
    protected static string $resource = WebsiteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importHestia')
                ->label('HestiaCP: импорт / обновление')
                ->icon('heroicon-o-arrow-down-tray')
                ->authorize(fn (): bool => Gate::allows('create', Website::class))
                ->modalHeading('Импорт и обновление сайтов HestiaCP')
                ->modalDescription('По умолчанию загружаются сайты всех пользователей HestiaCP. Новые записи будут добавлены, сопоставленные — обновлены; локальные сайты не удаляются. Только чтение API, можно выбрать сохранённое подключение.')
                ->modalSubmitActionLabel('Загрузить и обновить сайты')
                ->schema([
                    $this->connectionSelect()->live()->default(fn () => HestiaConnection::query()->ownedBy(auth()->id())->count() === 1 ? HestiaConnection::query()->ownedBy(auth()->id())->value('id') : null),
                    TextInput::make('panel_url')
                        ->label('Адрес панели')
                        ->placeholder('https://panel.example.com:8083')
                        ->helperText('HTTPS, стандартный путь /api/ добавляется автоматически.')
                        ->url()->required(fn ($get) => ! $get('connection_id'))->visible(fn ($get) => ! $get('connection_id'))->maxLength(2048),
                    TextInput::make('access_key')
                        ->label('Access Key')
                        ->required(fn ($get) => ! $get('connection_id'))->visible(fn ($get) => ! $get('connection_id'))->password()->maxLength(512)->autocomplete('off'),
                    TextInput::make('secret_key')
                        ->label('Secret Key')
                        ->password()->revealable()->autocomplete('new-password')
                        ->required(fn ($get) => ! $get('connection_id'))->visible(fn ($get) => ! $get('connection_id'))->maxLength(1024),
                    TextInput::make('hestia_user')
                        ->label('Пользователь HestiaCP')
                        ->placeholder('Пусто — все пользователи')
                        ->maxLength(64)
                        ->regex('/^[a-zA-Z0-9](?:[a-zA-Z0-9_.-]{0,63})$/')
                        ->helperText('Оставьте пустым для загрузки и обновления сайтов всех пользователей; тогда ключу нужны права v-list-users и v-list-web-domains.'),
                    Section::make('Общие значения для новых сайтов')
                        ->description('HestiaCP передаёт адрес, статус, путь к файлам и дату. Здесь можно задать значения, которые будут применены ко всем новым записям. Поля существующих сайтов не перезаписываются.')
                        ->columns(['md' => 2])
                        ->schema([
                            Select::make('cms_platform_id')
                                ->label('CMS / платформа')
                                ->options(fn (): array => CmsPlatform::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->preload()->exists('cms_platforms', 'id'),
                            TextInput::make('platform_version')
                                ->label('Версия CMS / платформы')
                                ->maxLength(255),
                            Select::make('hosting_type')
                                ->label('Тип размещения')
                                ->options(Website::TYPES)
                                ->rule(Rule::in(array_keys(Website::TYPES))),
                            Select::make('vps_hoster_id')
                                ->label('Хостер')
                                ->options(fn (): array => VpsHoster::query()->ownedBy(auth()->id())->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->preload()
                                ->rule(fn () => Rule::exists('vps_hosters', 'id')->where('user_id', auth()->id())),
                            Select::make('vps_server_id')
                                ->label('VPS для новых сайтов')
                                ->options(fn (): array => VpsServer::query()->ownedBy(auth()->id())->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->preload()
                                ->rule(fn () => Rule::exists('vps_servers', 'id')->where('user_id', auth()->id()))
                                ->helperText('При выборе VPS хостер и тип размещения определяются автоматически.'),
                            Textarea::make('notes')
                                ->label('Общая заметка')
                                ->rows(3)->maxLength(12000)->columnSpanFull()
                                ->helperText('Будет добавлена к служебным сведениям HestiaCP в каждой новой записи.'),
                        ]),
                ])
                ->action(function (array $data): void {
                    try {
                        $credentials = $this->connectionData($data);
                        $counts = app(HestiaWebsiteImporter::class)->import(
                            auth()->user(),
                            $credentials['panel_url'],
                            $credentials['access_key'],
                            $credentials['secret_key'],
                            $data['hestia_user'] ?? null,
                            isset($data['vps_server_id']) ? (int) $data['vps_server_id'] : null,
                            [
                                'cms_platform_id' => $data['cms_platform_id'] ?? null,
                                'platform_version' => $data['platform_version'] ?? null,
                                'hosting_type' => $data['hosting_type'] ?? null,
                                'vps_hoster_id' => $data['vps_hoster_id'] ?? null,
                                'notes' => $data['notes'] ?? null,
                            ],
                        );
                        Notification::make()
                            ->title('Синхронизация HestiaCP завершена')
                            ->body("Добавлено: {$counts['created']}; обновлено: {$counts['updated']}; без изменений: {$counts['unchanged']}; пропущено: {$counts['skipped']}.")
                            ->success()->send();
                        $this->resetTable();
                    } catch (HestiaException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('manageHestiaConnections')->label('Подключения HestiaCP')
                ->icon('heroicon-o-server-stack')->color('gray')
                ->authorize(fn (): bool => Gate::allows('viewAny', HestiaConnection::class))
                ->url(fn (): string => HestiaConnectionResource::getUrl('index')),
            CreateAction::make()->label('Добавить сайт')->icon('heroicon-o-plus'),
        ];
    }
    private function connectionSelect(): Select
    {
        return Select::make('connection_id')->label('Подключение HestiaCP')->placeholder('Ввести ключи вручную')->searchable()->helperText('Сохранённые подключения можно изменить в разделе «Интеграции → Подключения HestiaCP».')
            ->options(fn () => HestiaConnection::query()->ownedBy(auth()->id())->orderBy('label')->pluck('label', 'id')->all())
            ->rule(fn () => Rule::exists('hestia_connections', 'id')->where('user_id', auth()->id()));
    }

    private function connection($id): ?HestiaConnection
    {
        return filled($id) ? HestiaConnection::query()->ownedBy(auth()->id())->findOrFail($id) : null;
    }

    private function connectionData(array $data): array
    {
        $record = $this->connection($data['connection_id'] ?? null);
        return $record ? ['panel_url' => $record->panel_url, 'access_key' => (string) $record->access_key, 'secret_key' => (string) $record->secret_key] : $data;
    }
}
