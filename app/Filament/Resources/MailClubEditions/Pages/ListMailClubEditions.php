<?php

namespace App\Filament\Resources\MailClubEditions\Pages;

use App\Filament\Resources\MailClubEditions\MailClubEditionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMailClubEditions extends ListRecords
{
    protected static string $resource = MailClubEditionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
