<?php
namespace App\Filament\Support;
use App\Models\{EmailAccount, EmailDomain, HestiaConnection};
use App\Services\Hestia\{HestiaException,HestiaMailImporter};
use Filament\Actions\Action;
use Filament\Forms\Components\{Select,TextInput};
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
final class HestiaMailAction
{
    public static function make(): Action
    {
        return Action::make('importHestiaMail')->label('HestiaCP: импорт / обновление почты')->icon('heroicon-o-arrow-down-tray')
            ->authorize(fn()=>Gate::allows('create',EmailDomain::class) && Gate::allows('create',EmailAccount::class))
            ->modalHeading('Импорт почтовых доменов и ящиков')->modalDescription('Загружаются домены и ящики одновременно. Пароли и веб-почта не перезаписываются. Исчезнувшие записи не удаляются.')
            ->modalSubmitActionLabel('Импортировать почту')->schema([
                Select::make('connection_id')->label('Подключение HestiaCP')->required()->searchable()
                    ->options(fn()=>HestiaConnection::query()->ownedBy(auth()->id())->orderBy('label')->pluck('label','id'))
                    ->default(fn()=>HestiaConnection::query()->ownedBy(auth()->id())->count()===1 ? HestiaConnection::query()->ownedBy(auth()->id())->value('id') : null)
                    ->rule(fn()=>Rule::exists('hestia_connections','id')->where('user_id',auth()->id()))
                    ->helperText('Настройка: Интеграции → Подключения HestiaCP.'),
                TextInput::make('hestia_user')->label('Пользователь HestiaCP')->placeholder('Пусто — все пользователи')->maxLength(64)->regex('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D'),
            ])->action(function(array $data, $livewire): void {
                try {
                    $counts=app(HestiaMailImporter::class)->import(auth()->user(),(int)$data['connection_id'],$data['hestia_user']??null);
                    $lines=[];
                    foreach (['domains'=>'Домены','accounts'=>'Ящики'] as $key=>$label) {
                        $c=$counts[$key]; $lines[]="$label: добавлено {$c['created']}, обновлено {$c['updated']}, без изменений {$c['unchanged']}, отсутствует {$c['missing']}.";
                    }
                    $lines[]='Конфликты подключений: '.$counts['skipped'];
                    Notification::make()->title('Импорт почты завершён')->body(implode(' ', $lines))->success()->send();
                    $livewire->resetTable();
                } catch (HestiaException $e) { Notification::make()->title($e->getMessage())->danger()->send(); }
            });
    }
}
