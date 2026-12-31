<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmailAccountResource\Pages;
use App\Models\{EmailAccount, EmailDomain};
use Filament\Forms\Components\Select;
use Illuminate\Validation\ValidationException;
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
                ->icon('heroicon-o-envelope')->columnSpanFull()->columns(['md' => 2, 'xl' => 3])->schema([
                    Select::make('email_domain_id')->label('Почтовый домен')->required()->searchable()->preload()
                        ->options(fn()=>EmailDomain::query()->ownedBy(auth()->id())->orderBy('name')->pluck('name','id'))
                        ->rule(fn()=>Rule::exists('email_domains','id')->where('user_id',auth()->id()))
                        ->createOptionForm([
                            TextInput::make('name')->label('Почтовый домен')->required()->maxLength(253)
                                ->rule(fn()=>Rule::unique('email_domains','name')->where('user_id',auth()->id()))
                                ->dehydrateStateUsing(fn($state)=>strtolower(trim($state))),
                            TextInput::make('webmail_host')->label('Адрес веб-почты')->maxLength(259)->placeholder('mail.example.com'),
                        ])
                        ->createOptionUsing(function(array $data): int {
                            Gate::authorize('create',EmailDomain::class);
                            $domain=new EmailDomain($data); $domain->user_id=auth()->id(); $domain->save(); return $domain->id;
                        }),
                    TextInput::make('login')->label('Логин (до @)')->required()->maxLength(254)->helperText('Полный адрес составляется из логина и выбранного домена.'),
                    TextInput::make('password')->label('Пароль')->password()->revealable()->maxLength(4096)
                        ->autocomplete('new-password')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                        ->helperText('Хранится в зашифрованном виде. При редактировании оставьте пустым, чтобы сохранить прежний пароль.'),
                ]),
        ]);
    }

    public static function composeAddress(array $data, ?EmailAccount $record = null): array
    {
        $domain = EmailDomain::query()->ownedBy(auth()->id())->find($data['email_domain_id'] ?? null);
        if (!$domain) throw ValidationException::withMessages(['data.email_domain_id'=>'Выберите собственный почтовый домен.']);
        $local = trim((string)($data['login'] ?? ''));
        $address = $local.'@'.$domain->name;
        if (str_contains($local,'@') || strlen($address)>254 || !filter_var($address,FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['data.login'=>'Введите корректный логин до знака @.']);
        }
        $query = EmailAccount::query()->ownedBy(auth()->id())->where('login',$address);
        if ($record) $query->where('id','!=',$record->id);
        if ($query->exists()) throw ValidationException::withMessages(['data.login'=>'Такой почтовый ящик уже существует.']);
        $data['login']=$address;
        return $data;
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('login')->label('E-mail')->searchable()->sortable(),
            TextColumn::make('emailDomain.name')->label('Почтовый домен')->placeholder('Не выбран')->sortable(),
            TextColumn::make('hestia_status')->label('Статус HestiaCP')->formatStateUsing(fn($state)=>match($state){'active'=>'Активен','suspended'=>'Приостановлен','missing'=>'Отсутствует','unknown'=>'Неизвестен',default=>'—'}),
            TextColumn::make('emailDomain.webmail_host')->label('Веб-почта')->placeholder('Не настроена'),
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

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedTelegramAccounts::class, \App\Filament\RelationManagers\LinkedHostingAccounts::class, \App\Filament\RelationManagers\LinkedWebsiteAccounts::class]; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailAccounts::route('/'),
            'create' => Pages\CreateEmailAccount::route('/create'),
            'edit' => Pages\EditEmailAccount::route('/{record}/edit'),
        ];
    }
}
