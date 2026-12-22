<?php
namespace App\Filament\Resources\EmailDomainResource\Pages;
use App\Filament\Resources\{EmailDomainResource,EmailAccountResource};
use App\Models\EmailDomain;
use Filament\Actions\{Action,CreateAction};
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;
class ManageEmailDomains extends ManageRecords
{
    protected static string $resource = EmailDomainResource::class;
    protected function getHeaderActions(): array
    {
        return [\App\Filament\Support\HestiaMailAction::make(), Action::make('mailboxes')->label('Почтовые ящики')->icon('heroicon-o-envelope')->url(EmailAccountResource::getUrl()),
            CreateAction::make()->label('Добавить домен')->icon('heroicon-o-plus')->using(function(array $data): EmailDomain {
                Gate::authorize('create',EmailDomain::class);
                $domain = new EmailDomain($data); $domain->user_id=auth()->id(); $domain->save(); return $domain;
            })];
    }
}
