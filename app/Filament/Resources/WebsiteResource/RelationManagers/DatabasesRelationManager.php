<?php

namespace App\Filament\Resources\WebsiteResource\RelationManagers;

use App\Models\{Website, WebsiteDatabase};
use Filament\Actions;
use Filament\Forms\Components\{TextInput, Select, Textarea};
use App\Filament\Resources\WebsiteResource;
use Filament\Schemas\Components\Utilities\{Get, Set};
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DatabasesRelationManager extends RelationManager
{
    protected static string $relationship = 'databases';
    protected static ?string $title = 'Базы данных';

    private function ownedWebsite(): Website
    {
        $site = Website::query()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('update', $site);
        return $site;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Название базы данных / путь к файлу SQLite')->required()->maxLength(255),
            Select::make('engine')->label('СУБД')->options(WebsiteDatabase::ENGINES)->required()->default('mysql')->live()->rule(Rule::in(array_keys(WebsiteDatabase::ENGINES)))
                ->afterStateUpdated(function (Set $set, Get $get, $state, $old): void {
                    if ($state === 'sqlite') { $set('host',null); $set('port',null); return; }
                    if (blank($get('host')) || $get('host') === WebsiteDatabase::defaultHost((string) $old)) $set('host',WebsiteDatabase::defaultHost((string) $state));
                    if (blank($get('port')) || (string) $get('port') === (string) (WebsiteDatabase::PORTS[$old] ?? '')) $set('port',WebsiteDatabase::PORTS[$state] ?? null);
                }),
            TextInput::make('host')->label('Хост')->default('localhost')->maxLength(255)->hidden(fn (Get $get) => $get('engine') === 'sqlite'),
            TextInput::make('port')->label('Порт')->default(3306)->integer()->minValue(1)->maxValue(65535)->hidden(fn (Get $get) => $get('engine') === 'sqlite'),
            TextInput::make('login')->label('Пользователь БД')->maxLength(255),
            WebsiteResource::urlField('admin_url','Панель управления БД'),
            Textarea::make('notes')->label('Примечание')->maxLength(16000),
            TextInput::make('password')->label('Пароль')->password()->revealable()->autocomplete('new-password')->maxLength(4096)
                ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                ->helperText('Шифруется. Пустое поле при редактировании сохраняет прежний пароль.'),
        ]);
    }

    public function table(Table $table): Table
    {
        $this->ownedWebsite();
        return \App\Filament\Support\PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id()))
            ->recordTitleAttribute('name')->columns([
                TextColumn::make('name')->label('База данных')->searchable()->sortable(),
                TextColumn::make('engine')->label('СУБД')->formatStateUsing(fn ($state) => WebsiteDatabase::ENGINES[$state] ?? $state),
                TextColumn::make('host')->label('Хост')->placeholder('—'),
                TextColumn::make('port')->label('Порт')->placeholder('—'),
                TextColumn::make('login')->label('Пользователь')->placeholder('—'),
            ])->headerActions([
                \App\Filament\Support\PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить базу данных'))
                    ->using(function (array $data): WebsiteDatabase {
                        $site = $this->ownedWebsite();
                        Gate::authorize('create', WebsiteDatabase::class);
                        $account = $site->databases()->make($data);
                        $account->user_id = auth()->id();
                        $account->save();
                        return $account;
                    }),
            ])->recordActions([
                Actions\Action::make('revealPassword')->label('Показать пароль')->icon('heroicon-o-eye')
                    ->authorize(fn (WebsiteDatabase $record): bool => Gate::allows('view', $record))
                    ->modalHeading('Пароль')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
                    ->modalContent(function (WebsiteDatabase $record) {
                        $account = $this->ownedWebsite()->databases()->ownedBy(auth()->id())->findOrFail($record->id);
                        Gate::authorize('view', $account);
                        return view('filament.email-accounts.reveal-password', ['password' => $account->password ?? 'Пароль не задан']);
                    }),
                Actions\EditAction::make()->label('Изменить')
                    ->mutateRecordDataUsing(function (array $data): array { unset($data['password']); return $data; })
                    ->mutateDataUsing(function (array $data): array { if (($data['password'] ?? '') === '') unset($data['password']); return $data; })
                    ->before(function (WebsiteDatabase $record): void { $this->ownedWebsite()->databases()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('update', $record); }),
                Actions\DeleteAction::make()->label('Удалить')
                    ->before(function (WebsiteDatabase $record): void { $this->ownedWebsite()->databases()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('delete', $record); }),
            ]);
    }
}
