<?php
namespace App\Filament\RelationManagers;
use App\Models\EmailDomain;
use App\Filament\Resources\EmailDomainResource;
use Filament\Tables\Columns\TextColumn;
final class LinkedHestiaMailDomains extends ReadOnlyLinks
{
    protected static string $relationship = 'emailDomains';
    protected static ?string $title = 'Почтовые домены';
    protected function relatedColumns(): array
    {
        return [TextColumn::make('name')->label('Домен')->searchable()->url(fn(EmailDomain $record)=>EmailDomainResource::getUrl('view',['record'=>$record])), TextColumn::make('hestia_user')->label('Пользователь')];
    }
}
