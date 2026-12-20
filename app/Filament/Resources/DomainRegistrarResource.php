<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DomainRegistrarResource\Pages;
use App\Models\DomainRegistrar;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Actions;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DomainRegistrarResource extends Resource
{
    protected static ?string $model = DomainRegistrar::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-office';
    protected static ?string $navigationLabel = 'Регистраторы';
    protected static ?string $modelLabel = 'регистратор';
    protected static ?string $pluralModelLabel = 'Регистраторы';
    protected static string | UnitEnum | null $navigationGroup = 'Домены';
    protected static ?int $navigationSort = 2;

    public static function fields(bool $ignoreRecord = true): array
    {
        return [
            Forms\Components\TextInput::make('name')
                ->label('Название')
                ->required()
                ->maxLength(255)
                ->unique(table: DomainRegistrar::class, column: 'name', ignoreRecord: $ignoreRecord),
            Forms\Components\TextInput::make('website')
                ->label('Сайт (URL)')
                ->placeholder('https://example.com/')
                ->url()
                ->rule('regex:/\Ahttps?:\/\//i')
                ->maxLength(2048),
            Forms\Components\Select::make('api_driver')->label('Обработчик API')
                ->options(\App\Services\Registrars\RegistrarDrivers::options())
                ->placeholder('Без API')->helperText('Адрес API и формат доступа задаются обработчиком. Личные доступы — в разделе «Учётные записи регистраторов».')
                ->rule(\Illuminate\Validation\Rule::in(array_keys(\App\Services\Registrars\RegistrarDrivers::options()))),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Сведения о регистраторе')
                ->icon('heroicon-o-building-office')->columnSpanFull()->schema(static::fields()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Название')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('website')->label('Сайт')->searchable(),
                Tables\Columns\TextColumn::make('api_driver')->label('API')
                    ->formatStateUsing(fn (?string $state) => \App\Services\Registrars\RegistrarDrivers::options()[$state] ?? '—'),
                Tables\Columns\TextColumn::make('api_endpoint')->label('Адрес API')
                    ->state(fn (DomainRegistrar $record): ?string => array_key_exists($record->api_driver ?? '', \App\Services\Registrars\RegistrarDrivers::options()) ? \App\Services\Registrars\RegistrarDrivers::get($record->api_driver)->endpoint() : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('domains_count')->label('Моих доменов')
                    ->counts(['domains' => fn (Builder $query): Builder => $query->ownedBy(auth()->id())])->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                Actions\Action::make('relatedRecords')->label('Связанные записи')->icon('heroicon-o-link')
                    ->authorize(fn (DomainRegistrar $record) => \Illuminate\Support\Facades\Gate::allows('view',$record))
                    ->url(fn (DomainRegistrar $record) => static::getUrl('view',['record'=>$record])), Actions\EditAction::make()->label('Изменить'),
                Actions\DeleteAction::make()
                    ->label('Удалить'),
            ]);
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedDomains::class, \App\Filament\RelationManagers\LinkedRegistrarAccounts::class]; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDomainRegistrars::route('/'), 'view'=>Pages\ViewDomainRegistrar::route('/{record}'),
        ];
    }
}
