<?php

namespace App\Filament\Resources\NavigationLinks\Pages;

use App\Filament\Resources\NavigationLinks\NavigationLinkResource;
use App\Models\NavigationLink;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageNavigationLinks extends ManageRecords
{
    protected static string $resource = NavigationLinkResource::class;

    public function mount(): void
    {
        // Garantiza que las categorías existentes aparezcan siempre en la lista.
        NavigationLink::syncCategories();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
