<?php
namespace App\Filament\Resources;

use App\Models\OkApplication;
use App\Filament\Resources\OkApplicationResource\Pages;
use App\Filament\Support\{PanelTable, OkSecrets};
use Filament\Actions;
use Filament\Forms\Components\{TextInput,Textarea};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use BackedEnum;
use UnitEnum;

class OkApplicationResource extends Resource
{
    protected static ?string $model=OkApplication::class;
    protected static string|BackedEnum|null $navigationIcon='heroicon-o-key';
    protected static string|UnitEnum|null $navigationGroup='Социальные сети';
    protected static ?string $navigationLabel='Приложения Одноклассников';
    protected static ?string $modelLabel='приложение Одноклассников';
    protected static ?string $pluralModelLabel='Приложения Одноклассников';
    protected static ?int $navigationSort=5;
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ключи OK REST API')->icon('heroicon-o-key')->columnSpanFull()->columns(['md'=>2,'xl'=>3])->schema([
                TextInput::make('name')->label('Название')->required()->maxLength(255),
                TextInput::make('client_id')->label('ID приложения')->required()->maxLength(32)->rule('regex:/^[0-9]+$/')
                    ->rule(fn(?OkApplication $record)=>Rule::unique('ok_applications','client_id')->where('user_id',auth()->id())->ignore($record?->id))
                    ->disabled(fn(?OkApplication $record)=>$record?->tokens()->exists()??false),
                TextInput::make('application_key')->label('Публичный ключ')->maxLength(255),
                OkSecrets::field('client_secret','Секретный ключ'),
                \Filament\Infolists\Components\TextEntry::make('redirect_uri')->label('Redirect URI (указать в ОК)')->state(fn()=>\App\Services\Ok\OkOAuth::callback())->copyable()->columnSpanFull(),
            ]),
            Section::make('Разрешения и заметки')->icon('heroicon-o-shield-check')->columnSpanFull()->schema([
                TextInput::make('scope')->label('Запрошенные разрешения')->maxLength(1024)
                    ->helperText('Известные: '.implode(', ', OkApplication::PERMISSIONS).'. Запрос прав: api-support@ok.ru. Сохранённый список не подтверждает выдачу')->columnSpanFull(),
                Textarea::make('notes')->label('Заметка')->maxLength(4096)->columnSpanFull(),
            ]),
        ]);
    }
    public static function settingsAction(): Actions\Action
    {
        return Actions\Action::make('openOkApp')->label('Настройки приложения в ОК')->icon('heroicon-o-arrow-top-right-on-square')
            ->authorize(fn (OkApplication $record)=>\Illuminate\Support\Facades\Gate::allows('view',$record))
            ->visible(fn (OkApplication $record)=>ctype_digit((string)$record->client_id))
            ->url(fn (OkApplication $record)=>'https://ok.ru/game/'.$record->client_id)->openUrlInNewTab();
    }
    public static function secretsAction(): Actions\Action { return OkSecrets::reveal(self::class,['client_secret'=>'Секретный ключ']); }
    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Название')->searchable()->sortable(),
            TextColumn::make('client_id')->label('ID')->searchable()->sortable(),
            TextColumn::make('application_key')->label('Публичный ключ')->toggleable(isToggledHiddenByDefault:true),
            TextColumn::make('secret_present')->label('Секретный ключ')->state(fn(OkApplication $record)=>filled($record->getRawOriginal('client_secret'))?'Есть':'Нет')->badge()->color(fn($state)=>$state==='Есть'?'success':'gray'),
            TextColumn::make('tokens_count')->label('Токены')->counts(['tokens'=>fn(Builder $query)=>$query->ownedBy(auth()->id())]),
        ])->recordActions([self::settingsAction(),self::secretsAction(),Actions\EditAction::make(),Actions\DeleteAction::make()->visible(fn(OkApplication $record)=>!$record->tokens()->exists())]);
    }
    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedOkApplicationTokens::class]; }
    public static function getPages(): array { return ['index'=>Pages\ListOkApplications::route('/'),'create'=>Pages\CreateOkApplication::route('/create'),'edit'=>Pages\EditOkApplication::route('/{record}/edit')]; }
}
