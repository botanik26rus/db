<?php
namespace App\Filament\Resources;

use App\Models\VkApplication;
use App\Services\Vk\VkOAuth;
use App\Filament\Resources\VkApplicationResource\Pages;
use Filament\Actions;
use Filament\Forms\Components\{Select,TextInput,Textarea,CheckboxList};
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\{Get,Set};
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;
use BackedEnum;
use UnitEnum;

class VkApplicationResource extends Resource
{
    protected static ?string $model=VkApplication::class;
    protected static string|BackedEnum|null $navigationIcon='heroicon-o-key';
    protected static string|UnitEnum|null $navigationGroup='Социальные сети';
    protected static ?string $navigationLabel='Приложения ВКонтакте';
    protected static ?string $modelLabel='приложение ВКонтакте';
    protected static ?string $pluralModelLabel='Приложения ВКонтакте';
    protected static ?int $navigationSort=2;
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->ownedBy(auth()->id()); }
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Приложение')->columnSpanFull()->columns(['md'=>2])->schema([
                TextInput::make('name')->label('Название')->required()->maxLength(255),
                Select::make('mode')->label('Авторизация')->options(VkApplication::MODES)->default('classic')->required()->live()->afterStateUpdated(function(Get $get,Set $set,$state){ $values=self::scopeParts($get('scope')); if ($state==='vkid') $values=array_values(array_unique(['vkid.personal_info',...$values])); else $values=array_values(array_diff($values,['vkid.personal_info','phone'])); $set('scope',implode($state==='vkid'?' ':',',$values)); $set('scope_selection',array_values(array_intersect($values,array_keys(self::scopeOptions($state))))); })->helperText('Новый тип используется при следующем получении токена. Уже сохранённые токены не изменяются.'),
                TextInput::make('client_id')->label('ID приложения')->required()->maxLength(32)->rule('regex:/^[0-9]+$/')->disabled(fn (?VkApplication $record)=>$record?->tokens()->exists()??false),
                TextInput::make('api_version')->label('Версия VK API')->default('5.199')->required()->maxLength(16)->rule('regex:/^[0-9]+\.[0-9]+$/'),
                TextEntry::make('redirect_uri')->label('Redirect URI (указать в ВК)')->state(fn()=>VkOAuth::callback())->copyable()->columnSpanFull(),
                TextInput::make('client_secret')->label('Защищённый ключ')->password()->revealable()->autocomplete('new-password')->maxLength(4096)->helperText(fn (?VkApplication $record) => self::keyPresent($record, 'client_secret') ? 'Ключ сохранён. Оставьте поле пустым, чтобы не менять его.' : 'Ключ не задан.')->saved(fn($state)=>filled($state)),
                TextInput::make('service_token')->label('Сервисный ключ')->password()->revealable()->autocomplete('new-password')->maxLength(4096)->helperText(fn (?VkApplication $record) => self::keyPresent($record, 'service_token') ? 'Ключ сохранён. Оставьте поле пустым, чтобы не менять его.' : 'Ключ не задан.')->saved(fn($state)=>filled($state)),
            ]),
            Section::make('Разрешения')->columnSpanFull()->schema([
                CheckboxList::make('scope_selection')->label('Известные разрешения (можно выбрать все)')->options(fn(Get $get)=>self::scopeOptions($get('mode')))->columns(['sm'=>2,'lg'=>4])->bulkToggleable()->saved(false)->live()
                    ->afterStateHydrated(function(CheckboxList $component,?VkApplication $record,Get $get){$component->state(array_values(array_intersect(self::scopeParts($record?->scope??'friends,email'),array_keys(self::scopeOptions($get('mode'))))));})
                    ->afterStateUpdated(function(Get $get,Set $set,$state){$extra=array_diff(self::scopeParts($get('scope')),array_keys(self::scopeOptions($get('mode'))));$set('scope',implode($get('mode')==='vkid'?' ':',',array_unique(array_merge((array)$state,$extra))));}),
                TextInput::make('scope')->label('Scope — полный редактируемый список')->maxLength(8192)->default('friends,email')->rule('regex:/^[a-zA-Z0-9_.+,\s-]*$/')->live(onBlur:true)
                    ->afterStateUpdated(fn(Get $get,Set $set,$state)=>$set('scope_selection',array_values(array_intersect(self::scopeParts($state),array_keys(self::scopeOptions($get('mode')))))))
                    ->helperText(fn(Get $get)=>$get('mode')==='vkid' ? 'VK ID: vkid.personal_info, email, phone — базовые права. Остальные — дополнительные права VK API, запрашивайте только если они разрешены для вашего приложения. VK может их проигнорировать или вернуть invalid_scope. Запрошенные права не равны выданным.' : 'Можно добавить другие scope вручную. Используется автоматический callback панели. Если ВК отклоняет messages с ошибкой invalid_scope, исключите это право из scope и повторите авторизацию.'),
                Textarea::make('notes')->label('Заметка')->rows(2)->maxLength(4096),
            ]),
        ]);
    }
    private static function scopeParts(?string $scope): array { return preg_split('/[\s,]+/',trim((string)$scope),-1,PREG_SPLIT_NO_EMPTY); }
    private static function scopeOptions(?string $mode): array
    {
        $scopes=VkApplication::scopeOptionsFor($mode);
        return array_combine($scopes,$scopes);
    }
    private static function keyPresent(?VkApplication $record, string $field): bool
    {
        return filled($record?->getRawOriginal($field));
    }
    public static function table(Table $table): Table
    {
        return \App\Filament\Support\PanelTable::apply($table)->columns([
            TextColumn::make('name')->label('Название')->searchable()->sortable(),
            TextColumn::make('client_id')->label('ID')->searchable()->sortable(),
            TextColumn::make('mode')->label('Авторизация')->formatStateUsing(fn($state)=>VkApplication::MODES[$state]??$state)->sortable(),
            TextColumn::make('has_client_secret')->label('Защищённый ключ')->state(fn (VkApplication $record) => self::keyPresent($record, 'client_secret') ? 'Есть' : 'Нет')->badge()->color(fn ($state) => $state === 'Есть' ? 'success' : 'gray'),
            TextColumn::make('has_service_token')->label('Сервисный ключ')->state(fn (VkApplication $record) => self::keyPresent($record, 'service_token') ? 'Есть' : 'Нет')->badge()->color(fn ($state) => $state === 'Есть' ? 'success' : 'gray'),
            TextColumn::make('tokens_count')->label('Токены')->counts(['tokens'=>fn($q)=>$q->ownedBy(auth()->id())]),
        ])->recordActions([self::revealKeysAction(), Actions\EditAction::make()]);
    }
    public static function revealKeysAction(): Actions\Action
    {
        return Actions\Action::make('revealKeys')->label('Показать ключи')->icon('heroicon-o-eye')->color('gray')
            ->authorize(fn (VkApplication $record): bool => Gate::allows('view', $record))
            ->modalHeading('Ключи приложения ВКонтакте')
            ->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
            ->modalContent(function (VkApplication $record): \Illuminate\Contracts\View\View {
                // Decrypt only inside an explicitly opened, owner-authorized modal.
                $app = self::getEloquentQuery()->findOrFail($record->getKey());
                Gate::authorize('view', $app);
                return view('filament.vk-applications.reveal-keys', ['keys'=>[
                    'Защищённый ключ'=>$app->client_secret,
                    'Сервисный ключ'=>$app->service_token,
                ]]);
            });
    }
    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedVkTokens::class]; }

    public static function getPages(): array { return ['index'=>Pages\ListVkApplications::route('/'),'create'=>Pages\CreateVkApplication::route('/create'),'edit'=>Pages\EditVkApplication::route('/{record}/edit')]; }
}
