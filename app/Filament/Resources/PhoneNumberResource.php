<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PhoneNumberResource\Pages;
use App\Models\PhoneNumber;
use App\Support\PhoneNumber as Number;
use BackedEnum;
use Closure;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PhoneNumberResource extends Resource
{
    protected static ?string $model = PhoneNumber::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-phone';
    protected static string | UnitEnum | null $navigationGroup = 'Контактные данные';
    protected static ?string $navigationLabel = 'Телефонные номера';
    protected static ?string $modelLabel = 'телефонный номер';
    protected static ?string $pluralModelLabel = 'Телефонные номера';
    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Контактный номер')
                ->description('Номер в международном формате и оператор связи.')
                ->icon('heroicon-o-device-phone-mobile')->columnSpanFull()->columns(['md' => 2])->schema([
                    TextInput::make('number')->label('Номер телефона')->inputMode('tel')->required()->maxLength(64)
                        ->placeholder('+7 900 123-45-67')
                        ->helperText('Введите номер с кодом страны и знаком +. Пробелы, скобки и дефисы допустимы.')
                        ->rule(fn (?PhoneNumber $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $number = is_string($value) ? Number::normalize($value) : null;
                            if ($number === null) {
                                $fail('Введите корректный номер в международном формате.');
                                return;
                            }
                            $query = self::getEloquentQuery()->where('number', $number);
                            if ($record !== null) {
                                $query->where('id', '!=', $record->getKey());
                            }
                            if ($query->exists()) {
                                $fail('Этот номер уже добавлен.');
                            }
                        }),
                    TextInput::make('operator')->label('Оператор')->placeholder('МТС')->maxLength(255),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('number')->label('Номер телефона')->searchable()->sortable(),
            TextColumn::make('operator')->label('Оператор')->searchable()->sortable()->placeholder('—'),
        ])->defaultSort('number')->recordActions([
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPhoneNumbers::route('/'),
            'create' => Pages\CreatePhoneNumber::route('/create'),
            'edit' => Pages\EditPhoneNumber::route('/{record}/edit'),
        ];
    }
}
