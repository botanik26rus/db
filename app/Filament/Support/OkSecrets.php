<?php
namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class OkSecrets
{
    public static function field(string $name,string $label): TextInput
    {
        return TextInput::make($name)->label($label)->password()->revealable()->autocomplete('new-password')->maxLength(4096)
            ->saved(fn($state)=>filled($state))->helperText('Зашифровано. Пустое поле при редактировании сохраняет прежнее значение.');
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
