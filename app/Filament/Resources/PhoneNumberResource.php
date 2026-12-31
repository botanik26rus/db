<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PhoneNumberResource\Pages;
use App\Filament\Support\PanelTable;
use App\Models\{MobileDevice, Person, PhoneNumber};
use App\Support\PhoneNumber as Number;
use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\{DatePicker, Select, Textarea, TextInput};
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\{Get, Set};
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use UnitEnum;

class PhoneNumberResource extends Resource
{
    protected static ?string $model = PhoneNumber::class;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-credit-card';
    protected static string | UnitEnum | null $navigationGroup = 'Мобильная связь';
    protected static ?string $navigationLabel = 'SIM-карты и номера';
    protected static ?string $modelLabel = 'SIM-карта';
    protected static ?string $pluralModelLabel = 'SIM-карты и номера';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'number';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        $number = TextInput::make('number')->label('Номер телефона')->inputMode('tel')->maxLength(64)
            ->required(fn (Get $get): bool => in_array($get('type'), ['unknown','virtual'], true))
            ->disabled(fn (Get $get): bool => $get('type') === 'adapter')->saved()
            ->placeholder('+7 900 123-45-67')
            ->helperText('Международный формат. Для адаптера и SIM без известного номера оставьте пустым.')
            ->rule(fn (?PhoneNumber $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                if ($value === null || $value === '') return;
                $normalized = is_string($value) ? Number::normalize($value) : null;
                if ($normalized === null) { $fail('Введите номер с кодом страны и знаком +.'); return; }
                if (PhoneNumber::query()->ownedBy(auth()->id())->where('number', $normalized)->when($record, fn (Builder $q) => $q->where('id','!=',$record->id))->exists()) $fail('Этот номер уже добавлен.');
            });
        $person = Select::make('person_id')->label('Владелец номера / договора')->placeholder('Не указан')
            ->relationship('person', 'name', fn (Builder $query) => $query->ownedBy(auth()->id())->orderBy('name'))
            ->searchable()->preload()->rule(fn () => Rule::exists('persons', 'id')->where('user_id', auth()->id()));
        if (Gate::allows('create', Person::class)) {
            $person->createOptionForm(PersonResource::fields())->createOptionUsing(function (array $data): int {
                Gate::authorize('create', Person::class);
                return auth()->user()->persons()->create($data)->id;
            });
        }
        return $schema->components([
            Section::make('SIM-карта')->description('Физические SIM, eSIM, виртуальные номера и адаптеры с профилями.')->icon('heroicon-o-credit-card')->columnSpanFull()->columns(['md'=>2,'2xl'=>4])->schema([
                Select::make('type')->label('Тип')->options(PhoneNumber::TYPES)->default('physical')->required()->live()
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        if ($state === 'adapter') $set('number', null);
                        if ($state !== 'esim') $set('adapter_id', null);
                        if (in_array($state, ['virtual','unknown'], true)) $set('mobile_device_slot_id', null);
                    })->rule(Rule::in(array_keys(PhoneNumber::TYPES))),
                $number,
                TextInput::make('operator')->label('Мобильный оператор / провайдер')->maxLength(255)->placeholder('МТС, eSIM-провайдер и т. п.'),
                $person,
                Textarea::make('description')->label('Описание / название адаптера')->required(fn (Get $get): bool => $get('type') === 'adapter')->rows(3)->maxLength(16000)->columnSpanFull(),
            ]),
            Section::make('Размещение')->description('Выберите телефон и слот или привяжите eSIM к адаптеру. Неустановленные SIM тоже можно хранить.')->icon('heroicon-o-device-phone-mobile')->columnSpanFull()->columns(['md'=>2])->schema([
                Select::make('adapter_id')->label('Адаптер eSIM')->placeholder('Без адаптера')->live()
                    ->options(fn (?PhoneNumber $record): array => PhoneNumber::query()->ownedBy(auth()->id())->where('type','adapter')->when($record, fn (Builder $q) => $q->where('id','!=',$record->id))->orderBy('description')->get()->mapWithKeys(fn (PhoneNumber $adapter) => [$adapter->id => $adapter->description.' · #'.$adapter->id])->all())
                    ->searchable()->disabled(fn (Get $get): bool => $get('type') !== 'esim')->saved()
                    ->afterStateUpdated(function (Set $set, mixed $state): void { if ($state !== null && $state !== '') $set('mobile_device_slot_id', null); })
                    ->rule(fn () => Rule::exists('phone_numbers','id')->where('user_id', auth()->id())->where('type','adapter'))
                    ->helperText('В один адаптер можно добавить несколько eSIM-профилей.'),
                Select::make('mobile_device_slot_id')->label('Телефон / слот')->placeholder('Не установлен')
                    ->options(fn (?PhoneNumber $record): array => self::slotOptions($record))->searchable()
                    ->disabled(fn (Get $get): bool => in_array($get('type'), ['virtual','unknown'], true) || filled($get('adapter_id')))->saved()
                    ->rule(fn () => Rule::exists('mobile_device_slots','id')->where('user_id', auth()->id()))
                    ->rule(fn (?PhoneNumber $record) => Rule::unique('phone_numbers','mobile_device_slot_id')->ignore($record?->id))
                    ->helperText('Только свободные слоты и текущий слот. Для eSIM в адаптере место определяется адаптером.'),
            ]),
            Section::make('Договор и личный кабинет')->icon('heroicon-o-document-text')->columnSpanFull()->columns(['md'=>2,'2xl'=>4])->schema([
                TextInput::make('contract_number')->label('Номер договора')->maxLength(255),
                DatePicker::make('contract_signed_on')->label('Дата заключения договора'),
                TextInput::make('cabinet_url')->label('URL личного кабинета')->url()->rule('regex:/\Ahttps?:\/\//i')->maxLength(2048),
                TextInput::make('password')->label('Пароль личного кабинета')->password()->revealable()->autocomplete('new-password')->maxLength(4096)
                    ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                    ->helperText('Шифруется. При редактировании пустое поле сохраняет прежний пароль.'),
            ]),
        ]);
    }

    private static function slotOptions(?PhoneNumber $record): array
    {
        $groups = [];
        $devices = MobileDevice::query()->ownedBy(auth()->id())->orderBy('name')->with(['slots'=>fn ($q) => $q->ownedBy(auth()->id())->orderBy('slot_number')->where(function ($q) use ($record) {
            $q->whereDoesntHave('simCard');
            if ($record?->mobile_device_slot_id) $q->orWhere('id', $record->mobile_device_slot_id);
        })])->get();
        foreach ($devices as $device) {
            foreach ($device->slots as $slot) $groups[$device->name.' · #'.$device->id][$slot->id] = 'Слот № '.$slot->slot_number.($slot->imei ? ' · IMEI '.$slot->imei : '');
        }
        return $groups;
    }

    public static function table(Table $table): Table
    {
        return PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->with(['person','slot.device','adapter.slot.device']))->columns([
            TextColumn::make('number')->label('Номер')->searchable()->placeholder('—')->weight(\Filament\Support\Enums\FontWeight::Medium),
            TextColumn::make('type')->label('Тип')->formatStateUsing(fn (string $state) => PhoneNumber::TYPES[$state] ?? $state)->badge()->color(fn (string $state) => $state === 'adapter' ? 'primary' : 'gray')->sortable(),
            TextColumn::make('description')->label('Описание')->limit(65)->searchable()->placeholder('—'),
            TextColumn::make('operator')->label('Оператор')->searchable()->sortable()->placeholder('—'),
            TextColumn::make('placement')->label('Телефон / слот')->state(fn (PhoneNumber $record) => $record->placementLabel())->wrap(),
            TextColumn::make('person.name')->label('Владелец')->searchable()->placeholder('—'),
            TextColumn::make('profiles_count')->label('Профилей')->counts(['profiles'=>fn (Builder $query) => $query->ownedBy(auth()->id())])->state(fn (PhoneNumber $record) => $record->type === 'adapter' ? $record->profiles_count : null)->placeholder('—'),
            TextColumn::make('vk_accounts_count')->label('ВК')->counts(['vkAccounts'=>fn (Builder $query) => $query->ownedBy(auth()->id())->withTrashed()])
                ->badge()->color('gray')->sortable()->url(fn (PhoneNumber $record) => static::getUrl('edit',['record'=>$record]))->toggleable(),
            TextColumn::make('contract_number')->label('Договор')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('contract_signed_on')->label('Дата договора')->date('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('cabinet_url')->label('Личный кабинет')->limit(45)->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('id','desc')->filters([
            SelectFilter::make('type')->label('Тип SIM')->options(PhoneNumber::TYPES),
            SelectFilter::make('person_id')->label('Владелец')->relationship('person','name',fn (Builder $query) => $query->ownedBy(auth()->id()))->searchable()->preload(),
            SelectFilter::make('adapter_id')->label('Адаптер')->relationship('adapter','description',fn (Builder $query) => $query->ownedBy(auth()->id())->where('type','adapter'))->searchable()->preload(),
        ])->recordActions([
            self::revealPasswordAction(),
            Actions\EditAction::make()->label('Изменить'),
            Actions\DeleteAction::make()->label('Удалить')->modalDescription('При удалении адаптера его eSIM-профили сохранятся без привязки к нему.'),
        ]);
    }

    public static function revealPasswordAction(): Actions\Action
    {
        return Actions\Action::make('revealPassword')->label('Показать пароль')->icon('heroicon-o-eye')
            ->authorize(fn (PhoneNumber $record): bool => Gate::allows('view',$record))
            ->modalHeading('Пароль личного кабинета')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
            ->modalContent(function (PhoneNumber $record) {
                $sim = self::getEloquentQuery()->findOrFail($record->id);
                Gate::authorize('view',$sim);
                return view('filament.email-accounts.reveal-password',['password'=>$sim->password ?? 'Пароль не задан']);
            });
    }

    public static function getRelations(): array { return [\App\Filament\RelationManagers\LinkedVkAccounts::class, \App\Filament\RelationManagers\LinkedTelegramAccounts::class, \App\Filament\RelationManagers\LinkedProfiles::class]; }

    public static function getPages(): array
    {
        return ['index'=>Pages\ListPhoneNumbers::route('/'), 'create'=>Pages\CreatePhoneNumber::route('/create'), 'edit'=>Pages\EditPhoneNumber::route('/{record}/edit')];
    }
}
