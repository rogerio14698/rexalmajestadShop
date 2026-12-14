<?php

namespace App\Filament\Resources\MailClubEditions\Pages;

use App\Filament\Resources\MailClubEditions\MailClubEditionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMailClubEdition extends EditRecord
{
    protected static string $resource = MailClubEditionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->hidden(fn () => $this->record->shipments()->exists())
                ->modalDescription('Se eliminará la edición y su contenido digital definitivamente. Las ediciones con envíos no se pueden eliminar: archívalas.')
                ->modalSubmitActionLabel('Sí, eliminar definitivamente'),
        ];
    }
}
