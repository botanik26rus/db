<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmailAccountResource\Pages;
use App\Models\EmailAccount;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\View\View;
use UnitEnum;

class EmailAccountResource extends Resource
{
    protected static ?string $model = EmailAccount::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-envelope';
    protected static string | UnitEnum | null $navigationGroup = 'Контактные данные';
    protected static ?string $navigationLabel = 'Электронная почта';
    protected static ?string $modelLabel = 'почтовый ящик';
    protected static ?string $pluralModelLabel = 'Электронная почта';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\Section::make('Доступ к почте')
                ->description('Укажите адрес и пароль почтового ящика.')
                ->icon('heroicon-o-envelope')->columnSpanFull()->columns(['md' => 2])->schema([
                    TextInput::make('login')->label('E-mail (логин)')->email()->required()->maxLength(254)
                        ->rule(fn (?EmailAccount $record) => Rule::unique('email_accounts', 'login')->where('user_id', auth()->id())->ignore($record?->id)),
                    TextInput::make('password')->label('Пароль')->password()->revealable()->maxLength(4096)
                        ->autocomplete('new-password')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                        ->helperText('Хранится в зашифрованном виде. При редактировании оставьте пустым, чтобы сохранить прежний пароль.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('login')->label('E-mail (логин)')->searchable()->sortable(),
        ])->defaultSort('login')->recordActions([
            self::revealPasswordAction(),
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить'),
        ]);
    }

    public static function revealPasswordAction(): Actions\Action
    {
        return Actions\Action::make('revealPassword')
            ->label('Показать пароль')->icon('heroicon-o-eye')
            ->authorize(fn (EmailAccount $record): bool => Gate::allows('view', $record))
            ->modalHeading('Пароль почтового ящика')
            ->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
            ->modalContent(function (EmailAccount $record): View {
                // Re-read and authorize immediately before decrypting; never expose in form state.
                $account = self::getEloquentQuery()->findOrFail($record->getKey());
                Gate::authorize('view', $account);

                return view('filament.email-accounts.reveal-password', ['password' => $account->password]);
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailAccounts::route('/'),
            'create' => Pages\CreateEmailAccount::route('/create'),
            'edit' => Pages\EditEmailAccount::route('/{record}/edit'),
        ];
    }
}
