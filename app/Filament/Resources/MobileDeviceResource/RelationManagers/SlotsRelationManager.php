<?php

namespace App\Filament\Resources\MobileDeviceResource\RelationManagers;

use App\Filament\Support\PanelTable;
use App\Models\{MobileDevice, MobileDeviceSlot};
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SlotsRelationManager extends RelationManager
{
    protected static string $relationship = 'slots';
    protected static ?string $title = 'Слоты SIM и IMEI';

    private function ownedDevice(): MobileDevice
    {
        $device = MobileDevice::query()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('update', $device);
        return $device;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slot_number')->label('Номер слота')->integer()->minValue(1)->maxValue(65535)->required()
                ->default(fn () => min(65535, (int) $this->ownedDevice()->slots()->max('slot_number') + 1))
                ->rule(fn (?MobileDeviceSlot $record) => Rule::unique('mobile_device_slots', 'slot_number')->where('mobile_device_id', $this->ownedDevice()->id)->ignore($record?->id)),
            TextInput::make('imei')->label('IMEI')->inputMode('numeric')->maxLength(15)->rule('regex:/^[0-9]{15}$/D')->helperText('15 цифр; можно оставить пустым.'),
        ]);
    }

    public function table(Table $table): Table
    {
        $this->ownedDevice();
        return PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id())->with(['simCard'=>fn ($query) => $query->ownedBy(auth()->id())]))
            ->defaultSort('slot_number')->columns([
                TextColumn::make('slot_number')->label('Слот')->sortable(),
                TextColumn::make('imei')->label('IMEI')->searchable()->placeholder('—'),
                TextColumn::make('sim')->label('Установлено')->state(fn (MobileDeviceSlot $record) => $record->simCard ? ($record->simCard->number ?? $record->simCard->description ?? 'SIM').' · '.(\App\Models\PhoneNumber::TYPES[$record->simCard->type] ?? $record->simCard->type) : 'Свободен')
                    ->url(fn (MobileDeviceSlot $record) => $record->simCard && Gate::allows('view',$record->simCard) ? \App\Filament\Resources\PhoneNumberResource::getUrl('edit',['record'=>$record->simCard]) : null)
                    ->color('primary'),
            ])->headerActions([
                PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить слот'))
                    ->using(function (array $data): MobileDeviceSlot {
                        $device = $this->ownedDevice();
                        Gate::authorize('create', MobileDeviceSlot::class);
                        $slot = $device->slots()->make($data);
                        $slot->user_id = auth()->id();
                        $slot->save();
                        return $slot;
                    }),
            ])->recordActions([
                Actions\EditAction::make()->label('Изменить')->before(function (MobileDeviceSlot $record): void { $this->ownedDevice()->slots()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('update', $record); }),
                Actions\DeleteAction::make()->label('Удалить')->modalDescription('Установленная SIM останется в списке без привязки к слоту.')
                    ->before(function (MobileDeviceSlot $record): void { $this->ownedDevice()->slots()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('delete', $record); }),
            ]);
    }
}
