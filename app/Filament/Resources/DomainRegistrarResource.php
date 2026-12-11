<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DomainRegistrarResource\Pages;
use App\Models\DomainRegistrar;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DomainRegistrarResource extends Resource
{
    protected static ?string $model = DomainRegistrar::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office';
    protected static ?string $navigationLabel = 'Регистраторы';
    protected static ?string $modelLabel = 'регистратор';
    protected static ?string $pluralModelLabel = 'Регистраторы';
    protected static ?string $navigationGroup = 'Домены';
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
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Название')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('website')->label('Сайт')->searchable(),
                Tables\Columns\TextColumn::make('domains_count')->label('Доменов')->counts('domains')->sortable(),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make()->label('Изменить'),
                Tables\Actions\DeleteAction::make()
                    ->label('Удалить')
                    ->disabled(fn (DomainRegistrar $record): bool => ((int) $record->domains_count > 0))
                    ->tooltip(fn (DomainRegistrar $record): ?string => ((int) $record->domains_count > 0)
                        ? 'Сначала переназначьте или удалите связанные домены.' : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDomainRegistrars::route('/'),
        ];
    }
}
