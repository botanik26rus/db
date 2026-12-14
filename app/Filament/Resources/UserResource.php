<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-users';
    protected static string | UnitEnum | null $navigationGroup = 'Администрирование';
    protected static ?string $navigationLabel = 'Пользователи';
    protected static ?string $modelLabel = 'пользователь';
    protected static ?string $pluralModelLabel = 'Пользователи';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Учётная запись')
                ->description('Данные для входа в панель.')
                ->icon('heroicon-o-user')->columnSpanFull()->columns(['md' => 2])->schema([
                    TextInput::make('name')->label('Имя')->required()->maxLength(255),
                    TextInput::make('email')->label('Email')->email()->required()->maxLength(255)->unique(),
                    TextInput::make('password')->label('Пароль')->password()->required()->minLength(12)->maxLength(72),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Имя')->searchable()->sortable(),
            TextColumn::make('email')->label('Email')->searchable(),
            IconColumn::make('is_super_admin')->label('Super Admin')->boolean(),
            TextColumn::make('created_at')->label('Создан')->dateTime('d.m.Y H:i')->timezone(config('app.display_timezone'))->sortable(),
        ])->recordActions([
            \Filament\Actions\Action::make('viewUser')->label('Просмотреть')->icon('heroicon-o-document-text')
                ->authorize(fn (User $record): bool => \Illuminate\Support\Facades\Gate::allows('view', $record))
                ->modalHeading('Пользователь')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
                ->modalContent(function (User $record) {
                    \Illuminate\Support\Facades\Gate::authorize('view', $record);
                    return view('filament.users.details', ['user' => $record]);
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageUsers::route('/')];
    }
}
