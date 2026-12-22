<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HestiaConnectionResource\Pages;
use App\Filament\Support\PanelTable;
use App\Models\HestiaConnection;
use App\Services\Hestia\{HestiaClient, HestiaException};
use BackedEnum;
use Filament\Actions\{Action, EditAction, DeleteAction};
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class HestiaConnectionResource extends Resource
{
    protected static ?string $model = HestiaConnection::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-server-stack';
    protected static string | UnitEnum | null $navigationGroup = 'Интеграции';
    protected static ?string $navigationLabel = 'Подключения HestiaCP';
    protected static ?string $modelLabel = 'подключение HestiaCP';
    protected static ?string $pluralModelLabel = 'Подключения HestiaCP';
    protected static ?string $recordTitleAttribute = 'label';
    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Основное')->icon('heroicon-o-server-stack')->columns(2)->columnSpanFull()->schema([
                TextInput::make('label')->label('Название')->required()->maxLength(255),
                TextInput::make('panel_url')->label('Адрес панели')->required()->url()->maxLength(2048)
                    ->placeholder('https://panel.example.com:8083')->helperText('HTTPS. Путь /api/ добавляется автоматически.'),
            ]),
            Section::make('Ключи API')->icon('heroicon-o-key')->columns(2)->columnSpanFull()
                ->description('Ключи шифруются. При редактировании пустые поля сохраняют прежние ключи, если адрес не изменился.')->schema([
                    TextInput::make('access_key')->label('Access Key')->password()->revealable()->autocomplete('new-password')->requiredOn('create')->maxLength(512),
                    TextInput::make('secret_key')->label('Secret Key')->password()->revealable()->autocomplete('new-password')->requiredOn('create')->maxLength(1024),
                ]),
        ]);
    }

    public static function prepare(array $data, ?HestiaConnection $record = null): array
    {
        try {
            $url = HestiaClient::endpoint($data['panel_url']);
        } catch (HestiaException $e) {
            throw ValidationException::withMessages(['data.panel_url' => $e->getMessage()]);
        }
        $same = $record && $record->panel_url === $url;
        foreach (['access_key', 'secret_key'] as $field) {
            if (blank($data[$field] ?? null)) {
                if (! $same || blank($record->{$field})) {
                    throw ValidationException::withMessages(['data.'.$field => 'Укажите ключ API. При смене адреса нужны оба ключа.']);
                }
                unset($data[$field]);
            }
        }
        $data['panel_url'] = $url;
        return $data;
    }

    public static function testAction(): Action
    {
        return Action::make('testApi')->label('Проверить API')->icon('heroicon-o-signal')
            ->authorize(fn (HestiaConnection $record): bool => Gate::allows('view', $record))
            ->action(function (HestiaConnection $record): void {
                $record = self::getEloquentQuery()->findOrFail($record->id);
                try {
                    $client = HestiaClient::connect($record->panel_url, (string) $record->access_key, (string) $record->secret_key);
                    $users = $client->users();
                    foreach ($users as $user) { $client->domains($user); }
                    Notification::make()->title('API доступен')->body('Пользователей панели: '.count($users))->success()->send();
                } catch (HestiaException $e) {
                    Notification::make()->title('Ошибка подключения')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('label')->label('Название')->searchable()->sortable()->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('panel_url')->label('Адрес панели')->searchable()->limit(70),
            TextColumn::make('updated_at')->label('Изменено')->dateTime('d.m.Y H:i')->sortable(),
        ])->defaultSort('label')->recordActions([
            self::testAction(), EditAction::make()->label('Изменить'), DeleteAction::make()->label('Удалить'),
        ]);
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedHestiaMailDomains::class]; }

    public static function getPages(): array
    {
        return ['index' => Pages\ListHestiaConnections::route('/'), 'create' => Pages\CreateHestiaConnection::route('/create'), 'edit' => Pages\EditHestiaConnection::route('/{record}/edit')];
    }
}
