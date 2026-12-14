<?php

namespace App\Enums;

enum MailClubEditionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Published => 'Publicada',
            self::Archived => 'Archivada',
            self::Unavailable => 'Ya no disponible',
        };
    }
}
