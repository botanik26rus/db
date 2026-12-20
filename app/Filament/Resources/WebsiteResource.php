<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WebsiteResource\{Pages, RelationManagers};
use App\Models\{Website, VpsServer, VpsHoster};
use BackedEnum;
use UnitEnum;
use Filament\Actions;
use Filament\Forms\Components\{Select, TextInput, Textarea, DatePicker};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\{Get, Set};
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class WebsiteResource extends Resource
{
    protected static ?string $model = Website::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-globe-alt';
    protected static string | UnitEnum | null $navigationGroup = 'Веб-инфраструктура';
    protected static ?string $navigationLabel = 'Сайты';
    protected static ?string $modelLabel = 'сайт';
    protected static ?string $pluralModelLabel = 'Сайты';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }

    public static function form(Schema $schema): Schema
    {
        $platform = Select::make('cms_platform_id')->label('CMS / платформа')->relationship('platform','name')->searchable()->preload()->exists('cms_platforms','id');
        if (\Illuminate\Support\Facades\Gate::allows('create', \App\Models\CmsPlatform::class)) {
            $platform->createOptionForm(CmsPlatformResource::fields(false))->createOptionUsing(function (array $data): int {
                \Illuminate\Support\Facades\Gate::authorize('create', \App\Models\CmsPlatform::class);
                return \App\Models\CmsPlatform::create($data)->id;
            });
        }
        return $schema->components([
            Section::make('Основные сведения')->icon('heroicon-o-globe-alt')->columnSpanFull()->columns(['md'=>2,'2xl'=>4])->schema([
                TextInput::make('name')->label('Название сайта')->required()->maxLength(255),
                Select::make('domain_id')->label('Домен')->relationship('domain','name',fn (Builder $query) => $query->ownedBy(auth()->id()))->searchable()->preload()
                    ->rule(fn () => Rule::exists('domains','id')->where('user_id',auth()->id())),
                self::urlField('url','Адрес сайта')->required(),
                self::urlField('admin_url','Панель администрирования'),
                $platform,
                TextInput::make('platform_version')->label('Версия CMS / платформы')->maxLength(255),
                Select::make('status')->label('Статус')->options(Website::STATUSES)->default('development')->required()->rule(Rule::in(array_keys(Website::STATUSES))),
                DatePicker::make('started_on')->label('Дата создания сайта')->native(false)->displayFormat('d.m.Y'),
            ]),
            Section::make('Размещение')->icon('heroicon-o-server-stack')->columnSpanFull()->columns(['md'=>2,'2xl'=>4])->schema([
                Select::make('hosting_type')->label('Тип размещения')->options(Website::TYPES)->live()->rule(Rule::in(array_keys(Website::TYPES)))
                    ->afterStateUpdated(function (Set $set, $state): void { if ($state !== 'vps') $set('vps_server_id',null); }),
                Select::make('vps_server_id')->label('VPS-сервер')->relationship('server','name',fn (Builder $query) => $query->ownedBy(auth()->id()))->searchable()->preload()->live()
                    ->rule(fn () => Rule::exists('vps_servers','id')->where('user_id',auth()->id()))
                    ->afterStateUpdated(function (Set $set, $state): void { if ($state) { $set('vps_hoster_id',VpsServer::query()->ownedBy(auth()->id())->find($state)?->vps_hoster_id); $set('hosting_type','vps'); } }),
                Select::make('vps_hoster_id')->label('Хостер')->options(fn () => VpsHoster::query()->ownedBy(auth()->id())->orderBy('name')->pluck('name','id')->all())->searchable()
                    ->disabled(fn (Get $get) => filled($get('vps_server_id')))->rule(fn () => Rule::exists('vps_hosters','id')->where('user_id',auth()->id()))
                    ->helperText('При выборе VPS-сервера определяется автоматически.'),
                TextInput::make('file_path')->label('Путь к файлам сайта')->maxLength(2048),
                self::urlField('repository_url','Репозиторий')->columnSpanFull(),
            ]),
            Section::make('Примечание')->icon('heroicon-o-document-text')->columnSpanFull()->schema([
                Textarea::make('notes')->label('Заметка')->rows(4)->maxLength(16000),
            ]),
        ]);
    }

    public static function urlField(string $name,string $label): TextInput { return TextInput::make($name)->label($label)->url()->rule('regex:/\Ahttps?:\/\//i')->maxLength(2048); }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Сайт')->searchable()->sortable(),
            TextColumn::make('url')->label('Адрес')->searchable()->limit(70),
            TextColumn::make('domain.name')->label('Домен')->searchable()->placeholder('—'),
            TextColumn::make('platform.name')->label('CMS / платформа')->searchable()->placeholder('—'),
            TextColumn::make('hoster.name')->label('Хостер')->searchable()->placeholder('—'),
            TextColumn::make('server.name')->label('VPS')->placeholder('—'),
            TextColumn::make('status')->label('Статус')->badge()->formatStateUsing(fn ($state) => Website::STATUSES[$state] ?? $state),
            TextColumn::make('accounts_count')->label('Пользователи')->counts(['accounts'=>fn (Builder $query) => $query->ownedBy(auth()->id())]),
            TextColumn::make('databases_count')->label('Базы данных')->counts(['databases'=>fn (Builder $query) => $query->ownedBy(auth()->id())]),
            TextColumn::make('notes')->label('Заметка')->limit(50)->toggleable(isToggledHiddenByDefault:true),
        ])->defaultSort('name')->filters([
            SelectFilter::make('status')->label('Статус')->options(Website::STATUSES),
            SelectFilter::make('cms_platform_id')->label('CMS')->relationship('platform','name')->searchable()->preload(),
        ])->recordActions([
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить')->modalDescription('Сайт и его учётные записи и базы данных будут удалены из учёта. Внешние сервисы не затрагиваются.'),
        ]);
    }
    public static function getRelations(): array { return [RelationManagers\AccountsRelationManager::class,RelationManagers\DatabasesRelationManager::class]; }
    public static function getPages(): array { return ['index'=>Pages\ListWebsites::route('/'),'create'=>Pages\CreateWebsite::route('/create'),'edit'=>Pages\EditWebsite::route('/{record}/edit')]; }
}
