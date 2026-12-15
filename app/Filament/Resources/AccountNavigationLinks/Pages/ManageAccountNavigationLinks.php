<?php

namespace App\Filament\Resources\AccountNavigationLinks\Pages;

use App\Filament\Resources\AccountNavigationLinks\AccountNavigationLinkResource;
use App\Models\AccountNavigationLink;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAccountNavigationLinks extends ManageRecords
{
    protected static string $resource = AccountNavigationLinkResource::class;

    public function mount(): void
    {
        AccountNavigationLink::syncBuiltIn();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nuevo enlace'),
        ];
    }
}
