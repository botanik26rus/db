<?php

namespace App\Filament\Resources;

use App\Models\EmailDomain;
use App\Filament\Resources\EmailDomainResource\Pages;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class EmailDomainResource extends Resource
{
    protected static ?string $model = EmailDomain::class;
    protected static string | \UnitEnum | null $navigationGroup = 'Контактные данные';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-globe-alt';
    protected static ?int $navigationSort = 2;
    protected static ?string $modelLabel = 'почтовый домен';
    protected static ?string $pluralModelLabel = 'Почтовые домены';
    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }
    public static function fields(): array
    {
        return [
            TextInput::make('name')->label('Почтовый домен')->placeholder('example.com')->required()->maxLength(253)
                ->disabled(fn (?EmailDomain $record) => $record && $record->accounts()->exists())
                ->rule(fn (?EmailDomain $record) => Rule::unique('email_domains','name')->where('user_id',auth()->id())->ignore($record?->id))
                ->dehydrateStateUsing(fn ($state) => strtolower(trim($state))),
            TextInput::make('webmail_host')->label('Адрес веб-почты')->placeholder('mail.example.com')->maxLength(259)
                ->helperText('Без http:// и https://, без пути. При необходимости укажите порт. Пустое поле отключает совпадения в расширении.'),
        ];
    }
    public static function form(Schema $schema): Schema { return $schema->components(self::fields()); }
    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Почтовый домен')->searchable()->sortable(),
            TextColumn::make('webmail_host')->label('Веб-почта')->placeholder('Не настроена')->searchable(),
            TextColumn::make('hestiaConnection.label')->label('HestiaCP')->placeholder('—'),
            TextColumn::make('hestia_user')->label('Пользователь')->toggleable(),
            TextColumn::make('hestia_status')->label('Статус HestiaCP')->formatStateUsing(fn($state)=>match($state){'active'=>'Активен','suspended'=>'Приостановлен','missing'=>'Отсутствует','unknown'=>'Неизвестен',default=>'—'}),
            TextColumn::make('accounts_count')->label('Ящиков')->counts(['accounts'=>fn($q)=>$q->ownedBy(auth()->id())]),
        ])->defaultSort('name')->recordActions([
            Actions\Action::make('relatedRecords')->label('Связанные записи')->icon('heroicon-o-link')
                    ->authorize(fn (EmailDomain $record) => \Illuminate\Support\Facades\Gate::allows('view',$record))
                    ->url(fn (EmailDomain $record) => static::getUrl('view',['record'=>$record])), Actions\EditAction::make(),
            Actions\DeleteAction::make()->visible(fn(EmailDomain $record)=>!$record->accounts()->exists()),
        ]);
    }
    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedMailboxes::class]; }

    public static function getPages(): array { return ['index'=>Pages\ManageEmailDomains::route('/'), 'view'=>Pages\ViewEmailDomain::route('/{record}')]; }
}
