<?php
namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Gate;

final class OkSecrets
{
    /** Only the presence flag is returned; the decrypted value never enters form state. */
    public static function presence(Model $record, string $name): string
    {
        try {
            return filled($record->getAttribute($name)) ? 'stored' : 'empty';
        } catch (DecryptException) {
            return 'unreadable';
        }
    }

    public static function presenceLabel(?string $presence): string
    {
        return match ($presence) {
            'stored' => 'Сохранено в базе',
            'empty' => 'Не задано',
            'unreadable' => 'Не удалось расшифровать',
            default => 'Введите значение',
        };
    }

    public static function hint(?string $presence, string $details = ''): string
    {
        return self::presenceLabel($presence).'. '.($details ? $details.' ' : '')
            .'Пустое поле при редактировании сохраняет прежнее значение.';
    }

    public static function field(string $name,string $label,string $details = ''): TextInput
    {
        return TextInput::make($name)->label($label)->password()->revealable()->autocomplete('new-password')->maxLength(4096)
            ->saved(fn($state)=>filled($state))
            ->placeholder(fn (?Model $record) => self::presenceLabel($record?->exists ? self::presence($record,$name) : null))
            ->helperText(fn (?Model $record) => self::hint($record?->exists ? self::presence($record,$name) : null,$details));
    }
    public static function reveal(string $resource,array $fields): Action
    {
        return Action::make('revealSecrets')->label('Показать секреты')->icon('heroicon-o-eye')->color('gray')
            ->authorize(fn(Model $record)=>Gate::allows('view',$record))
            ->modalHeading('Сохранённые секреты')->modalSubmitAction(false)->modalCancelActionLabel('Закрыть')
            ->modalContent(function(Model $record) use ($resource,$fields) {
                $fresh=$resource::getEloquentQuery()->findOrFail($record->id);
                Gate::authorize('view',$fresh);
                $keys=[]; foreach ($fields as $field=>$label) $keys[$label]=$fresh->getAttribute($field);
                return view('filament.vk-applications.reveal-keys',['keys'=>$keys]);
            });
    }
}
