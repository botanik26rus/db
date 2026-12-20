<?php

namespace App\Filament\Resources\WebsiteResource\RelationManagers;

use App\Models\{Website, WebsiteAccount};
use Filament\Actions;
use Filament\Forms\Components\{TextInput, Select, Textarea};
use App\Filament\Resources\WebsiteResource;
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
    protected static ?string $title = 'Пользователи';

    private function ownedWebsite(): Website
    {
        $site = Website::query()->ownedBy(auth()->id())->findOrFail($this->getOwnerRecord()->getKey());
        Gate::authorize('update', $site);
        return $site;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('login')->label('Логин')->required()->maxLength(255),
            Select::make('email_account_id')->label('Электронная почта')->relationship('emailAccount','login',fn (Builder $query) => $query->ownedBy(auth()->id()))->searchable()->preload()->rule(fn () => Rule::exists('email_accounts','id')->where('user_id',auth()->id())),
            TextInput::make('role')->label('Роль')->maxLength(255),
            WebsiteResource::urlField('login_url','Адрес входа'),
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
            ->recordTitleAttribute('login')->columns([
                TextColumn::make('login')->label('Логин')->searchable()->sortable(),
                TextColumn::make('emailAccount.login')->label('Почта')->placeholder('—')->color('primary')
                    ->url(fn (WebsiteAccount $record) => $record->emailAccount && Gate::allows('view',$record->emailAccount) ? \App\Filament\Resources\EmailAccountResource::getUrl('edit',['record'=>$record->emailAccount]) : null),
                TextColumn::make('role')->label('Роль')->placeholder('—'),
                TextColumn::make('login_url')->label('Адрес входа')->limit(60),
            ])->headerActions([
                \App\Filament\Support\PanelTable::modalCreate(Actions\CreateAction::make()->label('Добавить пользователя'))
                    ->using(function (array $data): WebsiteAccount {
                        $site = $this->ownedWebsite();
                        Gate::authorize('create', WebsiteAccount::class);
                        $account = $site->accounts()->make($data);
                        $account->user_id = auth()->id();
                        $account->save();
                        return $account;
                    }),
            ])->recordActions([
                Actions\Action::make('revealPassword')->label('Показать пароль')->icon('heroicon-o-eye')
                    ->authorize(fn (WebsiteAccount $record): bool => Gate::allows('view', $record))
                    ->modalHeading('Пароль')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
                    ->modalContent(function (WebsiteAccount $record) {
                        $account = $this->ownedWebsite()->accounts()->ownedBy(auth()->id())->findOrFail($record->id);
                        Gate::authorize('view', $account);
                        return view('filament.email-accounts.reveal-password', ['password' => $account->password ?? 'Пароль не задан']);
                    }),
                Actions\EditAction::make()->label('Изменить')
                    ->mutateRecordDataUsing(function (array $data): array { unset($data['password']); return $data; })
                    ->mutateDataUsing(function (array $data): array { if (($data['password'] ?? '') === '') unset($data['password']); return $data; })
                    ->before(function (WebsiteAccount $record): void { $this->ownedWebsite()->accounts()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('update', $record); }),
                Actions\DeleteAction::make()->label('Удалить')
                    ->before(function (WebsiteAccount $record): void { $this->ownedWebsite()->accounts()->ownedBy(auth()->id())->findOrFail($record->id); Gate::authorize('delete', $record); }),
            ]);
    }
}
