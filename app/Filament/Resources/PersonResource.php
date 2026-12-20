<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PersonResource\Pages;
use App\Filament\Support\PanelTable;
use App\Models\Person;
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

class PersonResource extends Resource
{
    protected static ?string $model = Person::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-identification';
    protected static string | UnitEnum | null $navigationGroup = 'Контактные данные';
    protected static ?string $navigationLabel = 'Персоны';
    protected static ?string $modelLabel = 'персона';
    protected static ?string $pluralModelLabel = 'Персоны';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }

    public static function fields(): array
    {
        return [TextInput::make('name')->label('Имя / ФИО')->required()->maxLength(255), Textarea::make('notes')->label('Примечание')->rows(3)->maxLength(16000)->columnSpanFull()];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Персона')->description('Владелец номера или договора; не является пользователем панели.')->icon('heroicon-o-identification')->columnSpanFull()->schema(self::fields())]);
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Имя / ФИО')->searchable()->sortable()->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('sim_cards_count')->label('SIM-карт')->counts(['simCards' => fn (Builder $query) => $query->ownedBy(auth()->id())])->badge()->color('gray')->sortable(),
            TextColumn::make('notes')->label('Примечание')->limit(80)->placeholder('—')->toggleable(),
        ])->defaultSort('name')->recordActions([
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить')->modalDescription('SIM-карты сохранятся без привязки к этой персоне.'),
        ]);
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedSimCards::class]; }

    public static function getPages(): array
    {
        return ['index'=>Pages\ListPersons::route('/'), 'create'=>Pages\CreatePerson::route('/create'), 'edit'=>Pages\EditPerson::route('/{record}/edit')];
    }
}
