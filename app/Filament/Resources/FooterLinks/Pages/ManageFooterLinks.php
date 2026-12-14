<?php

namespace App\Filament\Resources\FooterLinks\Pages;

use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Models\NavigationLink;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;

class ManageFooterLinks extends ManageRecords
{
    protected static string $resource = FooterLinkResource::class;

    public function mount(): void
    {
        // Garantiza que los documentos legales publicados aparezcan siempre en la lista.
        NavigationLink::syncLegalDocuments();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateFormDataUsing(fn (array $data) => $data + [
                'placement' => 'footer',
                'key' => 'footer:custom:'.Str::lower(Str::random(10)),
            ]),
        ];
    }
}
