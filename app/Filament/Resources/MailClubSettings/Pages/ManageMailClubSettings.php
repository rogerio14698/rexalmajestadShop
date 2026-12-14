<?php

namespace App\Filament\Resources\MailClubSettings\Pages;

use App\Filament\Resources\MailClubSettings\MailClubSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMailClubSettings extends ManageRecords
{
    protected static string $resource = MailClubSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
