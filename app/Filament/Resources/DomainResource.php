<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DomainResource\Pages;
use App\Models\Domain;
use App\Support\DomainName;
use Closure;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Actions;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use App\Models\DomainRegistrar;

class DomainResource extends Resource
{
    protected static ?string $model = Domain::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-globe-alt';
    protected static ?string $navigationLabel = 'Доменные имена';
    protected static ?string $modelLabel = 'домен';
    protected static ?string $pluralModelLabel = 'Доменные имена';
    protected static string | UnitEnum | null $navigationGroup = 'Домены';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        $registrar = Forms\Components\Select::make('domain_registrar_id')
            ->label('Регистратор')
            ->relationship('registrar', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
            ->searchable()->preload()->required()->exists('domain_registrars', 'id');

        if (Gate::allows('create', DomainRegistrar::class)) {
            $registrar->createOptionForm(DomainRegistrarResource::fields(ignoreRecord: false))
                ->createOptionUsing(function (array $data): int {
                    Gate::authorize('create', DomainRegistrar::class);
                    return DomainRegistrar::create($data)->getKey();
                });
        }

        return $schema->components([
            Forms\Components\TextInput::make('name')
                ->label('Доменное имя')
                ->placeholder('example.ru')
                ->helperText('Без https:// и пути. Поддерживаются кириллические домены.')
                ->required()
                ->maxLength(253)
                ->formatStateUsing(fn (?string $state): ?string => DomainName::display($state))
                ->rule(fn (?Domain $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $name = is_string($value) ? DomainName::normalize($value) : null;
                    if ($name === null) {
                        $fail('Введите корректное доменное имя.');
                        return;
                    }
                    $query = Domain::query()->ownedBy(auth()->id())->where('name', $name);
                    if ($record !== null) {
                        $query->where('id', '!=', $record->getKey());
                    }
                    if ($query->exists()) {
                        $fail('Такой домен уже добавлен.');
                    }
                }),
            $registrar,
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Доменное имя')
                    ->formatStateUsing(fn (string $state): string => DomainName::display($state))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = DomainName::normalize($search) ?? $search;
                        return $query->where('name', 'like', '%' . $term . '%');
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('registrar.name')
                    ->label('Регистратор')
                    ->searchable()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('domain_registrar_id')
                    ->label('Регистратор')
                    ->relationship('registrar', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Actions\EditAction::make()->label('Изменить'),
                Actions\DeleteAction::make()->label('Удалить'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDomains::route('/'),
            'create' => Pages\CreateDomain::route('/create'),
            'edit' => Pages\EditDomain::route('/{record}/edit'),
        ];
    }
}
