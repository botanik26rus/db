<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VpsHosterResource\Pages;
use App\Models\{EmailAccount, VpsHoster};
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{Select, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use UnitEnum;

class VpsHosterResource extends Resource
{
    protected static ?string $model = VpsHoster::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-office-2';
    protected static string | UnitEnum | null $navigationGroup = 'Веб-инфраструктура';
    protected static ?string $navigationLabel = 'Хостеры';
    protected static ?string $modelLabel = 'хостер';
    protected static ?string $pluralModelLabel = 'Хостеры';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Хостер')->icon('heroicon-o-building-office-2')->columns(['md' => 2, 'xl' => 3])->columnSpanFull()->schema([
                Select::make('provider_template')->label('Популярные хостеры (необязательно)')->options(\App\Models\VpsHoster::TEMPLATES)->searchable()->live()->saved(false)->visibleOn('create')
                    ->afterStateUpdated(function (\Filament\Schemas\Components\Utilities\Set $set, $state): void { if (isset(\App\Models\VpsHoster::TEMPLATES[$state])) { $set('name',\App\Models\VpsHoster::TEMPLATES[$state]); $set('website','https://'.$state); } }),
                TextInput::make('name')->label('Название / учётная запись')->required()->maxLength(255)
                    ->helperText('Например: Hetzner — основной. Для другого аккаунта того же хостера создайте отдельную запись.')
                    ->rule(fn (?VpsHoster $record) => Rule::unique('vps_hosters', 'name')->where('user_id', auth()->id())->ignore($record?->id)),
                TextInput::make('website')->label('Сайт или адрес панели')->url()->rule('regex:/\Ahttps?:\/\//i')->maxLength(2048),
            ]),
            Section::make('Вход в панель хостера')->icon('heroicon-o-key')->description('Доступы к личному кабинету, не к самому серверу.')->columns(['md' => 2, 'xl' => 3])->columnSpanFull()->schema([
                Select::make('email_account_id')->label('E-mail для входа')->placeholder('Не выбран')
                    ->relationship('emailAccount', 'login', fn (Builder $query) => $query->ownedBy(auth()->id())->orderBy('login'))
                    ->searchable()->preload()->rule(fn () => Rule::exists('email_accounts', 'id')->where('user_id', auth()->id())),
                TextInput::make('login')->label('Имя пользователя (если отличается от e-mail)')->maxLength(255),
                TextInput::make('password')->label('Пароль панели')->password()->revealable()->autocomplete('new-password')->maxLength(4096)
                    ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                    ->helperText('Шифруется. При редактировании пустое поле сохраняет прежний пароль.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Хостер')->searchable()->sortable()->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('website')->label('Сайт / панель')->searchable()->placeholder('—')->limit(55),
            TextColumn::make('emailAccount.login')->label('E-mail')->searchable()->placeholder('—'),
            TextColumn::make('login')->label('Пользователь')->searchable()->placeholder('—'),
            TextColumn::make('websites_count')->label('Сайтов')->counts(['websites'=>fn (Builder $query) => $query->ownedBy(auth()->id())])->sortable(),
            TextColumn::make('servers_count')->label('Серверов')->counts(['servers' => fn (Builder $query) => $query->ownedBy(auth()->id())])->badge()->color('gray')->sortable(),
        ])->defaultSort('name')->recordActions([
            self::revealPasswordAction(),
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить'),
        ]);
    }

    public static function revealPasswordAction(): Actions\Action
    {
        return Actions\Action::make('revealPassword')->label('Показать пароль')->icon('heroicon-o-eye')
            ->authorize(fn (VpsHoster $record): bool => Gate::allows('view', $record))
            ->modalHeading('Пароль панели хостера')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
            ->modalContent(function (VpsHoster $record) {
                $hoster = self::getEloquentQuery()->findOrFail($record->id);
                Gate::authorize('view', $hoster);
                return view('filament.email-accounts.reveal-password', ['password' => $hoster->password ?? 'Пароль не задан']);
            });
    }

    public static function getRelations(): array { return [\App\Filament\Resources\VpsHosterResource\RelationManagers\ServersRelationManager::class, \App\Filament\Resources\WebsiteResource\RelationManagers\RelatedWebsitesRelationManager::class]; }

    public static function getPages(): array
    {
        return ['index'=>Pages\ListVpsHosters::route('/'), 'create'=>Pages\CreateVpsHoster::route('/create'), 'edit'=>Pages\EditVpsHoster::route('/{record}/edit')];
    }
}
