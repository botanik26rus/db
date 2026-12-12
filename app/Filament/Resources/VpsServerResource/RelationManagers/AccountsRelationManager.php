<?php

namespace App\Filament\Resources\VpsServerResource\RelationManagers;

use App\Models\{VpsServer, VpsServerAccount};
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AccountsRelationManager extends RelationManager
{
    protected static string $relationship = 'accounts';
    protected static ?string $title = 'Учётные записи для входа на сервер';

    private function ownedServer(): VpsServer
    {
        $server = VpsServer::query()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('update', $server);
        return $server;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('login')->label('Пользователь (например root)')->required()->maxLength(255)
                ->rule(fn (?VpsServerAccount $record) => Rule::unique('vps_server_accounts', 'login')->where('vps_server_id', $this->ownedServer()->id)->ignore($record?->id)),
            TextInput::make('password')->label('Пароль сервера')->password()->revealable()->autocomplete('new-password')->maxLength(4096)
                ->saved(fn (?string $state): bool => $state !== null && $state !== '')
                ->helperText('Шифруется. Пустое поле при редактировании сохраняет прежний пароль.'),
        ]);
    }

    public function table(Table $table): Table
    {
        $this->ownedServer();
        return \App\Filament\Support\PanelTable::apply($table)->modifyQueryUsing(fn (Builder $query) => $query->ownedBy(auth()->id()))
            ->recordTitleAttribute('login')->columns([
                TextColumn::make('login')->label('Пользователь')->searchable()->sortable(),
            ])->headerActions([
                \App\Filament\Support\PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить учётную запись'))
                    ->using(function (array $data): VpsServerAccount {
                        $server = $this->ownedServer();
                        Gate::authorize('create', VpsServerAccount::class);
                        $account = $server->accounts()->make($data);
                        $account->user_id = auth()->id();
                        $account->save();
                        return $account;
                    }),
            ])->recordActions([
                Actions\Action::make('revealPassword')->label('Показать пароль')->icon('heroicon-o-eye')
                    ->authorize(fn (VpsServerAccount $record): bool => Gate::allows('view', $record))
                    ->modalHeading('Пароль сервера')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
                    ->modalContent(function (VpsServerAccount $record) {
                        $account = $this->ownedServer()->accounts()->ownedBy(auth()->id())->findOrFail($record->id);
                        Gate::authorize('view', $account);
                        return view('filament.email-accounts.reveal-password', ['password' => $account->password ?? 'Пароль не задан']);
                    }),
                Actions\EditAction::make()->label('Изменить')
                    ->mutateRecordDataUsing(function (array $data): array { unset($data['password']); return $data; })
                    ->mutateDataUsing(function (array $data): array { if (($data['password'] ?? '') === '') unset($data['password']); return $data; })
                    ->before(function (VpsServerAccount $record): void { $this->ownedServer()->accounts()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('update', $record); }),
                Actions\DeleteAction::make()->label('Удалить')
                    ->before(function (VpsServerAccount $record): void { $this->ownedServer()->accounts()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('delete', $record); }),
            ]);
    }
}
