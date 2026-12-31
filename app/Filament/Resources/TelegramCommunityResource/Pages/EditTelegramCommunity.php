<?php

namespace App\Filament\Resources\TelegramCommunityResource\Pages;

use App\Filament\Resources\TelegramCommunityResource;
use Filament\Resources\Pages\EditRecord;

class EditTelegramCommunity extends EditRecord
{
    protected static string $resource = TelegramCommunityResource::class;
    protected function mutateFormDataBeforeSave(array $data): array { return ['notes'=>$data['notes']??null]; }
}
