<?php

namespace App\Enums;

enum MailClubContentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Published => 'Publicado',
            self::Hidden => 'Oculto',
        };
    }
}
