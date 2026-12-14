<?php

namespace App\Filament\Resources\MailClubFaqs\Pages;

use App\Filament\Resources\MailClubFaqs\MailClubFaqResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMailClubFaqs extends ManageRecords
{
    protected static string $resource = MailClubFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
