<?php

namespace App\Filament\Resources\MailClubItems\Pages;

use App\Filament\Resources\MailClubItems\MailClubItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMailClubItems extends ManageRecords
{
    protected static string $resource = MailClubItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
