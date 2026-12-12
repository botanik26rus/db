<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MobileDeviceResource\Pages;
use App\Filament\Resources\MobileDeviceResource\RelationManagers\SlotsRelationManager;
use App\Filament\Support\PanelTable;
use App\Models\MobileDevice;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{TextInput, Textarea};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class MobileDeviceResource extends Resource
{
    protected static ?string $model = MobileDevice::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-device-phone-mobile';
    protected static string | UnitEnum | null $navigationGroup = 'Мобильная связь';
    protected static ?string $navigationLabel = 'Телефоны';
    protected static ?string $modelLabel = 'телефон';
    protected static ?string $pluralModelLabel = 'Телефоны';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Устройство')->description('При создании автоматически добавляется слот № 1. IMEI и дополнительные слоты доступны в карточке.')->icon('heroicon-o-device-phone-mobile')->columnSpanFull()->schema([
            TextInput::make('name')->label('Название / модель')->placeholder('Huawei Pura 80')->required()->maxLength(255),
            Textarea::make('notes')->label('Примечание')->rows(4)->maxLength(16000)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Телефон')->searchable()->sortable()->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('slots_count')->label('Слотов')->counts(['slots' => fn (Builder $query) => $query->ownedBy(auth()->id())])->badge()->color('gray')->sortable(),
            TextColumn::make('notes')->label('Примечание')->limit(80)->placeholder('—')->toggleable(),
        ])->defaultSort('name')->recordActions([
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить')->modalDescription('Слоты удалятся. SIM-карты и профили останутся в списке.'),
        ]);
    }

    public static function getRelations(): array { return [SlotsRelationManager::class]; }
    public static function getPages(): array
    {
        return ['index'=>Pages\ListMobileDevices::route('/'), 'create'=>Pages\CreateMobileDevice::route('/create'), 'edit'=>Pages\EditMobileDevice::route('/{record}/edit')];
    }
}
