<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VpsServerResource\Pages;
use App\Filament\Resources\VpsServerResource\RelationManagers\AccountsRelationManager;
use App\Models\VpsServer;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{DatePicker, Select, Textarea, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class VpsServerResource extends Resource
{
    protected static ?string $model = VpsServer::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-server-stack';
    protected static string | UnitEnum | null $navigationGroup = 'Веб-инфраструктура';
    protected static ?string $navigationLabel = 'VPS-серверы';
    protected static ?string $modelLabel = 'VPS-сервер';
    protected static ?string $pluralModelLabel = 'VPS-серверы';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Сервер')->icon('heroicon-o-server-stack')->columns(['md' => 2, '2xl' => 4])->columnSpanFull()->schema([
                Select::make('vps_hoster_id')->label('Хостер')->required()
                    ->relationship('hoster', 'name', fn (Builder $query) => $query->ownedBy(auth()->id())->orderBy('name'))
                    ->searchable()->preload()->rule(fn () => Rule::exists('vps_hosters', 'id')->where('user_id', auth()->id()))
                    ->helperText('Сначала добавьте хостера в разделе «Хостеры».'),
                TextInput::make('name')->label('Название сервера')->required()->maxLength(255)
                    ->rule(fn (?VpsServer $record, \Filament\Schemas\Components\Utilities\Get $get) => Rule::unique('vps_servers', 'name')->where('user_id', auth()->id())->where('vps_hoster_id', $get('vps_hoster_id'))->ignore($record?->id)),
                TextInput::make('country')->label('Страна')->maxLength(255),
                TextInput::make('city')->label('Город')->maxLength(255),
                Textarea::make('ip_addresses')->label('IP-адреса')->rows(4)->maxLength(16000)->columnSpanFull()
                    ->placeholder("192.0.2.10\n2001:db8::10")
                    ->helperText('IPv4 и IPv6. Каждый адрес с новой строки. Дубликаты удаляются.')
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        try { VpsServer::normalizeIps($value); } catch (ValidationException) { $fail('Введите корректные IPv4 или IPv6.'); }
                    }),
            ]),
            Section::make('Аренда и оплата')->icon('heroicon-o-calendar-days')->description('Следующая оплата: календарный месяц от последней оплаты.')->columns(['md' => 2, 'xl' => 3])->columnSpanFull()->schema([
                TextInput::make('monthly_cost')->label('Стоимость за месяц')->numeric()->minValue(0)->maxValue(9999999999.99)->step(0.01)->rule('decimal:0,2'),
                TextInput::make('currency')->label('Валюта')->default('RUB')->required()->length(3)->rule('regex:/\A[A-Z]{3}\z/'),
                DatePicker::make('last_paid_on')->label('Последняя оплата')->displayFormat('d.m.Y')->native(false)->maxDate(today(config('app.display_timezone'))->toDateString()),
            ]),
            Section::make('Примечания')->icon('heroicon-o-document-text')->columnSpanFull()->schema([
                Textarea::make('notes')->label('Примечание')->rows(4)->maxLength(16000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Сервер')->searchable()->sortable()->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('hoster.name')->label('Хостер')->searchable()->sortable(),
            TextColumn::make('country')->label('Страна')->searchable()->sortable()->placeholder('—'),
            TextColumn::make('city')->label('Город')->searchable()->sortable()->placeholder('—'),
            TextColumn::make('ip_addresses')->label('IP-адреса')->searchable()->state(fn (VpsServer $record): array => ($record->ip_addresses === null ? [] : explode("\n", $record->ip_addresses)))->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('—'),
            TextColumn::make('monthly_cost')->label('В месяц')->sortable()->formatStateUsing(fn ($state, VpsServer $record): string => $state.' '.$record->currency)->placeholder('—'),
            TextColumn::make('last_paid_on')->label('Последняя оплата')->date('d.m.Y')->sortable()->color(fn (VpsServer $record): string => $record->paymentColor())->placeholder('—'),
            TextColumn::make('next_payment')->label('Следующая оплата')->state(fn (VpsServer $record) => $record->nextPayment()?->format('d.m.Y'))->badge()->color(fn (VpsServer $record): string => $record->paymentColor())->placeholder('—'),
            TextColumn::make('payment_status')->label('До оплаты')->state(fn (VpsServer $record) => $record->paymentStatus())->badge()->color(fn (VpsServer $record): string => $record->paymentColor()),
            TextColumn::make('accounts_count')->label('Входы')->counts(['accounts' => fn (Builder $query) => $query->ownedBy(auth()->id())])->toggleable()->sortable(),
            TextColumn::make('notes')->label('Примечание')->limit(50)->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('last_paid_on')->filters([
            SelectFilter::make('vps_hoster_id')->label('Хостер')->relationship('hoster', 'name', fn (Builder $query) => $query->ownedBy(auth()->id()))->searchable()->preload(),
        ])->recordActions([
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить')->modalDescription('Сервер и все его учётные записи для входа будут удалены.'),
        ]);
    }

    public static function getRelations(): array { return [AccountsRelationManager::class, \App\Filament\Resources\WebsiteResource\RelationManagers\RelatedWebsitesRelationManager::class]; }
    public static function getPages(): array
    {
        return ['index'=>Pages\ListVpsServers::route('/'), 'create'=>Pages\CreateVpsServer::route('/create'), 'edit'=>Pages\EditVpsServer::route('/{record}/edit')];
    }
}
