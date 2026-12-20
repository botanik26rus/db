<?php

namespace App\Filament\Resources;

use App\Models\CmsPlatform;
use App\Filament\Resources\CmsPlatformResource\Pages;
use BackedEnum;
use UnitEnum;
use Filament\Actions;
use Filament\Forms\Components\{Select, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

class CmsPlatformResource extends Resource
{
    protected static ?string $model = CmsPlatform::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-code-bracket';
    protected static string | UnitEnum | null $navigationGroup = 'Веб-инфраструктура';
    protected static ?string $navigationLabel = 'CMS и платформы';
    protected static ?string $modelLabel = 'CMS / платформа';
    protected static ?string $pluralModelLabel = 'CMS и платформы';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 4;
    public static function fields(bool $ignoreRecord = true): array
    {
        return [TextInput::make('name')->label('Название')->required()->maxLength(255)->unique(table:CmsPlatform::class,column:'name',ignoreRecord:$ignoreRecord),
            Select::make('category')->label('Категория')->options(CmsPlatform::CATEGORIES)->required()->rule(Rule::in(array_keys(CmsPlatform::CATEGORIES)))];
    }
    public static function form(Schema $schema): Schema { return $schema->components(self::fields()); }
    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Название')->searchable()->sortable(),
            TextColumn::make('category')->label('Категория')->formatStateUsing(fn ($state) => CmsPlatform::CATEGORIES[$state] ?? $state)->sortable(),
            TextColumn::make('websites_count')->label('Моих сайтов')->counts(['websites'=>fn ($query) => $query->ownedBy(auth()->id())]),
        ])->defaultSort('name')->recordActions([Actions\Action::make('relatedRecords')->label('Связанные записи')->icon('heroicon-o-link')
                    ->authorize(fn (CmsPlatform $record) => \Illuminate\Support\Facades\Gate::allows('view',$record))
                    ->url(fn (CmsPlatform $record) => static::getUrl('view',['record'=>$record])), Actions\EditAction::make()->label('Изменить'),Actions\DeleteAction::make()->label('Удалить')]);
    }
    public static function getRelations(): array { return [\App\Filament\Resources\WebsiteResource\RelationManagers\RelatedWebsitesRelationManager::class]; }

    public static function getPages(): array { return ['index'=>Pages\ManageCmsPlatforms::route('/'), 'view'=>Pages\ViewCmsPlatform::route('/{record}')]; }
}
